<?php

namespace App\Models;

use App\Enums\InvitationState;
use App\Enums\Reply;
use App\Support\OrgTime;
use Carbon\CarbonImmutable;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An occasion a Host asks named Members to attend (ADR-0034). It belongs to its Host,
 * not to a Group. Name and description are as-authored content (ADR-0004); the date
 * and times are wall-clock values at the museum, stored as written.
 *
 * Authority is never client-asserted: the Host is set from the signed-in Member and
 * the state starts as Draft, so neither comes from a form's validated fields.
 */
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'date',
        'start_time',
        'end_time',
        'description',
        'guest_limit',
    ];

    /**
     * A new Invitation is a Draft (ADR-0034 §6).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'state' => InvitationState::Draft->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'state' => InvitationState::class,
        ];
    }

    /**
     * The start time as `HH:mm`: MariaDB hands a `time` column back with seconds.
     *
     * @return Attribute<string, never>
     */
    protected function startTime(): Attribute
    {
        return Attribute::get(fn (string $value): string => substr($value, 0, 5));
    }

    /**
     * The end time as `HH:mm`.
     *
     * @return Attribute<string, never>
     */
    protected function endTime(): Attribute
    {
        return Attribute::get(fn (string $value): string => substr($value, 0, 5));
    }

    /**
     * The Member who created this Invitation and runs it.
     *
     * @return BelongsTo<Member, $this>
     */
    public function host(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'host_id');
    }

    /**
     * The named extras a Guest may choose.
     *
     * @return HasMany<Option, $this>
     */
    public function options(): HasMany
    {
        return $this->hasMany(Option::class);
    }

    /**
     * The guest list.
     *
     * @return HasMany<Guest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    /**
     * Invitations a Guest can still reply to: Open, with a date that has not passed.
     *
     * @param  Builder<Invitation>  $query
     */
    public function scopeTakingReplies(Builder $query): void
    {
        $query->where('state', InvitationState::Open)
            ->whereDate('date', '>=', OrgTime::today()->toDateString());
    }

    /**
     * Closed is computed (ADR-0034 §6): an Open Invitation whose date has passed on the
     * museum's clock. The occasion's own day is not past, and a later date reopens it.
     */
    public function isClosed(): bool
    {
        return $this->state === InvitationState::Open && $this->date->lt(OrgTime::today());
    }

    /**
     * The instant the occasion starts, in UTC. The date and start time are wall-clock
     * values at the museum, so they are read in the org zone.
     */
    public function startsAt(): CarbonImmutable
    {
        return $this->instantAt($this->start_time);
    }

    /**
     * The instant the occasion ends, in UTC, read like {@see startsAt()}.
     */
    public function endsAt(): CarbonImmutable
    {
        return $this->instantAt($this->end_time);
    }

    private function instantAt(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->toDateString().' '.$time, config('app.org_timezone'))->utc();
    }

    /**
     * This Member's row on the guest list, if they have one.
     */
    public function guestFor(Member $member): ?Guest
    {
        return $this->guests()->where('member_id', $member->id)->first();
    }

    /**
     * This Member's Guest row if a queued Reminder should still go to them: the Invitation
     * is still Open and has not started, they are still current, and their Reply is still
     * Accepted. The Drain asks this at send time, because any of it may have changed since
     * the row was written.
     */
    public function guestToRemind(Member $member): ?Guest
    {
        if ($this->state !== InvitationState::Open
            || $this->startsAt()->isPast()
            || ! $member->category->canBeGuest()) {
            return null;
        }

        $guest = $this->guestFor($member);

        return $guest?->reply === Reply::Accepted ? $guest : null;
    }

    /**
     * Whether this Member may set their own Reply now: they are a Guest, and the Invitation
     * is taking replies, a rule with one home in {@see scopeTakingReplies}. This is not a
     * policy ability because `Gate::before` would grant it to the super-tier, who may answer
     * only as a Guest like anyone else.
     */
    public function takesReplyFrom(Member $member): bool
    {
        return self::query()->takingReplies()->whereKey($this->id)->exists()
            && $this->guestFor($member) !== null;
    }

    /**
     * The one move from Draft to Open: only a written mail makes it (ADR-0034 §7).
     */
    public function open(): void
    {
        $this->state = InvitationState::Open;
        $this->save();
    }

    /**
     * Hide an Open Invitation from its Guests. Their Replies stay.
     */
    public function moveToDraft(): void
    {
        $this->state = InvitationState::Draft;
        $this->save();
    }

    /**
     * Whether the Accepted Replies have reached the Guest limit (ADR-0034 §9). A Host-set
     * Reply can take the count past the limit, so this is at or over. Options do not count.
     */
    public function isFull(): bool
    {
        return $this->guest_limit !== null && $this->acceptedCount() >= $this->guest_limit;
    }

    /**
     * How many Guests have accepted.
     */
    public function acceptedCount(): int
    {
        return $this->guests()->where('reply', Reply::Accepted)->count();
    }

    /**
     * The mail the composer opens with, in the Host's language (ADR-0034 §7). The body is
     * HTML, so the as-authored fields are escaped into it.
     *
     * @return array{subject: string, body: string}
     */
    public function prefilledMail(): array
    {
        $when = __('invitations.mail.when', [
            'name' => e($this->name),
            'date' => $this->date->translatedFormat('j F Y'),
            'start' => $this->start_time,
            'end' => $this->end_time,
        ]);

        return [
            'subject' => __('invitations.mail.subject', ['name' => $this->name]),
            'body' => '<p>'.$when.'</p><p>'.nl2br(e($this->description), false).'</p>',
        ];
    }

    /**
     * Put these Members on the guest list. A Member already on it keeps their row and
     * their Reply, and the unique index holds this when two requests add the same Member.
     *
     * @param  Collection<int, Member>  $members
     */
    public function addGuests(Collection $members): void
    {
        $now = now();

        Guest::query()->insertOrIgnore($members->map(fn (Member $member): array => [
            'invitation_id' => $this->id,
            'member_id' => $member->id,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }

    /**
     * The Members who may be Guests and are not on the list yet, as a Host's pickers name them: by surname,
     * with no address.
     *
     * @return list<array{id: int, name: string}>
     */
    public function candidates(): array
    {
        return Member::query()->canBeGuest()
            ->whereNotIn('id', $this->guests()->pluck('member_id'))
            ->get()
            ->sortBy(fn (Member $member): string => $member->surnameKey())
            ->map(fn (Member $member): array => ['id' => $member->id, 'name' => $member->fullName()])
            ->values()->all();
    }

    /**
     * Record a Reply a Host was given for this Member, putting them on the guest list if they
     * are not on it. The row and the Reply land together. The lock comes first: a read before
     * it would fix the transaction's view, and the count under it would miss a Reply committed
     * in between (see {@see Guest::setReply}).
     *
     * @param  list<int>  $optionIds  Options of this Invitation
     */
    public function setReplyFor(Member $member, Reply $reply, array $optionIds = []): void
    {
        DB::transaction(function () use ($member, $reply, $optionIds): void {
            self::query()->lockForUpdate()->findOrFail($this->id);

            $this->addGuests(collect([$member]));
            $this->guestFor($member)->setReply($reply, $optionIds);
        });
    }

    /**
     * Save the fields and make the Options match the submitted list. An Option that
     * keeps its id keeps its row, so a rename does not break what later points at it.
     *
     * @param  array<string, mixed>  $fields
     * @param  list<array{id?: int|null, name: string}>  $options
     */
    public function saveWithOptions(array $fields, array $options): void
    {
        DB::transaction(function () use ($fields, $options): void {
            $this->fill($fields)->save();

            $kept = collect($options)->pluck('id')->filter();
            $this->options()->whereNotIn('id', $kept)->delete();

            foreach ($options as $option) {
                $id = $option['id'] ?? null;

                $id === null
                    ? $this->options()->create(['name' => $option['name']])
                    : $this->options()->whereKey($id)->update(['name' => $option['name']]);
            }
        });
    }
}
