<?php

namespace App\Models;

use App\Enums\MeetingFileKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One file of a meeting (#1195, ADR-0044 §4): its agenda, its minutes or a named report. Not a
 * Group library Document: it opens to the meeting's Participants and whoever manages its Group
 * (`MeetingPolicy::viewFiles`). An upload keeps its bytes on the private disk under an opaque
 * UUID (`storage_path`) and hands back `original_filename` (docs/conventions.md § Documents); a
 * report imported from the Legacy app as a web address has `url` and no file columns.
 */
class MeetingFile extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'meeting_id',
        'kind',
        'name',
        'url',
        'original_filename',
        'storage_path',
        'mime_type',
        'size_bytes',
        'uploaded_by_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MeetingFileKind::class,
            'size_bytes' => 'integer',
        ];
    }

    /**
     * The meeting this file belongs to.
     *
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * The Member who uploaded it, if still on record.
     *
     * @return BelongsTo<Member, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'uploaded_by_id');
    }
}
