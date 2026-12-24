<?php

namespace App\Legacy\Maps;

use App\Enums\DocumentVisibility;
use App\Legacy\Importers\DocumentImporter;

/**
 * The Groups that kept documents in tables of their own, all copies of Docents' Data Sheets
 * (#1245, ADR-0030): a category, maybe a section, a gallery (or tour, or presentation), and its
 * sheets. {@see DocumentImporter} runs one method over this list. By committee symbol:
 *
 * - `menu`: Legacy's menu, the root Document category the library goes under. Never translated:
 *   it is the Group's own content.
 * - `visibility`: who Legacy showed the menu to. `Members` where a Member outside the Group with
 *   full access had it too, `Group` where only the Group did. Docents' stays `Group`, as #1127
 *   imported it.
 * - `category`: a top-level Folder. `active` where the table has an `Active` column.
 * - `section`: a Document category in it, which only groups. Null where Legacy has none.
 * - `gallery`: a Folder. It names its category, its section, or both (then a section of 0 is
 *   none).
 * - `sheets`: the table of a gallery's documents, and the column that names the gallery.
 * - `files`: file columns on the gallery row itself, with the title each one's Document gets.
 *
 * Sections and galleries always have an `Active` column. A category, section or gallery that is
 * off hides all that is under it.
 */
final class DataSheetMap
{
    /**
     * @var array<string, array{
     *     menu: string,
     *     visibility: DocumentVisibility,
     *     category: array{table: string, name: string, active: bool},
     *     section: array{table: string, name: string}|null,
     *     gallery: array{table: string, category: string|null, section: string|null},
     *     sheets: array{table: string, gallery: string}|null,
     *     files: array<string, string>,
     * }>
     */
    public const LIBRARIES = [
        'docent' => [
            'menu' => 'Data Sheets',
            'visibility' => DocumentVisibility::Group,
            'category' => ['table' => 'docentCategory', 'name' => 'TourCategory', 'active' => false],
            'section' => ['table' => 'docentsection', 'name' => 'SectionName'],
            'gallery' => ['table' => 'docenttour', 'category' => null, 'section' => 'SectionID'],
            'sheets' => ['table' => 'docentFactsheet', 'gallery' => 'TourID'],
            'files' => [],
        ],
        'gi' => [
            'menu' => 'Information Packages',
            'visibility' => DocumentVisibility::Members,
            'category' => ['table' => 'giCategory', 'name' => 'TourCategory', 'active' => false],
            'section' => null,
            'gallery' => ['table' => 'giGalleryTheme', 'category' => 'CategoryID', 'section' => null],
            // A row with an object is an Object too (ObjectImporter); its file is its package.
            'sheets' => ['table' => 'giArtefact', 'gallery' => 'GalleryID'],
            'files' => [],
        ],
        'gdr' => [
            'menu' => 'Données',
            'visibility' => DocumentVisibility::Members,
            'category' => ['table' => 'gdrCategory', 'name' => 'TourCategory', 'active' => false],
            'section' => null,
            'gallery' => ['table' => 'gdrGalleryTheme', 'category' => 'CategoryID', 'section' => null],
            'sheets' => ['table' => 'gdrArtefact', 'gallery' => 'GalleryID'],
            'files' => [],
        ],
        // ROMForYou's gallery is a presentation. Its PDF columns are empty, and Legacy's screen
        // for them is off.
        'outreach' => [
            'menu' => 'Education',
            'visibility' => DocumentVisibility::Group,
            'category' => ['table' => 'outreachCategory', 'name' => 'Name', 'active' => true],
            'section' => ['table' => 'outreachSubject', 'name' => 'Name'],
            'gallery' => ['table' => 'outreachGalleryTheme', 'category' => 'CategoryID', 'section' => 'SubjectID'],
            'sheets' => null,
            'files' => ['Powerpoint' => 'PowerPoint', 'Script' => 'Script'],
        ],
    ];
}
