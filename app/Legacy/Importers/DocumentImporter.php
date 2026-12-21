<?php

namespace App\Legacy\Importers;

use App\Enums\DocumentKind;
use App\Enums\DocumentVisibility;
use App\Enums\MeetingFileKind;
use App\Legacy\DocumentFiles;
use App\Legacy\Importer;
use App\Legacy\Maps\GroupMap;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\MeetingFile;
use App\Support\DocumentStorage;
use App\Support\SafeFilename;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Ramsey\Uuid\Uuid;

/**
 * The document libraries (#1127, spec #1114, ADR-0030): Legacy's general library and the Data
 * Sheets of Docents and ROMWalks become each Group's Folders, Document categories and Documents.
 * Only what Legacy shows imports: a row switched off, or under a Topic, Sub-topic, section, tour
 * or walk switched off, does not. After the run commits, {@see DocumentFiles} copies the files.
 *
 * - General library: a Topic (`InfoCategory`) is a top-level Folder, a Sub-topic (`InfoSubject`)
 *   a Folder in it, a sheet (`InfoSheet`) a file or link Document. The library belongs to the
 *   sub-committee's Group when the Topic names one, else the committee's; `Members` and `home`
 *   both go to the DMV root. A committee's private Topic is read by the Group, any other by every
 *   Member. A sub-committee's Topics are the sub-group's only: Legacy showed them on the
 *   sub-committee's own page.
 * - Docents' Data Sheets: a tour category (`docentCategory`) is a top-level Folder, its sections
 *   (`docentsection`) its Document categories, a tour (`docenttour`) a Folder under its section,
 *   a sheet (`docentFactsheet`) a Document. The root's Document categories keep the Data Sheets
 *   apart from the Publications (ADR-0030 §4).
 * - ROMWalks' Data Sheets: a top-level "Walks" Folder holds a Folder per walk (`walkerWalk`) that
 *   has sheets (`walkerFactsheet`).
 * - Legacy's "original" files, which only Chairs saw, go in a top-level "Originals" Folder read
 *   by the Group, under copies of their Topic and Sub-topic Folders (ADR-0030 §9).
 * - Meeting files (ADR-0044 §4, §7): the agenda, minutes and up to six reports of a `Meeting`
 *   attach to the meeting {@see HoursImporter} imported, as `meeting_files`, not to the Group's
 *   library. Executive meetings' and hidden meetings' files import too: the meeting's
 *   Participants, or its draft state, decide who opens them. A report keeps its Legacy name; one
 *   Legacy stored as a web address is a link file. A meeting the meeting import left out brings
 *   no files: that import reports it.
 *
 * A file's disk name is a UUID made from its Legacy path, so two rows that name one file share it
 * and the copy finds it again each night. The Legacy path never becomes a v2 path.
 */
final class DocumentImporter implements Importer
{
    /** The columns the import owns, per table. */
    public const FOLDER_OWNED = ['group_id', 'parent_id', 'category_id', 'name', 'visibility'];

    public const CATEGORY_OWNED = ['group_id', 'folder_id', 'name'];

    public const DOCUMENT_OWNED = [
        'group_id', 'folder_id', 'category_id', 'title', 'description', 'kind', 'url',
        'original_filename', 'storage_path', 'uploaded_at', 'uploaded_by_id',
    ];

    public const MEETING_FILE_OWNED = ['meeting_id', 'kind', 'name', 'url', 'original_filename', 'storage_path'];

    /** The UUID namespace of the disk names made from Legacy paths. Never change it: every file would copy again. */
    private const PATH_NAMESPACE = '0b1f6c8e-5d0a-4f0e-9a51-6c1e2b7d4a10';

    private const ORIGINAL = ':original';

    private Run $run;

    private TableSync $folders;

    private TableSync $categories;

    private TableSync $documents;

    /** @var array<string, int> v2 Group id by lowercase committee symbol */
    private array $committees;

    /** @var array<string, true> "group|parent|lowercase name" of the Folders and categories this run named */
    private array $names = [];

    /** @var array<int, int> the Originals Folder by Group id */
    private array $originals = [];

    /** @var array<string, array{path: string, legacy: string, label: string}> the files to copy, by storage path */
    private array $files = [];

