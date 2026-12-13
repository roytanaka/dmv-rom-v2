<?php

namespace App\Models;

use Database\Factories\GroupListFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A saved group list (#1012, ADR-0021 §4): a named set of Groups, such as "MIS", that the
 * super-tier keeps in DMV Settings. In a Shift form, picking a list adds its Groups to the
 * Shift's chosen Groups. The Shift keeps the Groups, not the list, so editing a list never
 * changes who may sign up for a Shift already saved. The name is content (ADR-0004).
 */
class GroupList extends Model
{
    /** @use HasFactory<GroupListFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
    ];

    /**
     * The Groups on the list.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }
}
