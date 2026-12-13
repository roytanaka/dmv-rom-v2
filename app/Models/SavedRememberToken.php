<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Member's remember_token and password hash, saved by email while staging reseeds (#1022). It lives on the
 * `feedback` connection, which deploys never reset. See the `remember-tokens:save` and
 * `remember-tokens:restore` commands. The email is stored trimmed and lowercased.
 */
class SavedRememberToken extends Model
{
    protected $connection = 'feedback';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'email',
        'remember_token',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'remember_token',
        'password',
    ];

    /** The form an email is saved and matched in. */
    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
