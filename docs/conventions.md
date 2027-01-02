# Conventions

How we write code in this project. When in doubt, follow the patterns here over what you might do elsewhere.

## Naming

- **Models:** singular, PascalCase (`Member`, `Document`, `Committee`).
- **Tables:** plural, snake_case (`members`, `documents`, `committees`).
- **Pivot tables:** singular models in alphabetical order (`committee_member`, not `members_committees`).
- **Columns:** snake_case. Foreign keys are `{model}_id` (`committee_id`, `uploaded_by_id`).
- **Routes:** kebab-case (`/committees/{committee}/documents`).
- **Vue components:** PascalCase files (`MemberList.vue`, `DocumentUploader.vue`).
- **Vue pages:** PascalCase files in `Pages/`, organized by feature (`Pages/Members/Index.vue`, `Pages/Documents/Show.vue`).
- **Services:** PascalCase ending in `Service` (`DocumentService`, `SchedulingService`).
- **Form requests:** PascalCase ending in the action (`StoreMemberRequest`, `UpdateDocumentRequest`).
- **Policies:** singular model name + `Policy` (`DocumentPolicy`).
- **shadcn-vue components:** PascalCase, kept in `resources/js/Components/ui/{component}/` as the CLI generates them. Don't rename or relocate.

## Controllers

- Resource controllers when they fit (`MemberController` with `index`, `show`, `store`, `update`, `destroy`).
- Single-action invokable controllers for one-off endpoints (`DownloadDocumentController`).
- Controllers do four things: validate (via form request), authorize (via policy), call a service, return a response. That's it.

```php
public function store(StoreDocumentRequest $request, DocumentService $documents)
{
    $this->authorize('create', Document::class);
    $document = $documents->upload($request->validated(), $request->file('file'));
    return redirect()->route('documents.show', $document)
        ->with('success', __('documents.uploaded'));
}
```

## Validation

- Form requests live in `app/Http/Requests/`.
- One form request per controller action that accepts input.
- Validation rules go in the form request, not the controller.
- Custom messages come from translation files (bilingual support).

## Authorization

- Every model with access restrictions has a policy.
- Policies live in `app/Policies/`.
- Use `$this->authorize()` in controllers or `Gate::authorize()` in services.
- For Inertia responses, use `can` props to drive UI:

```php
return Inertia::render('Documents/Show', [
    'document' => $document,
    'can' => [
        'edit' => $request->user()->can('update', $document),
        'delete' => $request->user()->can('delete', $document),
    ],
]);
```

## Documents

This is the most important convention in the project — get it right. Decisions: [ADR-0003](adr/0003-document-storage-architecture.md) as amended by [ADR-0030](adr/0030-document-library.md).

**Storage:**

- Files live on the private `local` disk under `storage/app/private/documents/`, never in `public/`.
- Disk filenames are UUIDs with no extension (`7f3a9b2c-4d8e-11ee-be56-0242ac120002`).
- The MIME type and original filename are stored in the database, not the disk filename.
- `App\Support\DocumentStorage` is the one storage service: `store()` writes the file and returns the columns to keep, `delete()` removes it. Meetings and Schedules published as files reuse it.

**Database fields (`documents`):**

```
id
group_id                // FK to groups, required: every Document belongs to one Group
folder_id               // the Folder, nullable: null is the library root
category_id             // the Document category, nullable: null is Other
title                   // optional, single-column (as-authored)
description             // optional, single-column (as-authored)
kind                    // 'file' or 'link'
url                     // link Documents only
original_filename       // "March 2024 Board Minutes.pdf" (file only, safe form, max 200)
storage_path            // "documents/7f3a9b2c-..." (file only, opaque, internal)
mime_type               // "application/pdf", sniffed from the contents (file only)
size_bytes              // file only
uploaded_by_id          // FK to members
uploaded_at
created_at, updated_at
```

**Visibility** is set on top-level Folders, not on Documents: `group` (members of the owning Group) or `members` (every signed-in Member). Subfolders and Documents inherit it; the library root is `group`. `document_folders.visibility` is stored on top-level Folders only (null on subfolders); read the effective setting through `DocumentFolder::visibility()` / `Document::visibility()`, never the column. A subfolder moved to the top level keeps the setting it inherited. A Private Group's library is closed to non-members, and parentage never grants a read (ADR-0019, ADR-0030 §6).

**Document categories** (`document_categories`) are headings, not Folder levels. Each Folder, and the library root (`folder_id` null), keeps its own list, names unique within it. A Folder or Document points at one Document category of its parent Folder (or the root) through `category_id`; the Form Requests refuse another Folder's (`WritesDocumentLibrary::categoryOf()`). Create, upload, link and move take an optional `category_id` checked against the target Folder's list; a move without one clears it, since the old one belongs to the old Folder. Deleting a Document category moves its items to Other (null); deleting an empty Folder deletes its list. A Document category never changes who reads anything (ADR-0030 §4).

**Link Documents** carry a `url` and no file. The `url` is sent to every reader, so the viewer's link card can show it. Opening one passes the same policy check and access log as a file download, then redirects.

**Limits:** at most 1.5 GB per file. Allowed types: pdf, doc, docx, xls, xlsx, ppt, pptx, jpg, png, webp, gif, txt, csv, mp4, mp3, zip. The extension must be allowed and the sniffed content type must fit it (`App\Rules\DocumentFile`). One request carries one file; no chunking. The PHP and web-server limits that must allow 1.5 GB are in `docs/architecture.md` § Deployment.

