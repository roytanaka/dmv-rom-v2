<?php

namespace App\Legacy\Importers;

use App\Enums\PostAudience;
use App\Legacy\Importer;
use App\Legacy\Maps\GroupMap;
use App\Legacy\MemberNames;
use App\Legacy\Run;
use App\Models\FlashMessage;
use App\Support\Mail\HtmlSanitizer;
use App\Support\OrgTime;
use Illuminate\Support\Facades\DB;

/**
 * Legacy Flash Messages still showing (spec #1114, #1136, ADR-0043 §6): `MembersAlert` → Flash
 * Messages, and `MembersAlertToMember` → who has hidden each one. After {@see MemberImporter} and
 * {@see GroupImporter}: a message points at its author and its Group.
 *
 * A message imports while its Legacy row is live (`Active` 1; Legacy's Delete switches it off) and
 * its end date is today or later on the museum's clock. Only a few are live at a time, so one that
 * ends is far more than the deletion brake's share of the table. What ended, and what was written
 * in v2, is therefore removed before the sync ({@see removeNotShowing()}).
 *
 * - `committee` `Members` → All Members; any other symbol → that Group.
 * - `createdby` is the sender's name, matched as a News item's is ({@see MemberNames}). A message
 *   it names nobody for has no author, and v2 shows it as sent by the DMV.
 * - A Member whose `Readings` (times they pressed OK) reached `OKsRequired` has hidden the
 *   message. Nothing else of the count is kept.
 *
 * The import owns every column and the hidden rows: an edit, an End now, a hide or an Undo made in
 * v2 is put back.
 */
final class FlashMessageImporter implements Importer
{
    public const OWNED = ['author_id', 'audience', 'group_id', 'body', 'ends_on', 'ended_at', 'created_at'];

    public const SOURCE = 'MembersAlert';

    private const READINGS = 'MembersAlertToMember';

    private const HIDDEN = 'flash_message_hidden';

    private Run $run;

    public function __construct(private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer) {}

    public function import(Run $run): void
    {
        $this->run = $run;
        $showing = $this->showing();

        $this->removeNotShowing(array_keys($showing));

        $messages = $run->sync(FlashMessage::class, self::OWNED);
        $orphans = [];

        foreach ($showing as $legacyId => $message) {
            $id = $messages->put(self::SOURCE, $legacyId, $message['owned']);
            $orphans = [...$orphans, ...$this->hide($id, $legacyId, $message['oks'])];
        }

        $run->missingMembers(self::HIDDEN, self::READINGS, $orphans);
    }

    /**
     * The messages to import by Legacy ID: the owned columns, and how many OKs each asks for.
     *
     * @return array<int, array{owned: array<string, mixed>, oks: int}>
     */
    private function showing(): array
    {
        $groups = GroupImporter::committeeIds($this->run);
        $authors = MemberNames::of($this->run);

        $showing = [];
        $noGroup = [];
        $noText = [];
        $unknownAuthors = [];

        $query = $this->run->legacy->table(self::SOURCE)
            ->where('Active', 1)
            ->where('Expiry_Date', '>=', OrgTime::today()->toDateString())
            ->orderBy('ID');

        foreach ($this->run->legacy->rows($query) as $row) {
            $symbol = strtolower(trim((string) $row->committee));
            $toAll = $symbol === GroupMap::ROOT;

            if (! $toAll && ! isset($groups[$symbol])) {
                $noGroup[] = "{$row->ID} \"{$row->committee}\"";

                continue;
            }

            $body = $this->body((string) $row->Message);

            if (trim(strip_tags($body)) === '') {
                $noText[] = (int) $row->ID;

                continue;
            }

            $authorId = $authors->idOf((string) $row->createdby);

            if ($authorId === null && trim((string) $row->createdby) !== '') {
                $unknownAuthors[] = (int) $row->ID;
            }

            $showing[(int) $row->ID] = ['oks' => (int) $row->OKsRequired, 'owned' => [
                'author_id' => $authorId,
                'audience' => $toAll ? PostAudience::AllMembers : PostAudience::Group,
                'group_id' => $toAll ? null : $groups[$symbol],
                'body' => $body,
                'ends_on' => $row->Expiry_Date,
                'ended_at' => null,
                // A TIMESTAMP, read in UTC (config/database.php).
                'created_at' => $row->createdat,
            ]];
        }

        $this->warnRows($noGroup, 'sent to a committee v2 has no Group for', 'not imported');
        $this->warnRows($noText, 'with no text', 'not imported');
        $this->warnRows($unknownAuthors, 'signed with a name no one Member has', 'signed as the DMV');

        return $showing;
    }

