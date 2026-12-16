<?php

namespace App\Models;

use App\Enums\ShiftAudience;
use App\Support\OrgTime;
use App\Support\Scheduling\ObjectHold;
use Carbon\CarbonImmutable;
use Database\Factories\ShiftFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * A Shift (#355, PRD #352, ADR-0021 §2) — a slot on a Schedule. A Shift is a *slot, not
 * a seat*: `capacity` is an integer, never N byte-identical rows. It belongs to exactly
 * one Schedule (there are no orphan Shifts — a one-off Shift is a Schedule with a
 * one-day range) and carries an optional {@see ShiftKind}; Reception's Shifts carry
 * null.
 *
 * A Shift has **no state** — it inherits everything (visibility, past-ness, its Group)
 * from its Schedule. `starts_at` / `ends_at` are instants stored in UTC and read on the
 * org wall clock; duration is always derived from the pair, never stored. `audience`
 * decides who is shown a Sign-up button ({@see ShiftAudience}); it does not bind a
 * Scheduler placing a named person.
 */
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * The most units a self-serve Shift may run (#585, ADR-0026 §2). A hard constant, not a
     * Group setting: legacy's dropdown bound of 8 carried no meaning behind it, so it stays a
     * ceiling the Form Requests enforce rather than a per-Group knob.
     */
    public const SELF_SERVE_MAX_UNITS = 8;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'schedule_id',
        'starts_at',
        'ends_at',
        'capacity',
        'shift_kind_id',
        'audience',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'capacity' => 'integer',
            'audience' => ShiftAudience::class,
        ];
    }

    /**
     * The end instant a self-serve Shift derives from its start, a unit count, and the
     * Group's per-unit length (#585, ADR-0026 §2). A Gallery Interpreter picks units, not
     * an end time — the count is never stored — so `ends_at` is always `starts_at` plus
     * `units` × `unitMinutes`. The single server-side home of that arithmetic, mirroring
     * the client's `deriveEndsAt` helper so the form's preview and the stored value agree.
     */
    public static function deriveEndsAt(DateTimeInterface $startsAt, int $units, int $unitMinutes): CarbonImmutable
    {
        return CarbonImmutable::instance($startsAt)->addMinutes($units * $unitMinutes);
    }

    /**
     * The window an Object on this Shift's seats counts as in use (#586, ADR-0026 §3, §4) — the
     * single home of that arithmetic, read by the double-booking block. For an ordinary Shift it
     * is the Shift's own `[starts_at, ends_at]`; an off-site kind widens it to the start of the
     * day before and the end of the day after (#587), which lands here as one added branch.
     */
    public function objectHold(): ObjectHold
    {
        $start = CarbonImmutable::instance($this->starts_at);
        $end = CarbonImmutable::instance($this->ends_at);

        if ($this->kind?->off_site) {
            $timezone = config('app.org_timezone');
            $start = $start->setTimezone($timezone)->startOfDay()->subDay();
            $end = $end->setTimezone($timezone)->endOfDay()->addDay();
        }

        return new ObjectHold($start, $end);
    }

    /**
     * Whether the Shift's start instant has passed on the org wall clock (#554, ADR-0021
     * §Sign-up) — a seat is takeable and droppable by a Member only *until* the Shift
     * starts. The comparison is instant-to-instant, so it is timezone-agnostic; there is
     * no lead window, because the ADR has none.
     */
    public function hasStarted(): bool
    {
        return ! CarbonImmutable::now()->isBefore($this->starts_at);
    }

    /**
     * Whether the seat-holders' sign-out window has opened (#445, ADR-0023 §5): from five
     * minutes before `ends_at`, with no upper bound. The SignUpPolicy's seat-holder rule and the
     * card's own-seat form (#652) both read this one bound.
     */
    public function signOutWindowIsOpen(): bool
    {
        return ! CarbonImmutable::now()->isBefore($this->ends_at->subMinutes(5));
    }

    /**
     * Whether the Shift falls on a date after today on the org wall clock (#772). A Shift at
     * 00:30 tomorrow is after today even while the server's UTC date already reads tomorrow.
     */
    public function isAfterToday(): bool
    {
        return CarbonImmutable::instance($this->starts_at)
            ->setTimezone(config('app.org_timezone'))
            ->startOfDay()
            ->isAfter(OrgTime::now()->startOfDay());
    }

    /**
     * Whether the Member may change or delete this self-authored Shift (#585, ADR-0026 §1) —
     * the derived ownership rule, since `shifts` records no author: ADR-0036 §8 closed #334 by
     * adding authorship columns only where a screen shows them, and none shows a Shift's.
     * A Member owns a Shift, and may edit or delete it, exactly while:
     *
     * - the owning Group is **self-serve** and **active** — an archived or expired Group is
     *   read-only for everyone (#839, ADR-0036 §2), and since this rule sits outside the Gate
     *   the `Gate::before` refusal never reaches it, so it checks `isActive()` itself;
     * - the Shift's **capacity is 1** (a Member never authors a wider slot, so a wider one
     *   is a Scheduler's and off-limits);
     * - the Shift's **only Sign-up is the Member's** (they hold the one seat, so the Shift is
     *   theirs); and
     * - the Shift **has not started** — edit and delete close at the start, the same bound
     *   take and drop answer to (#554, ADR-0026 §6). After the start only the Scheduler acts.
     *
     * The accepted edge (ADR-0026 §1): a capacity-1 Shift a Scheduler authored and placed
     * this Member on is editable by them too, because ownership is derived, not authored.
     *
     * Read directly, never as a Gate ability, on purpose (#647, ADR-0017 §5): the
     * `Gate::before` super-tier short-circuit would grant it to the President on every
     * Shift. This is an ownership rule, not a permission, so it binds super-tier too;
     * officers edit other people's Shifts through the Scheduler's Edit.
     */
    public function isSelfServeOwnedBy(Member $member): bool
    {
        // Read the seats from the loaded relation when the caller already has them (the Agenda
        // payload loads every Shift's Sign-ups), and query once when it does not (a route-bound
        // Shift in a Form Request) — so this never lazy-loads under strict mode nor N+1s a page.
        $this->loadMissing('signUps');
        $signUps = $this->signUps;

        $group = $this->schedule->group;

        return $group->self_serve_shifts
            && $group->isActive()
            && $this->capacity === 1
            && $signUps->count() === 1
            && $signUps->first()->member_id === $member->getKey()
            && ! $this->hasStarted();
    }

    /**
     * The Member's own seat on this Shift, or null. An owner editing their self-serve Shift keeps
     * the Objects this seat carries and is never held against itself (ADR-0026 §3, ADR-0039 §3a).
     */
    public function seatOf(Member $member): ?SignUp
    {
        return $this->signUps()->where('member_id', $member->getKey())->first();
    }

    /**
     * The Tours a Sign-up on this Shift chooses from (#790, ADR-0033 §2): the active Tours its kind
     * maps to, in the Group's order ({@see Tour::scopeOrdered()}). Empty for a kind-less Shift or a
     * kind with no active Tour, and then a Sign-up carries no Tour. One Tour is filled in; several
     * make the Member pick ({@see Member::toursGivableOn()} narrows them to the ones the Member may
     * give).
     *
     * A Booking's Shift offers the Booking's Tour alone (#795, ADR-0032 §1), whatever its kind maps
     * to and even once that Tour is retired: the client booked that Tour. Every Tour-carrying write
     * (take, place, change Tour) and the Agenda's Tour fields read through here, so they follow.
     *
     * Reads `booking.tour` and `kind.tours` from the loaded relations when the caller has them (the
     * Agenda payload eager-loads both), and loads them once otherwise, so it never lazy-loads under
     * strict mode.
     *
     * @return Collection<int, Tour>
     */
    public function toursOffered(): Collection
    {
        $this->loadMissing('booking.tour');

        if ($this->booking !== null) {
            return collect([$this->booking->tour]);
        }

        if ($this->shift_kind_id === null) {
            return collect();
        }

        $this->loadMissing('kind.tours');

        return $this->kind->tours
            ->where('active', true)
            ->sortBy([['sort_order', 'asc'], ['name', 'asc']])
            ->values()
            ->toBase();
    }

    /**
     * Whether this Shift is a Booking's (#795, ADR-0032 §1). Its times and capacity are the
     * Booking's, changed through the Booking, never through Shift authoring.
     */
    public function isBooking(): bool
    {
        $this->loadMissing('booking');

        return $this->booking !== null;
    }

    /**
     * Clear the Tour on this Shift's Sign-ups when its kind no longer offers it (ADR-0033 §2) —
     * after the Shift moves to another kind, or to none. A seat whose Tour the new kind still
     * offers keeps it. Call after the kind change is saved.
     */
    public function clearToursNotOffered(): void
    {
        $this->unsetRelation('kind');

        $this->signUps()
            ->whereNotNull('tour_id')
            ->whereNotIn('tour_id', $this->toursOffered()->pluck('id')->all())
            ->update(['tour_id' => null]);
    }

    /**
     * The Schedule this Shift belongs to — the source of everything it inherits.
     *
     * @return BelongsTo<Schedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    /**
     * The Shift's kind, where the Group uses kinds. Null for Reception's Shifts.
     *
     * @return BelongsTo<ShiftKind, $this>
     */
    public function kind(): BelongsTo
    {
        return $this->belongsTo(ShiftKind::class, 'shift_kind_id');
    }

    /**
     * The Groups a `chosen` Shift is offered to (#1012, ADR-0021 §4). Empty for `group` and
     * `open`. A saved group list is expanded into these rows when the Shift is saved.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function audienceGroups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    /**
     * Store the audience and, for `chosen`, replace its Groups (#1012). The Groups are cleared
     * for `group` and `open`, so a Shift never keeps a stale list behind another audience.
     *
     * @param  list<int>  $groupIds
     */
    public function syncAudienceGroups(array $groupIds): void
    {
        $this->audienceGroups()->sync($this->audience === ShiftAudience::Chosen ? $groupIds : []);
    }

    /**
     * The Booking this Shift staffs (#795, ADR-0032 §1) — null for every Shift but a group tour's.
     *
     * @return HasOne<Booking, $this>
     */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /**
     * The Sign-ups on this Shift — the Members holding its seats (#357, ADR-0021). The
     * Shift is full when this count reaches {@see $capacity}; lowering capacity below it
     * is blocked, and deleting the Shift is permitted only when it is empty.
     *
     * @return HasMany<SignUp, $this>
     */
    public function signUps(): HasMany
    {
        return $this->hasMany(SignUp::class);
    }
}