**Upload flow:**

1. A Librarian picks one or more files; the client sends one request per file and shows each file's progress.
2. The Form Request authorizes through `DocumentPolicy` and validates the file.
3. The controller calls `DocumentStorage::store($file)` and creates the row with the returned columns.

**Download flow:**

1. User hits `GET /documents/{document}/download` (`/fr/documents/{document}/telecharger`). A logged-out visitor sees login, then gets the file.
2. Controller authorizes via `DocumentPolicy@download`, on every request.
3. Controller writes a `document_downloads` row (Document, Member, time). Rows are never edited.
4. Controller streams `storage_path` with `original_filename`. Laravel sets `Content-Disposition` with the friendly filename: `inline` for a PDF and for a PNG, JPEG, WebP or GIF, so it opens in the browser or the image viewer, unless the request asks for `?download=1`; `attachment` for SVG and every other type. Never serve another type inline: an HTML or SVG file could run script on this origin. Every image response sends `X-Content-Type-Options: nosniff`.

Meeting files (`meeting_files`, ADR-0044 §4) download through `DownloadMeetingFileController` after `MeetingPolicy@viewFiles`, the same way, but are not logged: `document_downloads` is the Document library's alone. A stored meeting file is deleted only once no `meeting_files` or `documents` row names its `storage_path`.

**Sanitization rules for original_filename** (`App\Support\SafeFilename`):