    public function import(Run $run): void
    {
        $this->run = $run;
        $this->folders = $run->sync(DocumentFolder::class, self::FOLDER_OWNED, parentColumn: 'parent_id');
        $this->categories = $run->sync(DocumentCategory::class, self::CATEGORY_OWNED);
        $this->documents = $run->sync(Document::class, self::DOCUMENT_OWNED);
        $run->counts(DocumentFiles::AREA);

        $this->committees = GroupImporter::committeeIds($run);
        if (isset($this->committees['members'])) {
            $this->committees['home'] = $this->committees['members'];
        }

        // Docents' root categories first: their Topics sit under Publications.
        $publications = $this->importDocentDataSheets();
        $this->importLibrary($publications);
        $this->importWalkerDataSheets();
        $this->importMeetingFiles();

        $files = $this->files;
        $run->afterCommit(fn () => (new DocumentFiles)->copy($run, $files));
    }

    /**
     * The general library: Topics, Sub-topics and sheets.
     *
     * @param  array<int, int>  $topicCategory  the root Document category a Group's Topics go under
     */
    private function importLibrary(array $topicCategory): void
    {
        $legacy = $this->run->legacy;

        /** @var array<int, array{group: int, folder: int, name: string}> $topics */
        $topics = [];
        foreach ($legacy->rows($legacy->table('InfoCategory')->where('Active', 1)->orderBy('ID')) as $row) {
            $name = self::name($row->Name, "Topic {$row->ID}");
            $sub = (int) $row->subCommitteeID;

            if ($sub === 0 && in_array(strtolower(trim($row->committee)), GroupMap::DROPPED, true)) {
                continue;
            }

            $groupId = $sub !== 0
                ? $this->run->idOf(Group::class, GroupImporter::SUB_COMMITTEE, $sub)
                : ($this->committees[strtolower(trim($row->committee))] ?? null);

            if ($groupId === null) {
                $this->run->warn('document_folders', "Topic \"{$name}\" (InfoCategory {$row->ID}) belongs to the "
                    .($sub !== 0 ? "sub-committee {$sub}" : "committee \"{$row->committee}\"")
                    .', which v2 does not have: not imported, nor its documents.');

                continue;
            }

            $visibility = $sub === 0 && (int) $row->isPrivate === 0 ? DocumentVisibility::Members : DocumentVisibility::Group;
            $folder = $this->folder('InfoCategory', $row->ID, $groupId, null, $name, $visibility, $topicCategory[$groupId] ?? null);
            $topics[(int) $row->ID] = ['group' => $groupId, 'folder' => $folder, 'name' => $name];
        }

        /** @var array<int, array{topic: int, folder: int, name: string}> $subTopics */
        $subTopics = [];
        foreach ($legacy->rows($legacy->table('InfoSubject')->where('Active', 1)->orderBy('ID')) as $row) {
            $topic = $topics[(int) $row->CategoryID] ?? null;

            if ($topic !== null) {
                $name = self::name($row->Name, "Sub-topic {$row->ID}");
                $folder = $this->folder('InfoSubject', $row->ID, $topic['group'], $topic['folder'], $name);
                $subTopics[(int) $row->ID] = ['topic' => (int) $row->CategoryID, 'folder' => $folder, 'name' => $name];
            }
        }

        foreach ($legacy->rows($legacy->table('InfoSheet')->where('Active', 1)->orderBy('ID')) as $row) {
            $topicId = (int) $row->CategoryID;
            $topic = $topics[$topicId] ?? null;
            $subTopicId = (int) $row->SubjectID;
            $subTopic = $subTopics[$subTopicId] ?? null;

            // Legacy shows a sheet only under its own live Topic and Sub-topic.
            if ($topic === null || ($subTopicId !== 0 && ($subTopic === null || $subTopic['topic'] !== $topicId))) {
                continue;
            }

            if ((int) $row->Original === 1) {
                $folder = $this->folder('InfoCategory'.self::ORIGINAL, $topicId, $topic['group'], $this->originals($topic['group']), $topic['name']);
                if ($subTopic !== null) {
                    $folder = $this->folder('InfoSubject'.self::ORIGINAL, $subTopicId, $topic['group'], $folder, $subTopic['name']);
                }
            } else {
                $folder = $subTopic['folder'] ?? $topic['folder'];
            }

            $this->document('InfoSheet', $row, $topic['group'], $folder, (int) $row->isURL === 1);
        }
    }

