<?php

namespace App\Models;

use App\Policies\DonationPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Donation (#1212, ADR-0038 §16): a gift recorded on a membership in a Group that takes donors,
 * any standing. A date (never in the future) and an optional amount in dollars and cents. Keyed on
 * the membership, which carries the Member and the Group, so removing the membership removes its
 * Donations. Read and edited through {@see DonationPolicy}.
 */
class Donation extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'group_member_id',
        'date',
        'amount',
        'created_by',
        'updated_by',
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
            'amount' => 'decimal:2',
        ];
    }

    /**
     * The Donation as a page shows it, on the roster's Donations dialog and on My Hours.
     *
     * @return array{date: string, amount: string|null}
     */
    public function row(): array
    {
        return [
            'date' => $this->date->toDateString(),
            'amount' => $this->amount,
        ];
    }

    /**
     * The membership this Donation is recorded on.
     *
     * @return BelongsTo<GroupMember, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(GroupMember::class, 'group_member_id');
    }
}
