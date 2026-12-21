<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use Database\Factories\GroupMemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A membership — the pivot row binding a Member to a Group with a within-Group
 * `status` (App\Enums\MembershipStatus) and an optional LOA window. The single
 * authoritative source of "who is in this Group, with what standing" that every
 * authorization decision and roster reads (PRD #126, slice 3).
 */
class GroupMember extends Model
{
    /** @use HasFactory<GroupMemberFactory> */
    use HasFactory;

    /**
     * The pivot keeps its own surrogate id and timestamps, so the conventional
     * table name is set explicitly (Eloquent would otherwise pluralise it).
     *
     * @var string
     */
    protected $table = 'group_member';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'group_id',
        'member_id',
        'status',
        // Free text in the Group's own words (#1004).
        'position',
        // Each Position's place on the Leadership card, from Legacy (#1238).
        'position_orders',
        'loa_start',
        'loa_end',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'position_orders' => 'array',
            'loa_start' => 'date',
            'loa_end' => 'date',
        ];
    }

    /**
     * Departure removes roles (#1011, ADR-0011 §1): a membership saved into a departed
     * standing loses every role row in the same write. Both departure paths, the roster's
     * Resign and a Records change of Category, save through here, so they cannot drift.
     * Coming back brings no role back: an officer grants it again, on purpose.
     *
     * An edited Position drops its Legacy places (#1238): they would no longer line up with
     * the text, so the card lists it after the ordered ones. The import sets both together.
     */
    protected static function booted(): void
    {
        static::saving(function (GroupMember $membership): void {
            if ($membership->isDirty('position') && ! $membership->isDirty('position_orders')) {
                $membership->position_orders = null;
            }
        });

        static::saved(function (GroupMember $membership): void {
            if ($membership->wasChanged('status') && ! $membership->confersAuthority()) {
                $membership->roles()->delete();
                $membership->unsetRelation('roles');
            }
        });
    }

    /**
     * Whether this membership confers anything (#1011): true unless its standing has
     * departed ({@see MembershipStatus::hasDeparted()}). Every role, steward and "member of
     * the Group" check reads a membership only when this holds.
     */
    public function confersAuthority(): bool
    {
        return ! $this->status->hasDeparted();
    }

    /**
     * The Positions in the free text, one per ";"-separated part (#1238), each with its place
     * on the Leadership card: the Legacy place at the same index, or null.
     *
     * @return list<array{position: string, order: ?int}>
     */
    public function positionList(): array
    {
        $orders = $this->position_orders ?? [];
        $positions = [];

        foreach (explode(';', (string) $this->position) as $index => $part) {
            if (trim($part) !== '') {
                $positions[] = ['position' => trim($part), 'order' => $orders[$index] ?? null];
            }
        }

        return $positions;
    }

    /**
     * The Group this membership is in.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The Member this membership belongs to.
     *
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * The roles this membership carries — a membership may hold several at once
     * (e.g. a Chair who also schedules).
     *
     * @return HasMany<GroupMemberRole, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(GroupMemberRole::class);
    }

    /**
     * The Tours this Membership holds (ADR-0033 §3). Deleted with the Membership.
     *
     * @return HasMany<Qualification, $this>
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(Qualification::class);
    }

    /**
     * The Donations recorded on this membership (#1212, ADR-0038 §16). Deleted with it.
     *
     * @return HasMany<Donation, $this>
     */
    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * Limit to memberships in present standing ({@see MembershipStatus::canSignUp()}); with
     * `onLeave`, LOA memberships too. One of the two roster rules the Email Audiences ("Whole
     * Group") and meeting Participants (a picked Group) share, so the two cannot drift
     * (ADR-0024 §5, ADR-0044 §2).
     *
     * @param  Builder<GroupMember>  $query
     */
    public function scopeInPresentStanding(Builder $query, bool $onLeave = false): void
    {
        $query->whereIn('status', $onLeave ? MembershipStatus::belongingValues() : MembershipStatus::presentValues());
    }

    /**
     * Limit to memberships in present standing that hold at least one Role: a Group's
     * Executive. The other shared roster rule, read by the Audience "The group's Executive" and
     * by an `executive` meeting Participant entry (ADR-0024 §5, ADR-0044 §2). An Inactive or
     * on-leave role-holder is not Executive (#1224).
     *
     * @param  Builder<GroupMember>  $query
     */
    public function scopeHoldingRole(Builder $query): void
    {
        $query->inPresentStanding()->whereHas('roles');
    }
}