    /**
     * Docents' Data Sheets: tour categories, sections, tours and sheets. Returns the Publications
     * category of the Docents' root, by Group id, for their Topics.
     *
     * @return array<int, int>
     */
    private function importDocentDataSheets(): array
    {
        $legacy = $this->run->legacy;
        $groupId = $this->committees['docent'] ?? null;
        $tourCategories = $legacy->rows($legacy->table('docentCategory')->orderBy('ID'))->all();

        if ($groupId === null || $tourCategories === []) {
            return [];
        }

        $dataSheets = $this->category('library', 'docent:data-sheets', $groupId, null, 'Data Sheets');
        $publications = $this->category('library', 'docent:publications', $groupId, null, 'Publications');

        /** @var array<int, array{folder: int, name: string}> $folders */
        $folders = [];
        foreach ($tourCategories as $row) {
            $name = self::name($row->TourCategory, "Category {$row->ID}");
            $folders[(int) $row->ID] = [
                'folder' => $this->folder('docentCategory', $row->ID, $groupId, null, $name, DocumentVisibility::Group, $dataSheets),
                'name' => $name,
            ];
        }

        /** @var array<int, array{category: int, tourCategory: int}> $sections */
        $sections = [];
        foreach ($legacy->rows($legacy->table('docentsection')->where('Active', 1)->orderBy('ID')) as $row) {
            $parent = $folders[(int) $row->CategoryID] ?? null;

            if ($parent !== null) {
                $sections[(int) $row->ID] = [
                    'category' => $this->category('docentsection', $row->ID, $groupId, $parent['folder'], self::name($row->SectionName, "Section {$row->ID}")),
                    'tourCategory' => (int) $row->CategoryID,
                ];
            }
        }

        /** @var array<int, array{folder: int, name: string, tourCategory: int}> $tours */
        $tours = [];
        foreach ($legacy->rows($legacy->table('docenttour')->where('Active', 1)->orderBy('ID')) as $row) {
            $section = $sections[(int) $row->SectionID] ?? null;

            if ($section !== null) {
                $name = self::name($row->Name, "Tour {$row->ID}");
                $tours[(int) $row->ID] = [
                    'folder' => $this->folder('docenttour', $row->ID, $groupId, $folders[$section['tourCategory']]['folder'], $name, null, $section['category']),
                    'name' => $name,
                    'tourCategory' => $section['tourCategory'],
                ];
            }
        }

        foreach ($legacy->rows($legacy->table('docentFactsheet')->orderBy('ID')) as $row) {
            $tourId = (int) $row->TourID;
            $tour = $tours[$tourId] ?? null;

            if ($tour === null) {
                continue;
            }

            $folder = $tour['folder'];
            if ((int) $row->Original === 1) {
                $tourCategory = $tour['tourCategory'];
                $folder = $this->folder('docentCategory'.self::ORIGINAL, $tourCategory, $groupId, $this->originals($groupId), $folders[$tourCategory]['name']);
                $folder = $this->folder('docenttour'.self::ORIGINAL, $tourId, $groupId, $folder, $tour['name']);
            }

            $this->document('docentFactsheet', $row, $groupId, $folder);
        }

        return [$groupId => $publications];
    }

    /** ROMWalks' Data Sheets: a Folder per live walk that has sheets, in one "Walks" Folder. */
    private function importWalkerDataSheets(): void
    {
        $legacy = $this->run->legacy;
        $groupId = $this->committees['walker'] ?? null;

        if ($groupId === null) {
            return;
        }

        $walks = $legacy->rows($legacy->table('walkerWalk')->where('Active', 1)->orderBy('ID'))
            ->mapWithKeys(fn (object $row) => [(int) $row->ID => self::name($row->Name, "Walk {$row->ID}")])
            ->all();

        $folders = [];
        foreach ($legacy->rows($legacy->table('walkerFactsheet')->orderBy('ID')) as $row) {
            $walkId = (int) $row->WalkID;

            if (! isset($walks[$walkId])) {
                continue;
            }

            $folders[$walkId] ??= $this->folder('walkerWalk', $walkId, $groupId,
                $this->folder('library', 'walker:walks', $groupId, null, 'Walks', DocumentVisibility::Group),
                $walks[$walkId]);

            $this->document('walkerFactsheet', $row, $groupId, $folders[$walkId]);
        }
    }