- Allowed: letters (including accented), numbers, spaces, hyphens, underscores, periods, parentheses, apostrophes.
- Stripped: null bytes, control characters, path traversal sequences (`..`, `/`, `\`), reserved Windows names (`CON`, `PRN`, etc.) get a suffix.
- Length capped at 200 characters.

## Internationalization

- Every user-facing string goes through `__('key')` (PHP) or the i18n helper in Vue.
- Translation keys are namespaced by feature: `members.profile.title`, `documents.upload.success`.
- Both `lang/en/*.php` and `lang/fr/*.php` are updated together. Never ship English-only.
- **Only chrome is translated.** UI labels, navigation, buttons, system emails come from the lang files. **Content** a Volunteer authors into a DB row (Group names, news, document titles, meeting notes) is **single-column and rendered as-authored** in both locales — no `_en`/`_fr` content columns. Keep DB-sourced names out of the `__()` / i18n lookup. See [ADR-0004](adr/0004-chrome-only-translation.md).
- French chrome targets **Canadian French (`fr-CA`)**, machine-translated as a baseline — except the institutional strings (land acknowledgement, inclusion statement, department name), which use ROM's official French verbatim in a hands-off `lang/{en,fr}/institutional.php` the MT step never touches (excluded by filename via `config('translation.machine_translation_excludes')`).

### URL routing

Bilingual URL strategy is fixed by [ADR-0008](adr/0008-bilingual-url-routing.md). Read it before touching routes.

- English is the default locale and lives at the root (`/volunteers/123`). French lives under `/fr/` with **translated path segments** (`/fr/benevoles/123`). Routes are added French-second as features become available.
- Route segment translations live in `lang/en/routes.php` and `lang/fr/routes.php` alongside the UI string files. Every translatable segment is keyed there.
- Declare translatable routes via `LaravelLocalization::transRoute('routes.volunteers.show')` inside the localized group in `routes/web.php` (`prefix => LaravelLocalization::setLocale()`, `middleware => ['localize']`) — the `mcamara/laravel-localization` package resolves them per-locale.
- Build language-switcher links with `LaravelLocalization::getLocalizedURL($locale)`. Hide the alternate-locale link on pages where no equivalent route is registered.
- **Route caching: use `php artisan route:trans:cache` / `route:trans:clear`, never stock `route:cache`** (which 404s localized routes). `AppServiceProvider` wires the per-locale cache via the package's `LoadsTranslatedCachedRoutes` trait.
- The active locale is shared to the frontend as an Inertia `locale` prop (from `HandleInertiaRequests`, derived from the URL). The `laravel-vue-i18n` bridge boots from it so chrome renders in the right locale on first paint. Lang files are the single source of truth for both PHP `__()` and Vue `trans()` (the Vite plugin compiles `lang/{locale}/*.php`).
- Feature tests for non-default-locale routes need the routes re-registered for that locale in-process — use the `withLocaleRoutes()` helper on `Tests\TestCase` (mcamara registers one locale per app boot).
- No per-record translated slugs in v1 — dynamic resources use IDs (`/fr/exhibits/123`, not `/fr/exhibits/vikings-au-rom`). No `slug_en`/`slug_fr` columns.
- The `Volunteer` model has a `locale` column (default `'en'`). Post-login redirects and system-generated URLs (password resets, notification emails, calendar links) read it; the toolbar selector writes it when authenticated.
- Direct visits are URL-authoritative — no auto-redirect based on saved preference. Bookmarks always render the locale in their URL.
- A `/fr/...` request for a missing page returns the branded 404, which shows English then French at every URL ([ADR-0008](adr/0008-bilingual-url-routing.md) §11, amended).
- Every translatable route should have a smoke test that hits both `/x` and `/fr/x-translated` and asserts the resolved Eloquent model is the same.

## Frontend (Vue + Inertia)

- One page component per route, in `resources/js/Pages/{Feature}/{Action}.vue`.
- Page components receive Inertia props. They don't fetch their own data.
- Reusable UI lives in `resources/js/Components/`.
- Forms use Inertia's `useForm()` helper. Don't roll your own form state.
- Composition API only. No Options API.
- `<script setup>` syntax.
- Tailwind for all styling. No scoped `<style>` blocks unless absolutely necessary.
- Use shadcn-vue components from `resources/js/components/ui/` for UI primitives (Button, Dialog, DropdownMenu, Input, Select, etc.). Add new ones with `pnpm dlx shadcn-vue@latest add <component>` (run on the host, not in Sail). The CLI reads `components.json`; its `aliases` must stay `@/`-prefixed (e.g. `@/components/ui`) so the CLI can resolve them via tsconfig `paths` — bare paths break newer CLI versions.
- Edit shadcn-vue component source freely when needed — they live in our repo and we own them. Document non-trivial customizations in a comment at the top of the file.

```vue
<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    committee: Object,
    can: Object,
});

const form = useForm({
    name: props.committee.name,
});

const submit = () => form.put(route('committees.update', props.committee.id));
</script>
```

### Styling and the design system

- **Heritage-blue accent.** The brand's single interactive hue is exposed as Tailwind utilities via `@theme inline` in `resources/css/app.css`: `rom-slate`, `rom-slate-50`, `rom-slate-300`, `rom-slate-700`. Use `text-rom-slate` / `hover:text-rom-slate-700` for links and interactive accents, `bg-rom-slate-50` for the slate-tinted wash, and `ring-rom-slate` / `border-rom-slate` for accented focus. Reference these tokens rather than arbitrary hex or neutral greys so the accent stays consistent and a future token change propagates everywhere. The `--color-info{,-bg}` tokens carry the same value but belong to the status family (badges/banners) — use the `info` utilities for status, the `rom-slate` utilities for interactive accents.
- **Icons — Phosphor.** The icon library is [`@phosphor-icons/vue`](https://github.com/phosphor-icons/vue) (Lucide is fully removed). Following the upstream shadcn-vue pattern, import the specific icon you need by name and render it directly — e.g. `import { PhMagnifyingGlass } from '@phosphor-icons/vue'` then `<PhMagnifyingGlass class="h-4 w-4" />`. Phosphor's component names are `Ph` + the PascalCase glyph name. Use the **regular** weight (the package default) — don't set `weight=` unless a specific case demands it. There is no `Icon.vue` name-string wrapper; a Phosphor-backed semantic wrapper can be reintroduced if a product screen needs to pick icons by name at runtime. The `NavItem.icon` type (`resources/js/types/index.ts`) aliases a Phosphor icon component rather than importing a library-specific type.
- **Square by default.** Components square their corners at the component level (`rounded-none` in the `cva` base, e.g. `resources/js/components/ui/button/index.ts`). The `--radius` ramp and the `rounded-*` utilities stay defined as a deliberate escape hatch for the rare element that should round — don't zero the ramp to enforce squareness. True circles (`rounded-full`, e.g. avatars) stay round.
- **Consume tokens, never hard-code.** Components reference the CSS-variable-backed utilities (`bg-primary`, `text-rom-slate`, `text-destructive`, `border-input`, …) rather than literal hex values or pixel radii, so a token change in `resources/css/app.css` propagates everywhere.
- **Badge tone taxonomy.** The `Badge` component (`resources/js/components/ui/badge/`) carries the status-chip tone system in its `badgeVariants` cva: `default` (solid `bg-primary`), `secondary` (neutral), `info` (`bg-rom-slate-50` / `text-rom-slate`), `success`/`warning`/`destructive` (the soft-tint pattern — a tinted `-bg` surface with coloured text), and `outline`. `info` references the `rom-slate` utilities, which resolve to the same value as the `info` status tokens (`--info` → `--rom-slate`), so the chip is interchangeable with `bg-info-bg` / `text-info`. For the on-tint text, `success` uses its solid token (`text-success`, ≥4.5:1), but `warning` and `destructive` solid hues are too light on their own tint to clear AA, so each uses a dedicated **dark on-tint foreground** (`text-warning-foreground` ≈ 13:1; `text-destructive-tint-foreground` ≈ 5.6:1) — solid `text-warning` / `text-destructive` would fail the small-text floor. **Deliberate divergence:** `destructive` is _soft-tinted_ (`bg-destructive-bg`), unlike upstream shadcn's solid-red fill and unlike our own destructive _Button_ (which keeps its solid `bg-destructive` fill) — status chips stay calm. The optional `dot` prop renders a leading `rounded-full` circle tone-matched via `bg-current` (the documented true-circle exception to square-by-default).
- **Table — ROM listing identity.** The `Table` component (`resources/js/components/ui/table/`) bakes the ROM listing look into the upstream parts' defaults — classes restyled **in place** (no restructuring) so registry updates stay mergeable. Every table renders it automatically: a 2px black top rule (`border-t-2 border-primary` on the `<table>`), uppercase bold black column labels at the `text-xs` size on a 1px black underline (`text-xs font-bold uppercase text-primary` on `TableHead`; `border-primary` on the `TableHeader` row — no muted-gray header band), 18px row text (`text-base` on the `<table>`, inherited by cells), generous cell padding, hairline neutral row separators, and **no zebra**. Hover tints the **whole row** a quiet neutral (`hover:bg-muted`); the selected row takes the heritage-blue wash (`data-[state=selected]:bg-rom-slate-50`). The `text-xs` uppercase heads are the sanctioned passive-label exception to the 16px floor (same category as `.eyebrow`; see [ADR-0031](adr/0031-phone-type-and-tap-sizes.md)). The above-table toolbar (filters / search / count / sort) is a **per-screen composition**, not part of the primitive.
- **Tap targets on touch screens.** On a touch screen, every button, checkbox and close × has a 44×44px tap area ([ADR-0031](adr/0031-phone-type-and-tap-sizes.md) §6). Use the `pointer-coarse:` variant, not a width breakpoint, so desktop sizes do not change. The `Button` sizes `sm`, `default` and `icon` carry `pointer-coarse:min-h-11` (and `min-w-11` for `icon`). Use `min-*`, not `h-11`: a call site that sets `size-8` or `h-auto` still reaches 44px, and a button with wrapped text can grow. A `Checkbox` keeps its 20px box and gets an invisible 44px area from `pointer-coarse:after:-inset-[13px]`. In a list of checkbox rows, give each row `pointer-coarse:min-h-11` so the areas do not overlap. Inside a scroll box, also add `pointer-coarse:pl-3` so the box does not clip the area. A hand-built button (not `Button`) adds its own `pointer-coarse:size-11` or `pointer-coarse:h-11`.
- **Tables on small screens.** Every table uses the `Table` primitive, never a raw `<table>`. The primitive puts the table in its own scroll box, so a wide table never makes the whole page scroll sideways. Then pick one of two patterns:
    - **Data grids** (a column per month, a totals column; the hours reports) keep every column and scroll inside their box. Pin the first column (the row's name) and fade the edge that has more columns: set `pin-first-column` on `Table`. Set it on a narrow grid too: French labels can push it past a phone width, and the prop does nothing while the table fits. The pinned cells paint `bg-card`, so put the grid on a card. Every row needs its own first cell; do not use `rowspan` on the name column. This is the one place where horizontal scroll is acceptable. [ADR-0013](adr/0013-app-shell-section-nav.md) rejects scroll strips for **navigation**, because a hidden link is lost. In a grid, the pinned name and the fade show that more numbers are there.
    - **Lists of people or items** (Roster, Directory, the Document library) never scroll sideways. Hide secondary columns at a breakpoint (`hidden md:table-cell`, `hidden lg:table-cell`, staged so tablets keep what fits) and show the same facts as a small line under the name below that breakpoint (`DocumentSection.vue` is the reference). Contact details stay tappable (`mailto:`, `tel:`). A row-actions button is never hidden or scrolled away, and its tap target is at least 44px.
- **Responsive type scale.** The upper type steps (`--text-2xl` … `--text-5xl` in `resources/css/app.css`) are fluid via `clamp(min, vw, max)` — they step down toward the min on small screens (≈min at ~375px) and reach the design max by ~640px, so a 42px `h1` / 54px hero don't dominate a phone viewport. This is the single source of truth: size headings with the role-named token (`text-4xl` for a page title, `text-5xl` for a hero) and let the token handle the breakpoints — don't add per-heading responsive size classes. The `xs`–`xl` steps don't scale with the viewport. The one exception is `text-base`: it is 18px from `sm` (640px) up and a clean 16px below `sm` ([ADR-0031](adr/0031-phone-type-and-tap-sizes.md)), so on a phone body text and form controls are 16px and `text-sm` and `text-base` look the same. Use weight or color, not size, for two text levels on a phone. Text a person reads or acts on is never under 16px. `text-xs` (13px) is only for passive labels: table column heads, eyebrows and timestamps. Never set a form control's text under `text-base`, or iOS Safari zooms the page when the control gets focus.
- **Form-field alignment.** Forms default to a **single column** — most readable for the audience, immune to label-wrap misalignment, and bilingual-safe (French labels run ~15–25% longer and wrap where English doesn't). For genuine field pairs (First/Last name, City/Postal), use CSS **subgrid** (`grid-rows-subgrid`) so the label/input/error row tracks stay aligned across columns regardless of wrapping, with no reserved whitespace. Avoid a naive `grid-cols-2` of independent `grid gap-2` fields (a wrapped label in one column pushes its input out of line with its neighbour's) and avoid a fixed label-height reserve (loose whitespace; overflows past two lines, worse in French). _No form primitive enforces this yet — it's the pattern to follow as product forms get built._
- **`TextLink` vs. `Button variant="link"`.** Both render heritage-blue text, but the underline distinguishes them: `TextLink` (`resources/js/components/TextLink.vue`) is underlined and is for **navigation** — it renders a real Inertia `<Link>`/anchor. `Button variant="link"` is _not_ underlined and is for an **action** styled to look link-like — it's a `<button>`. Rule of thumb: goes somewhere → `TextLink`; does something → `Button variant="link"`. (If you need link-styled navigation inside button markup, render the Button `as="a"` / via `asChild` so the element matches the behaviour.)
- **External links.** A link that leaves the app opens in a new tab and shows the `arrow-square-out` icon after its text, with hidden text for a screen reader. A link inside the app stays in the same tab, with no icon. "Leaves the app" means an `http` or `https` address on another host than the current page's (`isExternalHref()` in `resources/js/lib/externalLink.ts`). A Member who pastes a link never sets this. One exception stays: a PDF in a Group's Documents opens in a new tab, with no icon, because it does not leave the app. In code:
    - `TextLink` applies the rule from its `href`. Set its `external` prop only where an in-app address redirects out of the app, such as a link Document.
    - Show saved HTML (Posts, Flash Messages, help articles) with `SavedHtml` (`resources/js/components/SavedHtml.vue`), never with `v-html`. It applies the rule to each link when the text is shown. It does not sanitize. The server does that first: `HtmlSanitizer` for Posts and Flash Messages, the help renderer for help articles.
    - Where a link needs its own markup, such as a button, put `<ExternalLinkMark />` last inside the `<a target="_blank">`. An `aria-label` replaces the text inside a link, so add `trans('links.new_tab')` to the label.
    - Use the `arrow-square-out` icon for nothing else.

## Database migrations

- One migration per change. Don't bundle unrelated changes.
- Reversible (`down()` method) unless impossible.
- Foreign keys with explicit `cascadeOnDelete`, `nullOnDelete`, or `restrictOnDelete`.
- Indexes on every foreign key, every column used in `where`, every column used in `order by`.
- All text columns are utf8mb4. Default collation `utf8mb4_unicode_ci`.

## Legacy import

The nightly import ([ADR-0035](adr/0035-beta-and-cutover.md) §4, spec #1114) lives in `app/Legacy/`. Nothing else reads the `legacy` connection. `legacy:import` runs it; `Import::IMPORTERS` lists one importer per area, in dependency order.

- **One importer per area.** An importer implements `App\Legacy\Importer`. It reads Legacy rows with `$run->legacy->rows('Committee')`, which names a table without its `dmv_` prefix and converts every text field to UTF-8. It writes each row with `$run->sync(Model::class, $owned)->put($source, $key, $owned, $onInsert)`.
- **Keys.** `legacy_keys` maps (Legacy table, Legacy id) to the v2 row. An importer never looks a row up by a natural key such as an email. To point a row at another area's row, ask `$run->idOf(Model::class, $source, $key)`.
- **Owned columns.** `$owned` lists the columns the import owns. Only they are rewritten on an existing row. `$onInsert` gives the other columns a new row needs; they are v2's from then on.
- **Deletion.** An importer that writes through `sync()` does not delete. After the last importer, the run deletes every row of an imported table that it did not see, rows made in v2 included. Three kinds of importer delete for themselves: a pivot compared whole (`$run->syncPivot()`, below), the Sign-in log, and the Invitations and Flash Messages that end in Legacy (below). Every delete is counted in the report. Every delete but those of the ended Invitations and Flash Messages goes through the deletion brake: a run that would delete more than 5% of a table rolls back, unless it has `--allow-mass-delete`.
- **Problems.** `$run->warn()` for something the Support-operator should read on a good run: text that does not parse, an unknown code, or a row that points at something Legacy deleted (a Member, a roster row, a committee, a sub-committee, a meeting, a Tour). Legacy leaves those rows behind when it deletes, so they come back every night and must not block the gates: report them as one warning line per table, with the count and the ids. Rows that point at a Member Legacy does not have go through `$run->missingMembers()`, which sets their level in one place. `$run->error()` only where the import refuses to guess: two sign-in rows of different people that still share an email. Throw only when the run cannot go on: a throw rolls everything back. The report's warning and error text is English only, by design: it is a diagnostic for the Support-operator, not a Volunteer-facing string, so it does not go through the lang files.
- **Run statuses.** A run's `LegacyImportRun` row is `running` from the start, and a row still `running` later is a run whose process died. A run that committed ends `clean`, `warnings` (warnings only) or `errors` (at least one error); one that threw or tripped the brake ends `failed` and rolled back. `errors` and `failed` mail the Support-operators and block the Beta and Cutover gates.
- **Members.** Every Legacy Member row imports, found again by MemberID, except an exec position account (#1224): a row whose last name starts with ":" and whose Category is Admin. It is a seat, not a person. Its seats and the Invitations it hosts go to its officeholder: ask `$run->holderOf($memberId)` before `memberId()` for anything that belongs to whoever holds the seat now. Its history is left out, and `missingMembers()` does not report it. To point a row at a Member, ask `MemberImporter::memberId($run, $memberId)`: Legacy's MemberID 0 (or none) is no Member and is never looked up. A Member made in v2 is deleted like any other v2-born row, so a test that needs a Member seeds it in Legacy with `LegacyFixture::member()` and sets a v2 marker (`support_operator`) after a first run. `App\Legacy\MemberEmails` holds the email rules, for the import and for `legacy:audit-emails`.
- **Memberships.** Each committee's roster table (`dmv_docent`) and `subCommitteeMember` become `group_member` rows, one per Member and Group, keyed by (table, MemberID). A row with the Admin status (StatusID 0) gives access without membership and is skipped with its roles (#1224). The role bits on them become roles; a Resigned or Deceased membership gets none, and a role whose Group lacks the capability is left out with a warning. `App\Legacy\Maps\MembershipMap` holds the status and role-bit maps. The `<symbol>Exec` positions become the Position, joined with "; ", and `position_orders` keeps each one's place in Legacy's Executive list for the Leadership card (#1238). A sub-committee's `subCommitteeMember` Position has no place, so its Leadership card lists its Chairs instead, and a Position part that only says "Member" is dropped (#1253). The import reads `<symbol>Exec` by DisplayOrder alone, with no tie-break, as Legacy does: most rows tie at 20, so the table's own row order decides. Les Amis Francophiles follows Guides du ROM, as Legacy writes it.
- **Scheduling.** `SchedulingImporter` writes Schedules, Shifts, Sign-ups and shift kinds, all of history. Each Group keeps its schedule in its own Legacy tables, so each has one class in `app/Legacy/Scheduling/` (`VisitorGuidesScheduling` is the first), listed in `SchedulingImporter::groups()`. The class reads its tables and gives a `ScheduleWriter` the Group's kinds, its Schedules and one `Seat` per Legacy seat row. The writer does the rest for every Group, and `ScheduleWriter::months()` reads a Group's monthly Schedules from its month table. It folds the seat rows that agree on Schedule, day, start, end and kind into one Shift, whose capacity is the number of rows. It makes one Sign-up per Member who holds a seat. A Shift has no Legacy row of its own, so its key is those columns; a Sign-up's key is its Shift's key and the MemberID. The class docblock holds the Group's field map. Never copy Legacy's `Count`: it means hours in one Group and tours in another. Work the Shift's length out from what the Group's own screens show. A `Seat` can carry `apart` (Wayfinders' role) for Shifts that agree on all of those and are still two, and `audienceGroups` for a `chosen` audience: the writer fills `group_shift` and turns on the Group's `chosen_audiences`. Legacy's events (`specialEvents`) belong to the committee they name, so there is one `EventScheduling` per committee: `WayfindersScheduling`, and one for each Friends committee in `EventScheduling::FRIENDS`. A Wayfinders seat stapled to a Visitor Guides seat (`VGScheduleID`) is imported once, as the Visitor Guides Shift (`EventScheduling::LINKED_SEATS_GO_TO_VISITOR_GUIDES`), offered as the Wayfinders role offers it and to Visitor Guides (`EventScheduling::linkedSeats()`), so Wayfinders can still take it. Where a Legacy row is a Shift and a Sign-up in one (Gallery Interpreters, ADR-0026), its `Seat` is `apart` by the row's id: a Shift of its own, capacity 1. What hangs off a Sign-up (GI's Objects) goes in `ScheduleWriter::afterWrite()`, which can ask `signUpOf()` a seat row.
- **Tours and Bookings.** `TourImporter` (Docents' and GDR's Tours, booking types, tour qualifications) runs before `SchedulingImporter`, because a Sign-up names its Tour and `sign_ups.tour_id` restricts deletes. Point at a Tour with `TourImporter::tourId($run, $symbol, $legacyTourId)`. `BookingImporter` runs after it: each group tour (`docentgroupTours`, `gdrgroupTours`) is a Booking with one Shift of its own, keyed by the group tour's id (not folded by the `ScheduleWriter`), on the month's group-tour Schedule (the `group` row of `docentSchedules`/`gdrSchedules`). It also fills `shift_kind_tour` from the slot-to-Tour tables, compared whole.
- **Hours and meetings.** `MemberActivity` becomes `hours_records`, one per Member, Group, month and meeting, keyed by that grain; Legacy's duplicate rows of one grain fold by their largest value. `subCommitteeID` above 0 is the sub-group; 0 and the negative section ids are the committee. GI's and Outreach's sections 1 and 2 (Training Sessions, Trainer Meetings, Tours) are the committee too, not the sub-group with that id (`HoursImporter::COMMITTEE_SECTIONS`). A row that names a meeting lands on the meeting's Group. Hours on a meeting Legacy hard-deleted import on their Group with no meeting, with a warning. `Meeting` becomes `meetings` (Legacy's hidden ones unpublished), placed by the same rule. Each meeting gets one Participant entry keyed by its Legacy ID, rewritten every run (ADR-0044 §7): the Group's Executive for section -2, the whole Group for every other. Its agenda, minutes and up to six named reports, executive and hidden meetings' included, attach to the meeting as `meeting_files` (`DocumentImporter`, which runs after `HoursImporter`), never to the Group's library. A report Legacy stored as a web address is a link file. Disk names are UUIDs made from the Legacy path, as for Documents, and `DocumentFiles` copies them and fills their type and size.
- **Rows that end in Legacy.** Some Legacy rows stop being imported while they are still in Legacy: an Invitation whose date has passed, or one Legacy switched off. The importer deletes those itself before it calls `sync()`, and counts them. That is not a broken read, so it does not go through the deletion brake. Invitations sync after Members, so they are deleted before the Members they point at (`invitations.host_id` restricts the delete). Flash Messages (#1136) work the same way. Only a few are live at a time, so `FlashMessageImporter` also deletes the ones written in v2 itself, and it compares `flash_message_hidden` without the brake. A message whose Legacy row is gone still goes through the brake.
- **Objects and Favourites.** `giArtefact` rows with an object become Available Objects of Gallery Interpreters. A retired row (`hasObject` 0) that a Favourite or a GI Sign-up names becomes an Archived Object, and so does a row Legacy deleted while a GI row that chose it alone still holds its name (`ObjectText`), so those links stay. Live rows take their names first, the rest in ID order; a taken name gets ` (<ID>)`. The import owns name, status and comment, and the Folder link stays v2's. A Legacy table that names a `gi` roster row (`GIID`) is read through the roster to its MemberID. A Favourite is keyed by (MemberID, `giArtefact` ID), so a Member's Favourites on one Object fold into one, and every Favourite gets its poster's like, as v2 adds it on post.
- **Document libraries.** `DocumentImporter` writes the general library, the Groups' own document tables and the meeting files. Docents, Gallery Interpreters, Guides du ROM and ROMForYou each kept a copy of the Data Sheets pattern (category, section, gallery, sheet) in their own tables. `App\Legacy\Maps\DataSheetMap` describes each one by its tables, columns, menu name and visibility, and one method runs over that list: add a Group there, not a method. A `giArtefact` row can be an Object and a Document, under one Legacy key per model. ROMWalks' walks and Les Amis Francophiles' presentations have another shape, so each has a short method. Where one Legacy row holds several files, a Document's key is the row's ID and the file's part (`12:Script`).
- **Free text.** Legacy keeps dates, years, languages and skill codes as text. `DateText` and `LanguageText` parse the known shapes. Anything else is left empty and listed as a warning; the import does not guess. For a row's date or year field, `DateText::dateField()` and `yearField()` do both and take the importer's warn callback.
- **Names unique in a Group.** Objects, Tours and booking types have a name v2 holds unique in their Group, and Legacy does not. `UniqueNames::release()` parks a name the run moves to another row (`legacy-import-parked-<id>`) and finds the v2-born row that already has it, for the importer to take over.
- **Reference lists.** Fee categories, Service awards, skills and skill categories are v2's own lists, loaded with Legacy's rows by migrations. The import compares them with Legacy's and warns once per list that differs. It never writes them.
- **A table with no id.** A pivot such as `member_skill` has no Legacy key. Its importer gives `$run->syncPivot()` the pairs Legacy has: the table is compared whole (or, with `within`, the rows of some parent ids, as `group_shift` is per Group), under the deletion brake, and counted in the report.
- **The one table that keeps v2's rows.** The Sign-in log is append-only, so the rows v2 wrote survive every run (ADR-0038 §13). `SignInImporter` does not use `TableSync`: it reads Legacy's `log` in chunks, keys each imported row in `legacy_keys`, and deletes only keyed rows Legacy no longer has, under the same brake. It then moves each Member's `last_sign_in_at` up to their latest sign-in in the log, and never back, so a v2 sign-in survives the next run.
- **A single settings row.** The applicant code and the renewal settings are one row each in v2. The first run takes over the row v2 already has, instead of deleting it.
- **After the commit.** Work that cannot roll back, such as copying a file to disk, goes in `$run->afterCommit()`. It runs only when the run's transaction committed, and it may still warn. The document importer uses it to copy each file a Legacy document row names from `LEGACY_FILES_PATH` (Legacy's web root) to the private disk, under a UUID made from the Legacy path. A file v2 already holds at the same size is not copied again; a missing one is a warning. The Member photos copy there too (`MemberPhotos`), to the public profile photo lane ([ADR-0003](adr/0003-document-storage-architecture.md), amendment 2026-07-02). An uploaded photo always wins. An imported photo has a version 5 UUID name, so the import replaces and deletes only its own.
- **By hand.** Fill in `LEGACY_DB_*` in `.env` for the local Legacy Docker database and run `pnpm sail artisan legacy:import`, on a v2 database without demo data (`migrate:fresh`, no `--seed`). The run deletes every row the import did not bring, so over demo data it trips the deletion brake.
- **Tests.** Test through the command, never an importer class. Build the Legacy tables and rows with `Tests\Fixtures\LegacyFixture` (in-memory SQLite), run `legacy:import`, and assert on v2 models and on the `LegacyImportRun` row. `tests/Feature/LegacyImportTest.php` is the reference.

## Dates and times

The org runs on one wall clock — the museum's. A meeting "at 11am" is 11am at the ROM for every reader, wherever their device is.

- **Store UTC, display org-local.** `config('app.timezone')` stays `UTC` (storage); `config('app.org_timezone')` (`America/Toronto`) is the zone every user-facing datetime is entered and read in. Never format a datetime in the browser's zone — the offset is 4–5 hours depending on the season, and a hardcoded offset is wrong for half the year.
- **On the way in.** A `DateTimeField` sends a bare `Y-m-d\TH:i` with **no offset**. Pin it to the org zone in the Form Request's `prepareForValidation()` via `App\Support\OrgTime::toUtc()` before it reaches the validator — anything else silently reads the wall clock as UTC.
- **On the way out.** Serialize the UTC instant (`toIso8601String()`) and format it client-side with `timeZone: page.props.timezone` (the shared Inertia prop). The same zone drives the value put back into a `DateTimeField` for editing, so opening and re-saving an unedited record is a no-op.
- **Derived times count too.** The rule is not only about a stored column. Anywhere a wall-clock time is _stamped onto_ a date (a bulk fan-out generating Shifts) or _compared against_ one (a filter matching Shifts by weekday and time), build the date in the org zone and convert at the end — and read a stored instant back with `setTimezone()` before comparing its weekday, hour or week. Doing the arithmetic in UTC pushes an evening onto the following day, which changes its weekday and its week. It hides well: a run and its undo share the same wrong zone, so the round-trip agrees with itself and the numbers only look wrong to a human reading the calendar.
- **Times step in 5 minutes ([ADR-0028](adr/0028-five-minute-time-grid.md)).** Nobody schedules to the minute. Enter a time with `TimeField` (`HH:mm`) or a date and time with `DateTimeField` (`Y-m-d\TH:i`); both offer only the grid steps. Never use `<input type="time">` or `<input type="datetime-local">`: ESLint rejects them. On the server, give every time field `new OnMinuteGrid` (or `new OnMinuteGrid(15)` for self-serve starts); `tests/Feature/MinuteGridTest.php` fails if a Form Request takes a time without it.
- **Test both sides of DST.** A summer date and a winter date, asserting the stored UTC — that pair is what catches a fixed-offset shortcut. See `tests/Feature/Authorization/MeetingTest.php` § Wall clock.

## Testing

- Feature tests for controller actions. Hit the route, check the response, check the DB.
- Unit tests for service classes with non-trivial logic.
- Don't test framework code. Don't test getters and setters.
- Tests use `RefreshDatabase` and SQLite for speed when possible (or MariaDB for tests that depend on DB-specific behavior).
- **Canonical spine fixture.** When a feature test needs a realistic org to hang off — members, Groups, the tree, memberships, roles, stewardship — seed `Database\Seeders\OrgTreeSeeder` (`$this->seed(OrgTreeSeeder::class)`) rather than rebuilding the world with factories. It's a miniature DMV: a root Group with a standing committee, the Records Group stewarding `member_admin`, a scheduling program, a time-boxed cohort, a working group, an archived project, members (including a super-tier holder), and memberships with varied statuses, an LOA window, and core + capability-backed roles. Reach the rows by the seeder's public slug / email constants. It's idempotent and composes the per-slice factories; it is deliberately _not_ wired into `DatabaseSeeder` (its factories need faker, absent from `--no-dev` deploys).

    **The spine fixture is test-only — do not conscript it for demo data on staging.** It's coverage-shaped (one of every Group Kind, ~6 members), the opposite of what a demo needs, and it depends on faker, which isn't installed on `--no-dev` deploys. Demo data for a staging pitch is a _separate, manual_ concern: a curated, faker-free `DemoSeeder` (plain `::create` with real DMV names, idempotent) run by hand over SSH right before a presentation — never wired into the deploy pipeline (every staging push runs `migrate:fresh --seed` and wipes the DB, so seed _last_). Realistic-volume (~500 members) and scrubbed-production data are deferred: real needs, but post-cutover, not built speculatively. Don't wire `OrgTreeSeeder` into staging seeding to populate a demo — that pulls faker into the deploy build, exactly what `DatabaseSeeder` avoids.

    **Demo profile photos.** `DemoSeeder` fetches per-persona avatars from the DiceBear HTTP API and stores them through the ordinary photo pipeline (public disk, UUID name — no remote URLs persisted). Every fetch is best-effort: an unreachable, slow, or rate-limited endpoint falls back to initials, never a failed seed, so `migrate:fresh --seed` always completes. Attribution: avatars by [DiceBear](https://www.dicebear.com), "Lorelei" style by Lisa Wischofsky, licensed [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) — used for internal demo seed data only.

## Code style and tooling

PHP, JavaScript, TypeScript, Vue, and CSS are auto-formatted on commit. The toolchain:

- **Pint** (PHP) — Laravel's default rules. Run via `vendor/bin/sail pint` (lint and fix) or `vendor/bin/sail pint --test` (check only, no writes). Sail must be running because there's no host-level PHP.
- **Prettier** (JS/TS/Vue/CSS/JSON/YAML) — config in `.prettierrc`, ignores in `.prettierignore`. Run via `pnpm format` (writes) or `pnpm format:check` (check only).
- **ESLint** (JS/TS/Vue) — flat config in `eslint.config.js`. Run via `pnpm lint`.
- **Typecheck** (TS/Vue): `pnpm typecheck`. It also reports unused imports, variables and parameters. Start a parameter's name with `_` to keep one that nothing reads.

Three unit tests hold repo rules that no linter covers. Each one lists the file and the problem when it fails:

- `tests/Unit/TranslationKeysTest.php`: `lang/en` and `lang/fr` have the same keys, and every key written out in the code exists.
- `tests/Unit/DatabaseAccessTest.php`: no raw SQL and no `legacy` connection outside migrations and `app/Legacy/`.
- `tests/Unit/NoticeDeliveryGateTest.php`: only `App\Support\Notices\NoticeDelivery` writes a Notice Delivery, so the Beta mail switch holds every Notice (#1281).

A Husky pre-commit hook runs `lint-staged` against staged files only:

- `*.php` → `scripts/pint.sh`: Pint on the host's PHP, or in a container from the Sail image when the host has none
- `*.{js,ts,vue}` → `prettier --write` then `eslint --fix`
- `*.css` → `prettier --write`

Auto-fixed files are restaged before the commit completes. If a fix can't be applied automatically (e.g., a real lint error or a syntax error Pint can't normalize), the commit is rejected and you fix it by hand.

The hook is installed automatically by the `prepare` script the first time someone runs `pnpm install`. With no PHP on the host, Docker must be running for PHP commits. Sail itself can be stopped.

**Bypassing the hook** (`git commit --no-verify`) is discouraged and should not be used to ship style violations or lint errors. Reach for it only when the hook itself is broken (e.g., Sail isn't reachable and you need to land an emergency non-PHP fix). Land the fix, then run `pnpm format && pnpm lint` and commit normally on the next change.

## Git

- One trunk: `main` ([ADR-0042](adr/0042-releases-versions-and-feature-flags.md)). Branch off `main`. Open every pull request into `main`.
- Branches: `feature/short-description`, `fix/short-description`, `chore/short-description`.
- One logical change per PR. Don't mix refactoring with new features.
- Self-review your diff before requesting review.

### Commit messages

Not Conventional Commits. The style is sentence-led and descriptive, optimized for humans reading `git log` over machine parsing.

**Subject line:**

- Imperative present tense: "Add document upload validation", not "Added" or "Adds".
- Start with a capital letter. No trailing period.
- Aim for ≤ 72 characters.

**Body** (optional, when the subject can't carry the why):

- Blank line after the subject.
- Wrap at ~72 characters.
- Explain _why_ the change was made or what tradeoff it resolves, not _what_ the diff shows.

**Trailers:**

- Do not append a `Co-Authored-By: Claude` trailer. AI-authored commits are not marked.

Example:

```
Remove redundant sections from CLAUDE.md

Drop the duplicate document-downloads warning (already covered by the
Hard rules) and the standalone Issue tracker section (already listed
under Agent skills).
```
