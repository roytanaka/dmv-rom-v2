<?php

namespace App\Models;

use App\Enums\LegacyImportStatus;
use App\Legacy\Import;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of the Legacy import (spec #1114, ADR-0035 §4): when it ran, how it ended, what it
 * changed per v2 table and the problems it found. Written by {@see Import}.
 *
 * @property array<string, array{inserted: int, updated: int, deleted: int, unchanged: int}> $counts
 * @property list<array{level: string, area: string, message: string}> $problems
 */
class LegacyImportRun extends Model
{
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'started_at',
        'finished_at',
        'status',
        'final',
        'counts',
        'problems',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'status' => LegacyImportStatus::class,
            'final' => 'boolean',
            'counts' => 'array',
            'problems' => 'array',
        ];
    }

    /**
     * The run's problems of one level: `error` or `warning`.
     *
     * @return list<array{level: string, area: string, message: string}>
     */
    public function problemsOf(string $level): array
    {
        return array_values(array_filter($this->problems ?? [], fn (array $problem) => $problem['level'] === $level));
    }
}