    /**
     * Report the rows with one problem in one line, with their IDs. Nothing for no rows.
     *
     * @param  list<int|string>  $rows
     */
    private function warnRows(array $rows, string $problem, string $outcome): void
    {
        if ($rows !== []) {
            $this->run->warn('flash_messages', count($rows).' '.self::SOURCE.' '.(count($rows) === 1 ? 'row' : 'rows')
                ." {$problem} (IDs ".implode(', ', $rows)."): {$outcome}.");
        }
    }

    /**
     * Delete the v2 messages whose Legacy row is there but no longer imports, and those written in
     * v2, with their hidden rows. Before the sync reads its keys, so the keys go too. A message
     * whose Legacy row is gone is left for the deletion brake: Legacy never deletes one, so that is
     * what a broken read looks like.
     *
     * @param  list<int>  $showing  the Legacy IDs that import
     */
    private function removeNotShowing(array $showing): void
    {
        $ended = array_diff($this->run->legacy->table(self::SOURCE)->pluck('ID')->map(fn ($id) => (int) $id)->all(), $showing);

        $kept = DB::table('legacy_keys')
            ->where('model_type', (new FlashMessage)->getMorphClass())
            ->where('source', self::SOURCE)
            ->whereNotIn('source_key', array_map(strval(...), $ended))
            ->pluck('model_id');

        $doomed = FlashMessage::query()->whereNotIn('id', $kept)->pluck('id');

        $this->run->counts(self::HIDDEN)->deleted += DB::table(self::HIDDEN)->whereIn('flash_message_id', $doomed)->count();
        $this->run->counts('flash_messages')->deleted += FlashMessage::query()->whereKey($doomed)->delete();
    }

    /**
     * Make a message hidden from exactly the Members whose OK count reached the count it asks for,
     * and return the MemberIDs v2 has no Member for. Not under the deletion brake: a hide made in
     * v2, or a count raised in Legacy, is a large share of a small table, and the worst a broken
     * read does here is show a message again.
     *
     * @return list<int>
     */
    private function hide(int $id, int $legacyId, int $oksRequired): array
    {
        $wanted = [];
        $orphans = [];

        $readers = $this->run->legacy->table(self::READINGS)
            ->where('AlertID', $legacyId)
            ->where('Readings', '>=', $oksRequired)
            ->pluck('MemberID');

        foreach ($readers as $reader) {
            $memberId = MemberImporter::memberId($this->run, $reader);

            if ($memberId === null) {
                $orphans[] = (int) $reader;
            } else {
                $wanted[$memberId] = $memberId;
            }
        }

        $hiddenBy = FlashMessage::findOrFail($id)->hiddenBy();
        $current = $hiddenBy->allRelatedIds()->all();
        $new = array_diff($wanted, $current);
        $stale = array_diff($current, $wanted);

        $hiddenBy->attach($new, ['created_at' => now()]);
        $hiddenBy->detach($stale);

        $counts = $this->run->counts(self::HIDDEN);
        $counts->inserted += count($new);
        $counts->deleted += count($stale);
        $counts->unchanged += count($current) - count($stale);

        return $orphans;
    }

    /**
     * The body of a message. Legacy's form is a plain text box, shown with its line breaks: a blank
     * line starts a paragraph, a single break stays one. HTML typed into it is kept as far as the
     * sanitizer allows, which drops images.
     */
    private function body(string $message): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", stripslashes($message)));
        $paragraphs = preg_split('/\n\s*\n/', $text) ?: [];

        return $this->sanitizer->sanitize(implode('', array_map(
            fn (string $paragraph) => '<p>'.preg_replace('/ *\n */', '<br>', trim($paragraph)).'</p>',
            $paragraphs,
        )));
    }
}