    /** Each meeting's agenda, minutes and up to six reports, as files of the imported meeting. */
    private function importMeetingFiles(): void
    {
        $legacy = $this->run->legacy;
        $meetingFiles = $this->run->sync(MeetingFile::class, self::MEETING_FILE_OWNED);
        $columns = ['AgendaURL' => 'agenda', 'MinutesURL' => 'minutes'];
        foreach (range(1, 6) as $n) {
            $columns["Reports{$n}URL"] = "report{$n}";
        }

        $query = $legacy->table(HoursImporter::MEETING)
            ->select(['ID', 'Description', ...array_keys($columns), ...array_map(fn (int $n) => "Reports{$n}Name", range(1, 6))])
            ->orderBy('ID');

        foreach ($legacy->rows($query) as $row) {
            // The meeting import placed the meeting on its Group, or reported why it left it out.
            $meetingId = $this->run->idOf(Meeting::class, HoursImporter::MEETING, $row->ID);

            if ($meetingId === null) {
                continue;
            }

            foreach ($columns as $column => $key) {
                $target = trim((string) $row->{$column});

                if ($target === '') {
                    continue;
                }

                $kind = match ($key) {
                    'agenda' => MeetingFileKind::Agenda,
                    'minutes' => MeetingFileKind::Minutes,
                    default => MeetingFileKind::Report,
                };
                $name = $kind === MeetingFileKind::Report
                    ? self::name($row->{str_replace('URL', 'Name', $column)}, 'Report '.substr($key, 6))
                    : null;
                $title = trim((string) $row->Description);
                $label = 'Meeting file "'.($title === '' ? '' : "{$title}: ").($name ?? ucfirst($key)).'" ('.HoursImporter::MEETING." {$row->ID})";

                $file = $this->file($target, $label, str_starts_with(strtolower($target), 'http'));

                if ($file !== null) {
                    $meetingFiles->put(HoursImporter::MEETING, "{$row->ID}:{$key}", [
                        'meeting_id' => $meetingId,
                        'kind' => $kind,
                        'name' => $name,
                        ...$file,
                    ]);
                }
            }
        }
    }

    /** A Group's "Originals" Folder, for the files Legacy kept apart as originals. */
    private function originals(int $groupId): int
    {
        return $this->originals[$groupId] ??= $this->folder('library', "originals:{$groupId}", $groupId, null, 'Originals', DocumentVisibility::Group);
    }

    /**
     * Write one Folder and return its id. A top-level Folder carries its visibility; a
     * subfolder inherits it.
     */
    private function folder(string $source, int|string $key, int $groupId, ?int $parentId, string $name, ?DocumentVisibility $visibility = null, ?int $categoryId = null): int
    {
        if ($this->folders->has($source, $key) && $this->folders->idOf($source, $key) !== null) {
            return $this->folders->idOf($source, $key);
        }

        $owned = [
            'group_id' => $groupId,
            'parent_id' => $parentId,
            'category_id' => $categoryId,
            'name' => $this->unique("folder|{$groupId}|{$parentId}", $name, $key),
            'visibility' => $parentId === null ? ($visibility ?? DocumentVisibility::Group) : null,
        ];

        $sameName = DocumentFolder::query()->where('group_id', $groupId)->where('parent_id', $parentId);

        return $this->place($this->folders, $source, $key, $sameName, $owned);
    }

    /** Write one Document category of a Folder (or of the library root) and return its id. */
    private function category(string $source, int|string $key, int $groupId, ?int $folderId, string $name): int
    {
        $owned = [
            'group_id' => $groupId,
            'folder_id' => $folderId,
            'name' => $this->unique("category|{$groupId}|{$folderId}", $name, $key),
        ];

        $sameName = DocumentCategory::query()->where('group_id', $groupId)->where('folder_id', $folderId);

        return $this->place($this->categories, $source, $key, $sameName, $owned);
    }

    /**
     * Write a Folder or Document category, whose name is unique in its place. A new one whose
     * name v2 already has there takes over v2's row if v2 made it. If an import made it (a
     * Legacy row switched off today, whose row the run deletes at its end), the new one takes
     * its Legacy key in its name until the old row is gone, so the run never trips the unique
     * index.
     *
     * @param  Builder<DocumentFolder>|Builder<DocumentCategory>  $sameName  the rows in the same place
     * @param  array<string, mixed>  $owned
     */
    private function place(TableSync $sync, string $source, int|string $key, Builder $sameName, array $owned): int
    {
        if (! $sync->has($source, $key)) {
            $existing = $sameName->where('name', $owned['name'])->value('id');

            if ($existing !== null && ! $sync->isKeyed($existing)) {
                return $sync->adopt($source, $key, $existing, $owned);
            }

            if ($existing !== null) {
                $owned['name'] = "{$owned['name']} ({$key})";
            }
        }

        return $sync->put($source, $key, $owned);
    }

