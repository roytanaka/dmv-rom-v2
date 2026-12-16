<?php

namespace App\Models;

use App\Actions\SwitchFlag;
use App\Enums\FlagSwitchChannel;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the flag-switch log (ADR-0042 §11): which flag was switched, on or off, for whom
 * (`everyone`, or the listed Member emails), its Rollout before and after, who switched it,
 * through which channel, and when. Written by {@see SwitchFlag}, never edited.
 * No foreign keys: the actor and emails are snapshots, so rows outlive the Members.
 */
class FlagSwitch extends Model
{
    public const UPDATED_AT = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'flag',
        'scope',
        'emails',
        'on',
        'before',
        'after',
        'actor',
        'channel',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'emails' => 'array',
            'on' => 'boolean',
            'before' => 'array',
            'after' => 'array',
            'channel' => FlagSwitchChannel::class,
        ];
    }
}
