<?php

namespace App\Models;

use App\Enums\ObjectStatus;
use Database\Factories\HandlingObjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A Group's Object (#584, ADR-0026 §3) — one artefact in the handling collection a Gallery
 * Interpreter takes onto the floor. The same three columns and the same maintenance shape as
 * {@see ShiftKind}: group-scoped, and never deleted. A {@see ObjectStatus} says whether it can be
 * picked now (ADR-0039 §3a): Available, Unavailable (out for a while, still listed) or Archived
 * (off the list, restorable). Objects are always listed A to Z ({@see scopeOrdered()}).
 *
 * The class is prefixed `HandlingObject` because PHP reserves the bare word `Object`; the table
 * and the glossary term both stay `objects` / **Object**. A Sign-up carries zero or more Objects
 * through the `object_sign_up` pivot — reservation lives on the Sign-up, not the Shift, because
 * several volunteers may share one Shift and each reserves their own (ADR-0015). The pivot is
 * unused until the seats ticket.
 *
 * `name` and the optional `comment` are officer-authored content, stored single-column and
 * as-authored — never translated (ADR-0004).
 */
class HandlingObject extends Model
{
    /** @use HasFactory<HandlingObjectFactory> */
    use HasFactory;

    /**
     * The glossary term is the table name; only the class is prefixed.
     *
     * @var string
     */
    protected $table = 'objects';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'group_id',
        'name',
        'status',
        'comment',
        'folder_id',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ObjectStatus::class,
        ];
    }

    /**
     * The Group this Object belongs to.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The Object's information package (#1060, ADR-0039 §5) — a Folder of the Group's Document
     * library. Null when none is set, or once that Folder is deleted.
     *
     * @return BelongsTo<DocumentFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'folder_id');
    }

    /**
     * The Sign-ups reserving this Object. Unused until the seats ticket (#586) puts Objects on
     * Sign-ups; the relation and its pivot exist so the schema is complete.
     *
     * @return BelongsToMany<SignUp, $this>
     */
    public function signUps(): BelongsToMany
    {
        // The class is prefixed but the pivot columns follow the glossary term, so the keys are
        // named explicitly rather than derived from the class name.
        return $this->belongsToMany(SignUp::class, 'object_sign_up', 'object_id', 'sign_up_id');
    }

    /**
     * Limit the query to the Objects a new Sign-up may reserve — Available only. The self-serve
     * "must carry an Object" rule counts these too (ADR-0039 §3a, §7).
     *
     * @param  Builder<HandlingObject>  $query
     */
    public function scopePickable(Builder $query): void
    {
        $query->where('status', ObjectStatus::Available);
    }

    /**
     * Limit the query to the Objects Members see listed — Available and Unavailable. Archived ones
     * are left out; officers read the full set.
     *
     * @param  Builder<HandlingObject>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->whereIn('status', [ObjectStatus::Available, ObjectStatus::Unavailable]);
    }

    /**
     * Order A to Z — every Object listing reads by name (ADR-0039 §3a).
     *
     * @param  Builder<HandlingObject>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('name');
    }
}