    /** Write one Document from a Legacy sheet row (`Name`, `Filename`, `Comment`, `Update`). */
    private function document(string $source, object $row, int $groupId, int $folderId, bool $isLink = false): void
    {
        $title = self::text($row->Name);
        $file = $this->file((string) $row->Filename, 'Document "'.($title ?? '').'" ('.$source.' '.$row->ID.')', $isLink);

        if ($file === null) {
            return;
        }

        $owned = [
            'group_id' => $groupId,
            'folder_id' => $folderId,
            'category_id' => null,
            'title' => $title,
            'description' => self::text($row->Comment),
            'kind' => $isLink ? DocumentKind::Link : DocumentKind::File,
            ...$file,
            'uploaded_at' => self::instant($row->Update),
            // Only a sheet names its uploader. One whose Member row Legacy deleted has none.
            'uploaded_by_id' => MemberImporter::memberId($this->run, $row->MemberID ?? null),
        ];

        $this->documents->put($source, $row->ID, $owned);
    }

    /**
     * The `url`, `original_filename` and `storage_path` of a Legacy file or link, and the file
     * queued for the copy. A file names a path under Legacy's web root; a link a web address.
     * Null, with a warning, when it names neither. `$label` names the row in the warnings.
     *
     * @return ?array{url: ?string, original_filename: ?string, storage_path: ?string}
     */
    private function file(string $target, string $label, bool $isLink): ?array
    {
        $target = trim($target);

        if ($isLink) {
            $url = self::url($target);

            if ($url === null) {
                $this->run->warn('documents', "{$label} is a link with no web address (\"{$target}\"): not imported.");

                return null;
            }

            return ['url' => $url, 'original_filename' => null, 'storage_path' => null];
        }

        $path = ltrim(str_replace('\\', '/', $target), '/');

        if ($path === '' || in_array('..', explode('/', $path), true)) {
            $this->run->warn('documents', "{$label} names no file in the Legacy upload tree (\"{$target}\"): not imported.");

            return null;
        }

        $storagePath = DocumentStorage::DIRECTORY.'/'.Uuid::uuid5(self::PATH_NAMESPACE, $path)->toString();
        $this->files[$storagePath] ??= ['path' => $path, 'legacy' => $target, 'label' => $label];

        return ['url' => null, 'original_filename' => SafeFilename::from(basename($path)), 'storage_path' => $storagePath];
    }

    /**
     * A Folder or category name not yet used in its place this run. Legacy names don't repeat
     * inside one library today; where two sources meet (Data Sheets and Topics), the second gets
     * its Legacy key.
     */
    private function unique(string $place, string $name, int|string $key): string
    {
        if (isset($this->names[$place.'|'.mb_strtolower($name)])) {
            $name = "{$name} ({$key})";
        }

        $this->names[$place.'|'.mb_strtolower($name)] = true;

        return $name;
    }

    /** Legacy text, trimmed; null when empty. */
    private static function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** A Folder's name, or a stand-in when Legacy has none. */
    private static function name(?string $value, string $fallback): string
    {
        return mb_substr(self::text($value) ?? $fallback, 0, 255);
    }

    /** A Legacy TIMESTAMP (read in UTC), or null for none or a zero date. */
    private static function instant(?string $value): ?Carbon
    {
        if ($value === null || str_starts_with($value, '0000')) {
            return null;
        }

        return Carbon::parse($value, 'UTC');
    }

    /**
     * The web address of a Legacy link: as stored, the first one inside the text, or a bare
     * domain with `https://` put in front. Null when the text holds none.
     */
    private static function url(string $target): ?string
    {
        if (preg_match('#https?://\S+#i', $target, $match) === 1) {
            return $match[0];
        }

        if (preg_match('#^[a-z0-9-]+(\.[a-z0-9-]+)+(/\S*)?$#i', $target) === 1) {
            return 'https://'.$target;
        }

        return null;
    }
}
