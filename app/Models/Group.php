<?php

namespace App\Models;

use App\Enums\GroupBanner;
use App\Enums\GroupLogo;
use App\Enums\Kind;
use App\Enums\LifecycleState;
use App\Enums\ListingVisibility;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Support\Audiences\AudienceResolver;
use Carbon\CarbonInterface;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Collection;

/**
 * The spine's organizing entity (ADR-0010): every committee, program, working
 * group, project, and cohort is a Group. Kind / Lifecycle are stored
 * explicitly; the six capability flags switch features on per Group.
 */
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    /**
     * The slug of the org root — the single parentless "DMV" Group at the top of the
     * tree (ADR-0010, ADR-0020 §B). Named so the My Groups builder can resolve the org
     * node without hard-coding the string, and single-sourced with {@see OrgTreeSeeder}.
     */
    public const ROOT_SLUG = 'dmv';

    /**
     * The slug of the DMV Executive Group — the top governance body, a single
     * standing committee under the root (GLOSSARY.md: "DMV Executive"; not the root
     * itself, and not the super-tier grant). Named so the Board-of-Directors Audience
     * ({@see AudienceResolver}) can resolve the Executive's
     * roster without hard-coding the string, and single-sourced across both seeders,
     * exactly as {@see ROOT_SLUG} single-sources the root.
     */
    public const EXECUTIVE_SLUG = 'executive';

    /**
     * The slug of Visitor Wayfinders, whose Schedules are its events (Legacy `special`). Named so
     * the Wayfinders activity org report (#1152) resolves the Group without hard-coding the
     * string, exactly as {@see ROOT_SLUG} single-sources the root.
     */
    public const WAYFINDERS_SLUG = 'visitor-wayfinders';

    /** The six capability flags: each switches a feature on for the Group (ADR-0010; announcements retired by ADR-0040; Objects added by ADR-0039 §1). */
    public const CAPABILITY_FLAGS = [
        'has_meetings', 'has_documents', 'has_scheduling', 'has_vetting', 'has_bookings', 'has_objects',
    ];

    /** The visitor-figure collection flags (ADR-0036 §5). */
    public const COLLECTION_FLAGS = [
        'collects_visitor_count', 'collects_extra_interactions', 'collects_visitor_provenance', 'visitor_figures_await_booking',
    ];

    /**
     * The relation holding the records behind each capability (#844): turning the capability
     * off hides them; nothing is deleted. The DMV Settings form counts them, and labels each
     * count by its relation name (`dmv_settings.count.<relation>`).
     */
    public const CAPABILITY_RECORDS = [
        'has_meetings' => 'meetings',
        'has_documents' => 'documents',
        'has_scheduling' => 'shifts',
        'has_vetting' => 'tours',
        'has_bookings' => 'bookings',
        'has_objects' => 'objects',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'parent_id',
        'slug',
        'name',
        'description',
        'how_to_join',
        'banner_key',
        'logo_key',
        'kind',
        'listing_visibility',
        'lifecycle_state',
        'time_boxed',
        'start_date',
        'end_date',
        'display_order',
        'has_meetings',
        'has_documents',
        'has_scheduling',
        'has_vetting',
        'has_bookings',
        'has_objects',
        'takes_donors',
        'collects_visitor_count',
        'collects_extra_interactions',
        'collects_visitor_provenance',
        'visitor_figures_await_booking',
        'hours_multiplier',
        'reminders_enabled',
        'reminder_lead_days',
        'empty_desk_alert_enabled',
        'empty_desk_days_ahead',
        'self_serve_shifts',
        'self_serve_unit_minutes',
        'chosen_audiences',
        'trainee_tour_id',
        'loa_removes_qualifications',
        'group_tour_shift_kind_id',
        'group_tour_label',
        'booking_copy_email',
        'created_by',
        'updated_by',
        'settings_updated_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'banner_key' => GroupBanner::class,
            'logo_key' => GroupLogo::class,
            'kind' => Kind::class,
            'listing_visibility' => ListingVisibility::class,
            'lifecycle_state' => LifecycleState::class,
            'time_boxed' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
            'has_meetings' => 'boolean',
            'has_documents' => 'boolean',
            'has_scheduling' => 'boolean',
            'has_vetting' => 'boolean',
            'has_bookings' => 'boolean',
            'has_objects' => 'boolean',
            'takes_donors' => 'boolean',
            'collects_visitor_count' => 'boolean',
            'collects_extra_interactions' => 'boolean',
            'collects_visitor_provenance' => 'boolean',
            'visitor_figures_await_booking' => 'boolean',
            'hours_multiplier' => 'decimal:3',
            'reminders_enabled' => 'boolean',
            'reminder_lead_days' => 'integer',
            'empty_desk_alert_enabled' => 'boolean',
            'empty_desk_days_ahead' => 'integer',
            'self_serve_shifts' => 'boolean',
            'self_serve_unit_minutes' => 'integer',
            'chosen_audiences' => 'boolean',
            'loa_removes_qualifications' => 'boolean',
            'settings_updated_at' => 'datetime',
        ];
    }

    /**
     * Route-model bind a Group by its slug, not its id — the slug is the Group's
     * URL identity (ADR-0008): `/groups/{slug}` resolves here and `route('groups.show',
     * $group)` generates the slug URL. An unknown slug 404s automatically.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The Group directly above this one in the tree (null for the root).
     *
     * @return BelongsTo<Group, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'parent_id');
    }

    /**
     * The Member who created this Group in DMV Settings (ADR-0036 §8); null for seeded Groups.
     *
     * @return BelongsTo<Member, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'created_by');
    }

    /**
     * The Member who last saved this Group's settings: DMV Settings (ADR-0036 §8) or the Group
     * Settings tab (spec #1071).
     *
     * @return BelongsTo<Member, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'updated_by');
    }

    /**
     * The columns that record a settings write by $actor (DMV Settings structure, archive, the
     * Group Settings save): who, and when. `updated_at` is no use for the "when", since About
     * text and banner edits move it too.
     *
     * @return array{updated_by: int, settings_updated_at: CarbonInterface}
     */
    public static function settingsStamp(Member $actor): array
    {
        return ['updated_by' => $actor->id, 'settings_updated_at' => now()];
    }

    /**
     * The last-changed line under a settings form: who last stamped the Group, and on what day.
     * Null for seeded Groups, which carry no author.
     *
     * @return array{name: string, date: string}|null
     */
    public function lastSettingsChange(): ?array
    {
        $editor = $this->updatedBy;

        return $editor === null || $this->settings_updated_at === null ? null : [
            'name' => $editor->fullName(),
            'date' => $this->settings_updated_at->toDateString(),
        ];
    }

    /**
     * The Groups directly below this one in the tree.
     *
     * @return HasMany<Group, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Group::class, 'parent_id');
    }

    /**
     * Every Group below this one in the tree, to any depth — the subtree rollup for hours
     * reporting (ADR-0022 §5). Not a relation: the fiscal-year matrix crosses the parentage
     * boundary that ADR-0019 draws for content precisely because hours are a statistic, not
     * content, so a parent's total matches the sum of its children.
     *
     * A recursive load, one query per node, deliberately: the tree is tens of Groups (§ model
     * layer), so a materialized path is not warranted. Queries rather than walking the
     * `children` relation so strict mode's lazy-load guard never bites.
     *
     * @return Collection<int, Group>
     */
    public function descendants(): Collection
    {
        return static::query()
            ->where('parent_id', $this->getKey())
            ->get()
            ->flatMap(fn (Group $child): Collection => $child->descendants()->prepend($child));
    }

    /**
     * Every Group above this one, nearest first, up to the root (ADR-0036 §11): the climb a
     * parent officer's authority takes. One query: the tree is tens of Groups, so it loads
     * whole and walks the chain in memory, rather than a query per level.
     *
     * @return Collection<int, Group>
     */
    public function ancestors(): Collection
    {
        if ($this->parent_id === null) {
            return new Collection;
        }

        $groups = static::query()->get()->keyBy('id');

        $chain = new Collection;
        $parent = $groups->get($this->parent_id);
        while ($parent !== null && ! $chain->contains('id', $parent->id)) {
            $chain->push($parent);
            $parent = $parent->parent_id === null ? null : $groups->get($parent->parent_id);
        }

        return $chain;
    }

    /**
     * Every membership in this Group — the roster source.
     *
     * @return HasMany<GroupMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMember::class);
    }

    /**
     * The meetings this Group runs — present only when its `has_meetings`
     * capability is on (#190).
     *
     * @return HasMany<Meeting, $this>
     */
    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class);
    }

    /**
     * The Documents in this Group's Document library (#712, ADR-0030) — read and managed
     * only while its `has_documents` capability is on.
     *
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * The Folders of this Group's Document library (#714, ADR-0030 §3), at every depth.
     *
     * @return HasMany<DocumentFolder, $this>
     */
    public function documentFolders(): HasMany
    {
        return $this->hasMany(DocumentFolder::class);
    }

    /**
     * The Document categories of this Group's library (#724, ADR-0030 §4): the root's list and
     * every Folder's.
     *
     * @return HasMany<DocumentCategory, $this>
     */
    public function documentCategories(): HasMany
    {
        return $this->hasMany(DocumentCategory::class);
    }

    /**
     * The Schedules this Group runs — present only when its `has_scheduling`
     * capability is on (#353, ADR-0021 §1).
     *
     * @return HasMany<Schedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /**
     * The Shifts on this Group's Schedules — the records its `has_scheduling` capability keeps
     * reachable (counted on the DMV Settings structure form, #844).
     *
     * @return HasManyThrough<Shift, Schedule, $this>
     */
    public function shifts(): HasManyThrough
    {
        return $this->hasManyThrough(Shift::class, Schedule::class);
    }

    /**
     * The News Posts to this Group's Whole Group (ADR-0040).
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * The ShiftKinds this Group uses to label its Shifts — its small, seeded, per-Group
     * vocabulary (#355, ADR-0021 §3). Present only when the Group runs scheduling.
     *
     * @return HasMany<ShiftKind, $this>
     */
    public function shiftKinds(): HasMany
    {
        return $this->hasMany(ShiftKind::class);
    }

    /**
     * The Objects this Group hands out — its handling collection, the artefacts a Gallery
     * Interpreter takes onto the floor (#584, ADR-0026 §3). Group-scoped, the same maintenance
     * shape as {@see shiftKinds}. Present only when the Group runs scheduling.
     *
     * @return HasMany<HandlingObject, $this>
     */
    public function objects(): HasMany
    {
        return $this->hasMany(HandlingObject::class);
    }

    /**
     * The Group's Tour list (#788, ADR-0033 §1) — the concrete tours its Members give, mapped
     * onto its shift kinds. Kept only while the Group runs vetting.
     *
     * @return HasMany<Tour, $this>
     */
    public function tours(): HasMany
    {
        return $this->hasMany(Tour::class);
    }

    /**
     * The Group's booking types (#794, ADR-0032 §6) — the billing classes of its Bookings, each
     * with a rate per visitor and a rate per docent-hour. Kept only while the Group runs bookings.
     *
     * @return HasMany<BookingType, $this>
     */
    public function bookingTypes(): HasMany
    {
        return $this->hasMany(BookingType::class);
    }

    /**
     * The Group's Bookings (#795, ADR-0032 §1) — its group tours, each with one Shift on its month's
     * group-tour Schedule.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * The Members who run this Group's Bookings (ADR-0032 §3) — the `Booker`-role holders, with
     * Chair-implication folded in. Recipients of the substitution Notice (#798, §9).
     *
     * @return Collection<int, Member>
     */
    public function bookers(): Collection
    {
        return $this->memberships()
            ->with(['member', 'roles'])
            ->get()
            ->filter(fn (GroupMember $membership) => $membership->roles->contains('role', Role::Booker)
                || $membership->roles->contains('role', Role::Chair))
            ->map(fn (GroupMember $membership) => $membership->member)
            ->values();
    }

    /**
     * The Members who run this Group's scheduling — the recipients of the Sign-up
     * cancellation email (#358, ADR-0021 §Sign-up "Notification"). These are the Group's
     * `Scheduler`-role holders, with Chair-implication folded in (a Chair acts as Scheduler
     * within its own Group — ADR-0011), matching the schedule-admin gate the SchedulePolicy
     * enforces everywhere else. Resolved via eager-loaded memberships (three queries: roster,
     * members, roles); empty on a Group that has no Scheduler (and, by construction, on one
     * that runs no scheduling).
     *
     * @return Collection<int, Member>
     */
    public function schedulers(): Collection
    {
        return $this->memberships()
            ->with(['member', 'roles'])
            ->get()
            ->filter(fn (GroupMember $membership) => $membership->roles->contains('role', Role::Scheduler)
                || $membership->roles->contains('role', Role::Chair))
            ->map(fn (GroupMember $membership) => $membership->member)
            ->values();
    }

    /**
     * The empty-desk alert runs recorded for this Group (#487, ADR-0024 §7) — one per cadence
     * day the alert fired. Read by the daily pass as the "already ran today" idempotency key.
     *
     * @return HasMany<EmptyDeskRun, $this>
     */
    public function emptyDeskRuns(): HasMany
    {
        return $this->hasMany(EmptyDeskRun::class);
    }

    /**
     * The org-wide system functions this Group stewards — a Group may steward
     * several (e.g. the Records Group stewarding `member_admin`).
     *
     * @return HasMany<GroupStewardship, $this>
     */
    public function stewardships(): HasMany
    {
        return $this->hasMany(GroupStewardship::class);
    }

    /**
     * Limit the query to Groups that steward the given org-wide function — the
     * input the authorization layer reads to resolve "who runs this system function".
     *
     * @param  Builder<Group>  $query
     */
    public function scopeStewarding(Builder $query, StewardshipFunction $function): void
    {
        $query->whereHas('stewardships', function (Builder $query) use ($function) {
            $query->where('function', $function);
        });
    }

    /**
     * The Group that stewards the given org-wide function, or null if none does.
     * `Group::stewardOf(StewardshipFunction::MemberAdmin)` resolves the Records
     * Group; member-administration authority is membership in it (ADR-0011).
     */
    public static function stewardOf(StewardshipFunction $function): ?self
    {
        return static::stewarding($function)->first();
    }

    /**
     * The DMV Executive Group, or null if none is seeded — the roster the
     * Board-of-Directors Audience resolves to (ADR-0024 §5). Resolved by the
     * well-known {@see EXECUTIVE_SLUG}, the same way {@see stewardOf()} resolves the
     * Records Group; the Executive is a specific Group, not an org-wide function, so
     * it is keyed on its slug rather than a stewardship row.
     */
    public static function executive(): ?self
    {
        return static::where('slug', self::EXECUTIVE_SLUG)->first();
    }

    /**
     * Whether this Group is still alive — the instance twin of {@see scopeActive()},
     * for a Group already in memory (e.g. walking a Member's loaded memberships).
     * Lifecycle Active, and not an expired time-boxed Group; a time-boxed Group with
     * no end_date is treated as still open. Mirrors the scope's predicate exactly so
     * the two never drift.
     */
    public function isActive(): bool
    {
        if ($this->lifecycle_state !== LifecycleState::Active) {
            return false;
        }

        if (! $this->time_boxed || $this->end_date === null) {
            return true;
        }

        return $this->end_date->startOfDay()->gte(now()->startOfDay());
    }

    /**
     * Whether the Group runs bookings (ADR-0032 §3): its Bookings and Scheduling switches are both
     * on. Adding, changing, deleting, placing on and mailing a Booking need it, for every actor,
     * super-tier included (#1261).
     */
    public function runsBookings(): bool
    {
        return $this->has_bookings && $this->has_scheduling;
    }

    /** Whether the Group has been archived (ADR-0036 §2). An expired Group is inactive, not archived. */
    public function isArchived(): bool
    {
        return $this->lifecycle_state === LifecycleState::Archived;
    }

    /**
     * A lapsed time-boxed Group's end date (the Ended badge): null while it runs, when it has
     * no end date, or when it is not time-boxed.
     */
    public function endedOn(): ?CarbonInterface
    {
        $expired = $this->time_boxed && $this->end_date !== null
            && $this->end_date->startOfDay()->lt(now()->startOfDay());

        return $expired ? $this->end_date : null;
    }

    /**
     * Whether DMV Settings gives the Group a structure form (ADR-0036 §3): every Group but the
     * root and Containers.
     */
    public function isStructurallyEditable(): bool
    {
        return ! $this->isRoot() && $this->kind !== Kind::Container;
    }

    /**
     * How many records sit behind each capability that is on, keyed by flag (#844). One query:
     * a count subselect per relation.
     *
     * @return array<string, int>
     */
    public function capabilityRecordCounts(): array
    {
        $on = array_filter(self::CAPABILITY_RECORDS, fn (string $relation, string $flag) => (bool) $this->{$flag}, ARRAY_FILTER_USE_BOTH);
        if ($on === []) {
            return [];
        }

        $this->loadCount(array_values($on));

        return array_map(fn (string $relation) => (int) $this->{"{$relation}_count"}, $on);
    }

    /**
     * Whether this is the org root — the single parentless "DMV" Group at the top of
     * the tree (ADR-0010). Single-sourced on {@see ROOT_SLUG}, the same key the
     * seeders and top-level ancestor climb use to resolve the root.
     */
    public function isRoot(): bool
    {
        return $this->slug === self::ROOT_SLUG;
    }

    /**
     * Limit the query to Groups that are still alive: lifecycle Active, and not
     * an expired time-boxed Group (one whose end_date has passed). A time-boxed
     * Group with no end_date is treated as still open.
     *
     * @param  Builder<Group>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('lifecycle_state', LifecycleState::Active)
            ->where(function (Builder $query) {
                $query->where('time_boxed', false)
                    ->orWhereNull('end_date')
                    ->orWhereDate('end_date', '>=', now());
            });
    }

    /**
     * Limit the query to active Groups that run scheduling: the Groups whose Schedule pages
     * open, so a Member's Shift there can link to them (My next Shifts, My Calendar).
     *
     * @param  Builder<Group>  $query
     */
    public function scopeRunsScheduling(Builder $query): void
    {
        $query->where('has_scheduling', true)->active();
    }

    /**
     * The Groups a `chosen` Shift or a saved group list may name (#1012, ADR-0021 §4): every
     * active Group with scheduling on that is a Program, a Cohort, or a Standing committee placed
     * directly under a Container (the Friends groups, #1054). Committees inside a Program,
     * working groups and projects are left out: v1 never offered Shifts to them. By name.
     *
     * @param  Builder<Group>  $query
     */
    public function scopeAudienceChoices(Builder $query): void
    {
        $query->runsScheduling()
            ->where('slug', '!=', self::ROOT_SLUG)
            ->where(function (Builder $query) {
                $query->whereIn('kind', [Kind::Program, Kind::Cohort])
                    ->orWhere(function (Builder $query) {
                        $query->where('kind', Kind::StandingCommittee)
                            ->whereHas('parent', fn (Builder $parent) => $parent->where('kind', Kind::Container));
                    });
            })
            ->orderBy('name');
    }
}
