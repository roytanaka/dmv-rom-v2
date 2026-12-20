<?php

namespace App\Legacy\Maps;

use App\Legacy\Run;
use App\Models\Skill;

/**
 * Legacy's skills as v2's (spec #1114, #1123). v2's Skills catalogue is Legacy's list under Legacy's
 * codes, loaded by a migration (#1221), and the import never writes it. A Legacy skill is the v2 skill that has its code or,
 * failing that, its name, compared without regard to case. One with neither is unknown: the
 * reference-list check reports it, and a Member's tick on it is left out with a warning.
 */
final class SkillMap
{
    /**
     * Pseudo-skills: the "tell me more" and "interested in the executive" checkboxes Legacy
     * stores among the skill codes. Not skills, and not ported (ADR-0038 §15).
     */
    public const DROPPED = ['MORE', 'EXEC'];

    /** @var array<string, string> Legacy code, uppercase => Legacy name */
    public readonly array $names;

    /** @var array<string, int> Legacy code, uppercase => v2 skill id */
    public readonly array $ids;

    /** @var list<string> the Legacy skills still offered that v2 has no skill for, as "Name (CODE)" */
    public readonly array $onlyInLegacy;

    /** @var list<string> the names of v2's active skills no Legacy skill matches */
    public readonly array $onlyInV2;

    public function __construct(Run $run)
    {
        $skills = Skill::query()->get(['id', 'code', 'name', 'active']);
        $byCode = $skills->keyBy(fn (Skill $skill) => mb_strtolower($skill->code));
        $byName = $skills->keyBy(fn (Skill $skill) => mb_strtolower(trim($skill->name)));

        $names = [];
        $ids = [];
        $onlyInLegacy = [];

        foreach ($run->legacy->rows($run->legacy->table('MembersSkills')->orderBy('ID')) as $row) {
            $code = strtoupper(trim($row->Code));

            if ($code === '' || in_array($code, self::DROPPED, true)) {
                continue;
            }

            $names[$code] = trim($row->Name);
            $match = $byCode[mb_strtolower($code)] ?? $byName[mb_strtolower($names[$code])] ?? null;

            if ($match !== null) {
                $ids[$code] = $match->id;
            } elseif ((int) $row->Active === 1) {
                $onlyInLegacy[] = "{$names[$code]} ({$code})";
            }
        }

        $this->names = $names;
        $this->ids = $ids;
        $this->onlyInLegacy = $onlyInLegacy;
        $this->onlyInV2 = $skills->where('active', true)->whereNotIn('id', $ids)->pluck('name')->sort()->values()->all();
    }
}
