<?php

namespace App\Legacy\Importers;

use App\Enums\PostAudience;
use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Models\Member;
use App\Models\Post;
use App\Support\Mail\HtmlSanitizer;
use Carbon\CarbonImmutable;

/**
 * Legacy `News` → All Members Posts (spec #1114, #1128). After {@see MemberImporter}: a Post
 * points at its author. `NewsRead` is not imported.
 *
 * Every News item imports, expired or not: Legacy keeps its expired items readable under
 * "Expired items", and v2 has no expiry. Both of Legacy's sources (`DMV`, `ROM`) go to All
 * Members. The date posted is `Dated`. The import owns the whole row, so a pin or an edit made in
 * v2 is put back.
 *
 * The author is the Member whose "first last" name `createdby` holds (Legacy writes the poster's
 * name there, not an id). Most items name nobody: those have no author and are signed as the
 * DMV. A name no Member has gets the same, with one warning.
 *
 * The body is Legacy's HTML made into a Post body: the link markers Legacy expands when it shows
 * an item (`[link]`, `[link2]`, `[link|text|url]`) become links, Legacy's `<div>` paragraphs
 * become `<p>` again, and the result goes through the Post sanitizer ({@see HtmlSanitizer}), so
 * Word styling and images are dropped. A link to a file in Legacy's upload tree (`isURL` 0)
 * keeps only its text: those files are not imported.
 */
final class NewsImporter implements Importer
{
    public const OWNED = ['author_id', 'audience', 'group_id', 'title', 'body', 'pinned', 'edited_at', 'created_at'];

    public const SOURCE = 'News';

    private Run $run;

    /** @var list<int> News IDs with a link to a Legacy file */
    private array $fileLinks = [];

    public function __construct(private readonly HtmlSanitizer $sanitizer = new HtmlSanitizer) {}

    public function import(Run $run): void
    {
        $this->run = $run;
        $posts = $run->sync(Post::class, self::OWNED);
        $authors = $this->authorsByName();
        $unknownAuthors = [];

        foreach ($run->legacy->rows($run->legacy->table(self::SOURCE)->orderBy('ID')) as $row) {
            $title = trim((string) $row->Headline);

            if ($title === '') {
                $run->warn('posts', "News {$row->ID} has no headline: not imported.");

                continue;
            }

            $dated = DateText::date((string) $row->Dated);

            // Legacy's form wrote 1969-12-31 (time zero in Toronto) when it could not read a date.
            if ($dated === null || $dated < '1970-01-02') {
                $run->warn('posts', "News {$row->ID} has no date it was posted (\"{$row->Dated}\"): not imported.");

                continue;
            }

            $name = self::nameKey((string) $row->createdby);
            $authorId = $name === '' ? null : ($authors[$name] ?? null);

            if ($name !== '' && $authorId === null) {
                $unknownAuthors[] = (int) $row->ID;
            }

            $posts->put(self::SOURCE, $row->ID, owned: [
                'author_id' => $authorId,
                'audience' => PostAudience::AllMembers,
                'group_id' => null,
                'title' => $title,
                'body' => $this->body($row),
                'pinned' => false,
                'edited_at' => null,
                'created_at' => CarbonImmutable::parse($dated, config('app.org_timezone'))->utc(),
            ]);
        }

        if ($unknownAuthors !== []) {
            $run->warn('posts', count($unknownAuthors).' News items name an author Legacy has no Member for (News IDs '.implode(', ', $unknownAuthors).'): signed as the DMV.');
        }

        if ($this->fileLinks !== []) {
            $run->warn('posts', count($this->fileLinks).' News items link to a file in Legacy\'s upload tree, which is not imported (News IDs '.implode(', ', $this->fileLinks).'): the link text is kept without the link.');
        }
    }

    /**
     * The imported Members by "first last" name, as Legacy writes `createdby`. A name two
     * Members share names nobody for sure, so it is left out.
     *
     * @return array<string, int>
     */
    private function authorsByName(): array
    {
        $ids = [];

        $query = $this->run->legacy->table(MemberImporter::SOURCE)->select('MemberID', 'First_Name', 'Last_Name');

        foreach ($this->run->legacy->rows($query) as $row) {
            $ids[self::nameKey($row->First_Name.' '.$row->Last_Name)][] = (int) $row->MemberID;
        }

        $authors = [];

        foreach ($ids as $name => $memberIds) {
            $id = count($memberIds) === 1 ? $this->run->idOf(Member::class, MemberImporter::SOURCE, $memberIds[0]) : null;

            if ($id !== null) {
                $authors[$name] = $id;
            }
        }

        return $authors;
    }

    private static function nameKey(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/', ' ', trim($name)));
    }

    /** The Post body of a News row. */
    private function body(object $row): string
    {
        $html = (string) $row->Message;
        if (stripos($html, '[link]') !== false) {
            $html = str_ireplace('[link]', $this->link($row, (string) $row->LinkText, (string) $row->Link, (int) $row->isURL), $html);
        }

        if (stripos($html, '[link2]') !== false) {
            $html = str_ireplace('[link2]', $this->link($row, (string) $row->LinkText2, (string) $row->Link2, (int) $row->isURL2), $html);
        }

        // `[link|text|url]` (or `[link|text|url|target]`): Legacy strips the tags a paste leaves
        // inside the marker, even between `[link` and the first `|`.
        $html = (string) preg_replace_callback('/\[link((?:\s|<[^>]*>)*\|.*?)\]/is', function (array $match): string {
            $parts = array_map(trim(...), explode('|', ltrim(trim(strip_tags($match[1])), '|')));

            return self::anchor($parts[1] ?? '', $parts[0]);
        }, $html);

        // Legacy turned each `<p>` into a `<div>`; the Post sanitizer keeps `<p>` and unwraps `<div>`.
        // Word's namespaced tags (`<o:p>`) go first: the HTML parser reads `<o:p>` as a `<p>`.
        $html = (string) preg_replace(
            ['/<\/?[a-z]+:[a-z]+\b[^>]*>/i', '/<div\b[^>]*>/i', '/<\/div\s*>/i'],
            ['', '<p>', '</p>'],
            $html,
        );

        return $this->sanitizer->sanitize($html);
    }

    /** What a `[link]` marker becomes: a link, the text alone for a Legacy file, or nothing. */
    private function link(object $row, string $text, string $url, int $isUrl): string
    {
        $text = trim($text);

        if ($text === '' || trim($url) === '') {
            return e($text);
        }

        if ($isUrl !== 1) {
            if (! in_array((int) $row->ID, $this->fileLinks, true)) {
                $this->fileLinks[] = (int) $row->ID;
            }

            return e($text);
        }

        return self::anchor(trim($url), $text);
    }

    private static function anchor(string $url, string $text): string
    {
        return '<a href="'.e($url).'">'.e($text).'</a>';
    }
}
