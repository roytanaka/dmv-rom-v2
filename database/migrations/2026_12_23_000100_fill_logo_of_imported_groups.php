<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Give the Groups the Legacy import already made their logo (#1243). The import sets it only
     * when it makes a Group, so these had none. Runs once: a logo picked in DMV Settings stays,
     * and so does a later choice of no logo.
     */
    public function up(): void
    {
        foreach (self::LOGOS as $slug => $logo) {
            DB::table('groups')->where('slug', $slug)->whereNull('logo_key')->update(['logo_key' => $logo]);
        }
    }

    /** Nothing to undo: which rows were filled is not recorded. */
    public function down(): void {}

    /** @var array<string, string> Group slug => `logo_key`. */
    private const LOGOS = [
        'docents' => 'docents',
        'guides-du-rom' => 'guides-du-rom',
        'les-amis-francophiles' => 'les-amis-francophiles',
        'dmv-hands-on-tours' => 'dmv-hands-on-tours',
        'gallery-interpreters' => 'gallery-interpreters',
        'visitor-guides' => 'visitor-guides',
        'visitor-wayfinders' => 'visitor-wayfinders',
        'romwalks' => 'romwalks',
        'reception' => 'reception',
        'rombus' => 'rombus',
        'romtravel' => 'romtravel',
        'bishop-white-fea' => 'bishop-white-fea',
        'friends-of-global-south-asia-fsa' => 'friends-of-global-south-asia-fsa',
        'friends-of-textiles-costume' => 'friends-of-textiles-costume',
        'friends-of-palaeontology-fop' => 'friends-of-palaeontology-fop',
        'friends-of-earth-space-fes' => 'friends-of-earth-space-fes',
    ];
};
