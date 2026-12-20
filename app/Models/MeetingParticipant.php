<?php

namespace App\Models;

use App\Enums\ParticipantType;
use App\Support\Meetings\MeetingParticipants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Participant entry on a meeting (#1193, ADR-0044 §2): a whole Group, a Group's Executive,
 * or one Member. Stored as picked and resolved live by {@see MeetingParticipants}.
 */
class MeetingParticipant extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'meeting_id',
        'type',
        'group_id',
        'member_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ParticipantType::class,
        ];
    }

    /**
     * The meeting this entry belongs to.
     *
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * The Group a `group` or `executive` entry names.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The Member a `member` entry names.
     *
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
