<?php

namespace App\Legacy\Importers;

use App\Legacy\DeletionBrake;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Models\Member;
use App\Models\SignIn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Sign-in log (spec #1114, #1126, ADR-0038 §12): Legacy's `log` imports as Member and time
 * only. Legacy keeps IP and browser too; nothing reads them, and v2 blanks its own after a year.
 *
 * Legacy writes a `log` row for every sign-in and also for every switch between committees
 * (`user` = `switch`). Only the sign-ins are imported.
 *
 * Unlike every other table, the log keeps the rows v2 wrote itself: it is append-only, and a
 * v2 sign-in during Beta is real history (ADR-0038 §13). So it does not use {@see TableSync},
 * which deletes every row with no Legacy key. The log also has well over a million rows, so it
 * is read in chunks of {@see CHUNK} and never held in memory whole: the keys of one chunk are
 * looked up at a time, new rows are inserted in bulk, and the Legacy IDs this run saw are one
 * bit each. Imported rows still have a `legacy_keys` row, so deletion and the brake work as
 * everywhere else.
 *
 * Each Member's `last_sign_in_at` then moves up to their latest sign-in in the log, and never
 * back: a Tester's v2 sign-in during Beta is later than anything Legacy has, and stays.
 */
final class SignInImporter implements Importer
{
    public const SOURCE = 'log';

    /** Legacy rows read per query. */
    public const CHUNK = 5000;

    /** The `user` Legacy writes for a switch between committees, which is not a sign-in. */
    private const SWITCH = 'switch';

    private Run $run;

    private string $type;

    /** One bit per Legacy log ID this run saw. */
    private string $seen = '';

    public function import(Run $run): void
    {
        $this->run = $run;
        $this->type = (new SignIn)->getMorphClass();
        $counts = $run->counts('sign_ins');

        // A key whose sign-in is gone (its Member was deleted in v2) imports again as new.
        $this->keys()->whereNotIn('model_id', SignIn::query()->select('id'))->delete();

        $orphans = [];
        $last = 0;

        do {
            $rows = $run->legacy->rows($run->legacy->table(self::SOURCE)
                ->select(['ID', 'userID', 'signin'])
                ->where('ID', '>', $last)
                ->where('user', '<>', self::SWITCH)
                ->orderBy('ID')
                ->limit(self::CHUNK))->all();

            if ($rows === []) {
                break;
            }

            $last = (int) end($rows)->ID;

            $known = $this->keys()
                ->whereIn('source_key', array_map(fn (object $row) => (string) $row->ID, $rows))
                ->pluck('model_id', 'source_key')
                ->all();

            $current = SignIn::query()->toBase()->whereIn('id', array_values($known))->get(['id', 'member_id', 'signed_in_at'])->keyBy('id');

            $new = [];

            foreach ($rows as $row) {
                $memberId = MemberImporter::memberId($run, (int) $row->userID);

                if ($memberId === null) {
                    $orphans[] = (int) $row->userID;

                    continue;
                }

                $this->see((int) $row->ID);
                // A TIMESTAMP, which the `legacy` connection reads in UTC; v2 stores UTC.
                $owned = ['member_id' => $memberId, 'signed_in_at' => CarbonImmutable::parse((string) $row->signin, 'UTC')->format('Y-m-d H:i:s')];
                $id = $known[(string) $row->ID] ?? null;

                if ($id === null) {
                    $new[(int) $row->ID] = $owned;
                } elseif ((int) $current[$id]->member_id !== $memberId || substr((string) $current[$id]->signed_in_at, 0, 19) !== $owned['signed_in_at']) {
                    SignIn::query()->toBase()->where('id', $id)->update($owned);
                    $counts->updated++;
                } else {
                    $counts->unchanged++;
                }
            }

            $this->insert($new);
            $counts->inserted += count($new);
        } while (count($rows) === self::CHUNK);

        $this->run->missingMembers('sign_ins', 'log', $orphans);
        $this->deleteUnseen();
        $this->fillLastSignIns();
    }

    /**
     * Move each Member's `last_sign_in_at` up to their latest sign-in in the log, which now holds
     * Legacy's sign-ins and v2's. A later value v2 already holds is kept. Counted under
     * `members.last_sign_in_at`: `members` itself is {@see MemberImporter}'s.
     */
    private function fillLastSignIns(): void
    {
        $counts = $this->run->counts('members.last_sign_in_at');
        $latest = SignIn::query()->toBase()
            ->groupBy('member_id')
            ->selectRaw('member_id, max(signed_in_at) as latest')
            ->pluck('latest', 'member_id');

        foreach ($latest->chunk(Run::BATCH, preserveKeys: true) as $chunk) {
            $held = Member::query()->toBase()->whereIn('id', $chunk->keys())->pluck('last_sign_in_at', 'id');

            foreach ($chunk as $memberId => $at) {
                $at = substr((string) $at, 0, 19);
                $current = $held[$memberId] ?? null;

                if ($current !== null && substr((string) $current, 0, 19) >= $at) {
                    $counts->unchanged++;

                    continue;
                }

                Member::query()->toBase()->where('id', $memberId)->update(['last_sign_in_at' => $at]);
                $counts->updated++;
            }
        }
    }

    /**
     * Insert new sign-ins and their keys.
     *
     * @param  array<int, array{member_id: int, signed_in_at: string}>  $rows  by Legacy ID
     */
    private function insert(array $rows): void
    {
        $keys = [];

        foreach ($rows as $legacyId => $row) {
            $keys[] = [
                'source' => self::SOURCE,
                'source_key' => (string) $legacyId,
                'model_type' => $this->type,
                'model_id' => SignIn::query()->toBase()->insertGetId($row),
                'last_seen_run_id' => $this->run->id,
            ];
        }

        foreach (array_chunk($keys, Run::BATCH) as $chunk) {
            DB::table('legacy_keys')->insert($chunk);
        }
    }

    /**
     * Delete the imported sign-ins whose Legacy row this run did not see. The rows v2 wrote have
     * no key and stay.
     *
     * @throws DeletionBrake
     */
    private function deleteUnseen(): void
    {
        $doomed = [];

        foreach ($this->keys()->select(['id', 'source_key', 'model_id'])->lazyById(self::CHUNK) as $key) {
            if (! $this->wasSeen((int) $key->source_key)) {
                $doomed[(int) $key->id] = (int) $key->model_id;
            }
        }

        if ($doomed !== []) {
            $total = SignIn::query()->count();

            if (! $this->run->allowMassDelete && count($doomed) > $total * Run::BRAKE) {
                throw new DeletionBrake('sign_ins', count($doomed), $total);
            }

            foreach (array_chunk($doomed, Run::BATCH, preserve_keys: true) as $chunk) {
                SignIn::query()->toBase()->whereIn('id', array_values($chunk))->delete();
                $this->keys()->whereIn('id', array_keys($chunk))->delete();
            }

            $this->run->counts('sign_ins')->deleted += count($doomed);
        }

        $this->keys()->update(['last_seen_run_id' => $this->run->id]);
    }

    private function see(int $legacyId): void
    {
        $byte = $legacyId >> 3;

        if (strlen($this->seen) <= $byte) {
            $this->seen .= str_repeat("\0", $byte - strlen($this->seen) + 1);
        }

        $this->seen[$byte] = chr(ord($this->seen[$byte]) | (1 << ($legacyId & 7)));
    }

    private function wasSeen(int $legacyId): bool
    {
        $byte = $legacyId >> 3;

        return $byte < strlen($this->seen) && (ord($this->seen[$byte]) & (1 << ($legacyId & 7))) !== 0;
    }

    private function keys(): Builder
    {
        return DB::table('legacy_keys')->where('model_type', $this->type)->where('source', self::SOURCE);
    }
}
