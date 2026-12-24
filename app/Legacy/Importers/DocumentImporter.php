<?php

namespace App\Legacy\Importers;

use App\Enums\DocumentKind;
use App\Enums\DocumentVisibility;
use App\Enums\MeetingFileKind;
use App\Legacy\DocumentFiles;
use App\Legacy\Importer;
use App\Legacy\Maps\DataSheetMap;
use App\Legacy\Maps\GroupMap;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Legacy\UniqueNames;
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
 * The document libraries (#1127, spec #1114, ADR-0030): Legacy's general library and the tables
 * some Groups kept their own documents in become each Group's Folders, Document categories and
 * Documents.
 * Only what Legacy shows imports: a row switched off, or under a Topic, Sub-topic, section, tour
 * or walk switched off, does not. After the run commits, {@see DocumentFiles} copies the files.
 *
 * - General library: a Topic (`InfoCategory`) is a top-level Folder, a Sub-topic (`InfoSubject`)
 *   a Folder in it, a sheet (`InfoSheet`) a file or link Document. The library belongs to the
 *   sub-committee's Group when the Topic names one, else the committee's; `Members` and `home`
 *   both go to the DMV root. A committee's private Topic is read by the Group, any other by every
 *   Member. A sub-committee's Topics are the sub-group's only: Legacy showed them on the
 *   sub-committee's own page.
 * - The Data Sheets of Docents, and their copies at Gallery Interpreters, Guides du ROM and
 *   ROMForYou (#1245), by one method over {@see DataSheetMap}: a category is a top-level Folder,
 *   its sections its Document categories, a gallery (a Docents tour, a ROMForYou presentation) a
 *   Folder, a sheet a Document. The root's Document categories keep them, under their Legacy
 *   menu's name, apart from the Topics, under Publications (ADR-0030 §4).
 * - ROMWalks' Data Sheets: a top-level "Walks" Folder holds a Folder per walk (`walkerWalk`) that
 *   has a script, a map or sheets (`walkerFactsheet`).
 * - Les Amis Francophiles' presentations (`famisPresentation`, #1245): one top-level
 *   "Présentations" Folder with every file of every talk Legacy shows, as Legacy's one list. A
 *   title starts with the talk's number, so the files sort in order.
 * - Legacy's "original" files, which only officers saw, go in a top-level "Originals" Folder read
 *   by the Group, under copies of the Folders they were in (ADR-0030 §9).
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

    /** @var array<string, true> "group|parent|name key" of the Folders and categories this run named */
    private array $names = [];

    /** @var array<int, string> committee symbol by Group id, of the Groups with Data Sheets */
    private array $dataSheetGroups = [];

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

        // Before the general library: the Topics of a Group with Data Sheets sit under Publications.
        foreach (array_keys(DataSheetMap::LIBRARIES) as $symbol) {
            $this->importDataSheets($symbol);
        }
        $this->importLibrary();
        $this->importWalkerDataSheets();
        $this->importPresentations();
        $this->importMeetingFiles();

        $files = $this->files;
        $run->afterCommit(fn () => (new DocumentFiles)->copy($run, $files));
    }

    /** The general library: Topics, Sub-topics and sheets. */
    private function importLibrary(): void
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
            $folder = $this->folder('InfoCategory', $row->ID, $groupId, null, $name, $visibility, $this->publications($groupId));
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
     * One Group's Data Sheets ({@see DataSheetMap}): categories, sections, galleries and their
     * documents.
     */
    private function importDataSheets(string $symbol): void
    {
        $map = DataSheetMap::LIBRARIES[$symbol];
        $legacy = $this->run->legacy;
        $groupId = $this->committees[$symbol] ?? null;
        $rows = $legacy->rows($legacy->table($map['category']['table'])
            ->when($map['category']['active'], fn ($query) => $query->where('Active', 1))
            ->orderBy('ID'))->all();

        if ($groupId === null || $rows === []) {
            return;
        }

        $this->dataSheetGroups[$groupId] = $symbol;
        $menu = $this->category('library', "{$symbol}:data-sheets", $groupId, null, $map['menu']);

        /** @var array<int, array{folder: int, name: string}> $categories */
        $categories = [];
        foreach ($rows as $row) {
            $name = self::name($row->{$map['category']['name']}, "Category {$row->ID}");
            $categories[(int) $row->ID] = [
                'folder' => $this->folder($map['category']['table'], $row->ID, $groupId, null, $name, $map['visibility'], $menu),
                'name' => $name,
            ];
        }

        /** @var array<int, array{id: int, category: int}> $sections */
        $sections = [];
        if ($map['section'] !== null) {
            foreach ($legacy->rows($legacy->table($map['section']['table'])->where('Active', 1)->orderBy('ID')) as $row) {
                $parent = $categories[(int) $row->CategoryID] ?? null;

                if ($parent !== null) {
                    $name = self::name($row->{$map['section']['name']}, "Section {$row->ID}");
                    $sections[(int) $row->ID] = [
                        'id' => $this->category($map['section']['table'], $row->ID, $groupId, $parent['folder'], $name),
                        'category' => (int) $row->CategoryID,
                    ];
                }
            }
        }

        $galleryTable = $map['gallery']['table'];
        /** @var array<int, array{folder: int, name: string, category: int}> $galleries */
        $galleries = [];
        foreach ($legacy->rows($legacy->table($galleryTable)->where('Active', 1)->orderBy('ID')) as $row) {
            $sectionId = $map['gallery']['section'] === null ? 0 : (int) $row->{$map['gallery']['section']};
            $section = $sections[$sectionId] ?? null;
            $categoryId = $map['gallery']['category'] === null ? ($section['category'] ?? 0) : (int) $row->{$map['gallery']['category']};

            // Legacy shows a gallery only under its own live category and section.
            if (! isset($categories[$categoryId]) || ($sectionId !== 0 && ($section === null || $section['category'] !== $categoryId))) {
                continue;
            }

            $name = self::name($row->Name, "Gallery {$row->ID}");
            $folder = $this->folder($galleryTable, $row->ID, $groupId, $categories[$categoryId]['folder'], $name, null, $section['id'] ?? null);
            $galleries[(int) $row->ID] = ['folder' => $folder, 'name' => $name, 'category' => $categoryId];

            $this->fileColumns($galleryTable, $row, $groupId, $folder, $map['files']);
        }

        if ($map['sheets'] === null) {
            return;
        }

        foreach ($legacy->rows($legacy->table($map['sheets']['table'])->orderBy('ID')) as $row) {
            $galleryId = (int) $row->{$map['sheets']['gallery']};
            $gallery = $galleries[$galleryId] ?? null;

            if ($gallery === null) {
                continue;
            }

            $folder = $gallery['folder'];
            if ((int) $row->Original === 1) {
                $categoryId = $gallery['category'];
                $folder = $this->folder($map['category']['table'].self::ORIGINAL, $categoryId, $groupId, $this->originals($groupId), $categories[$categoryId]['name']);
                $folder = $this->folder($galleryTable.self::ORIGINAL, $galleryId, $groupId, $folder, $gallery['name']);
            }

            $this->document($map['sheets']['table'], $row, $groupId, $folder);
        }
    }

    /** The root Document category a Group's Topics go under: Publications beside Data Sheets, else none. */
    private function publications(int $groupId): ?int
    {
        $symbol = $this->dataSheetGroups[$groupId] ?? null;

        if ($symbol === null) {
            return null;
        }

        return $this->categories->idOf('library', "{$symbol}:publications")
            ?? $this->category('library', "{$symbol}:publications", $groupId, null, 'Publications');
    }

    /** ROMWalks' Data Sheets: a Folder per live walk that has a script, a map or sheets, in one "Walks" Folder. */
    private function importWalkerDataSheets(): void
    {
        $legacy = $this->run->legacy;
        $groupId = $this->committees['walker'] ?? null;

        if ($groupId === null) {
            return;
        }

        $walks = $legacy->rows($legacy->table('walkerWalk')->where('Active', 1)->orderBy('ID'))->keyBy('ID')->all();
        $folderOf = fn (int $walkId): int => $this->folder('walkerWalk', $walkId, $groupId,
            $this->folder('library', 'walker:walks', $groupId, null, 'Walks', DocumentVisibility::Group),
            self::name($walks[$walkId]->Name, "Walk {$walkId}"));

        foreach ($legacy->rows($legacy->table('walkerFactsheet')->orderBy('ID')) as $row) {
            if (isset($walks[(int) $row->WalkID])) {
                $this->document('walkerFactsheet', $row, $groupId, $folderOf((int) $row->WalkID));
            }
        }

        foreach ($walks as $walkId => $row) {
            if (trim($row->ScriptFilename.$row->MapFilename) !== '') {
                $this->fileColumns('walkerWalk', $row, $groupId, $folderOf($walkId), ['ScriptFilename' => 'Full Script', 'MapFilename' => 'Map of walk']);
            }
        }
    }

    /**
     * Les Amis Francophiles' presentations: every file of every talk Legacy shows, in one Folder.
     * A talk with several files puts each one's Legacy name after the title. The description
     * keeps the columns Legacy listed beside it: the date, the presenter and the reviewer.
     */
    private function importPresentations(): void
    {
        $legacy = $this->run->legacy;
        $groupId = $this->committees['famis'] ?? null;

        if ($groupId === null) {
            return;
        }

        foreach ($legacy->rows($legacy->table('famisPresentation')->where('ShowHide', 1)->orderBy('ID')) as $row) {
            $files = array_filter(range(1, 6), fn (int $n) => trim((string) $row->{"Reports{$n}URL"}) !== '');

            if ($files === []) {
                continue;
            }

            $folder = $this->folder('library', 'famis:presentations', $groupId, null, 'Présentations', DocumentVisibility::Members);
            $talk = self::name($row->Education, "Présentation {$row->ID}");
            $presenter = self::text($row->Presenter);
            $reviewer = self::text($row->Researcher);
            // French in every language: it is the Group's own content, with Legacy's column names.
            $description = implode(' · ', array_filter([
                str_starts_with($row->_When, '0000') ? null : substr($row->_When, 0, 10),
                $presenter === null ? null : "Présentateur : {$presenter}",
                $reviewer === null ? null : "Relecteur : {$reviewer}",
            ]));

            $titles = [];
            foreach ($files as $n) {
                $suffix = count($files) > 1 ? ' ('.self::name($row->{"Reports{$n}Name"}, "Report {$n}").')' : '';
                $titles["Reports{$n}URL"] = mb_substr($talk, 0, max(0, 255 - mb_strlen($suffix))).$suffix;
            }

            $this->fileColumns('famisPresentation', $row, $groupId, $folder, $titles, self::text($description));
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

                $file = $this->file($target, $label, self::isAddress($target));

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
     * name v2 already has there takes over v2's row if v2 made it. Any other row that still has
     * the name (one Legacy switched off or renamed today, or one v2 made) keeps it until the run
     * ends, so this one takes its Legacy key in its name until the next run. The run never trips
     * the unique index.
     *
     * @param  Builder<DocumentFolder>|Builder<DocumentCategory>  $sameName  the rows in the same place
     * @param  array<string, mixed>  $owned
     */
    private function place(TableSync $sync, string $source, int|string $key, Builder $sameName, array $owned): int
    {
        $existing = $sameName->where('name', $owned['name'])->value('id');

        if ($existing !== null && $existing !== $sync->knownId($source, $key)) {
            if (! $sync->has($source, $key) && ! $sync->isKeyed($existing)) {
                return $sync->adopt($source, $key, $existing, $owned);
            }

            $owned['name'] = "{$owned['name']} ({$key})";
        }

        return $sync->put($source, $key, $owned);
    }

    /** Write one Document from a Legacy sheet row (`Name`, `Filename`, `Comment`, `Update`). */
    private function document(string $source, object $row, int $groupId, int $folderId, ?bool $isLink = null): void
    {
        $this->putDocument($source, $row->ID, $row->ID, $groupId, $folderId, self::text($row->Name), $row->Filename, $isLink, [
            'description' => self::text($row->Comment),
            'uploaded_at' => self::instant($row->Update),
            // Only a sheet names its uploader. One whose Member row Legacy deleted has none.
            'uploaded_by_id' => MemberImporter::memberId($this->run, $row->MemberID ?? null),
        ]);
    }

    /**
     * Write a Document for each file column of a Legacy row that is filled in. One row can have
     * several, so the key is the row's ID and the column. Legacy keeps no upload date for them.
     *
     * @param  array<string, string>  $columns  the Document's title by column
     */
    private function fileColumns(string $source, object $row, int $groupId, int $folderId, array $columns, ?string $description = null): void
    {
        foreach ($columns as $column => $title) {
            if (trim((string) $row->{$column}) !== '') {
                $this->putDocument($source, "{$row->ID}:{$column}", $row->ID, $groupId, $folderId, $title, $row->{$column}, null, [
                    'description' => $description,
                    'uploaded_at' => null,
                    'uploaded_by_id' => null,
                ]);
            }
        }
    }

    /**
     * Write one Document, unless its row names no file and no web address.
     *
     * @param  bool|null  $isLink  null: a link when the target starts like a web address
     * @param  array{description: ?string, uploaded_at: ?Carbon, uploaded_by_id: ?int}  $details
     */
    private function putDocument(string $source, int|string $key, int|string $rowId, int $groupId, int $folderId, ?string $title, ?string $target, ?bool $isLink, array $details): void
    {
        $isLink ??= self::isAddress($target);
        $file = $this->file((string) $target, 'Document "'.($title ?? '').'" ('.$source.' '.$rowId.')', $isLink);

        if ($file === null) {
            return;
        }

        $this->documents->put($source, $key, [
            'group_id' => $groupId,
            'folder_id' => $folderId,
            'category_id' => null,
            'title' => $title,
            'kind' => $isLink ? DocumentKind::Link : DocumentKind::File,
            ...$file,
            ...$details,
        ]);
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
        if (isset($this->names[$place.'|'.UniqueNames::key($name)])) {
            $name = "{$name} ({$key})";
        }

        $this->names[$place.'|'.UniqueNames::key($name)] = true;

        return $name;
    }

    /** Whether a Legacy file column holds a web address, not a path. */
    private static function isAddress(?string $target): bool
    {
        return preg_match('#^\s*https?://#i', (string) $target) === 1;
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
