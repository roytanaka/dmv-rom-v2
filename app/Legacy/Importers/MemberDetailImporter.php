<?php

namespace App\Legacy\Importers;

use App\Legacy\DateText;
use App\Legacy\DeletionBrake;
use App\Legacy\Importer;
use App\Legacy\LanguageText;
use App\Legacy\Maps\MemberMap;
use App\Legacy\Maps\SkillMap;
use App\Legacy\Run;
use App\Models\BoardPosition;
use App\Models\CategoryChange;
use App\Models\Member;
use App\Models\MemberLanguage;
use Illuminate\Support\Facades\DB;

/**
 * What hangs off a Member record (spec #1114, #1123): the Category history, the board
 * positions, the languages and the skills. After {@see MemberImporter}.
 *
 * The history and the positions are Legacy tables with their own ids. The languages and the
 * skills are text on the Member row: two free texts {@see LanguageText} parses into one row per
 * language, and a list of skill codes {@see SkillMap} matches to v2's catalogue.
 */
final class MemberDetailImporter implements Importer
{
    public const HISTORY_OWNED = ['member_id', 'category', 'date', 'departure_reason'];

    public const POSITION_OWNED = ['member_id', 'position', 'years'];

    public const LANGUAGE_OWNED = ['member_id', 'language_code', 'speaks', 'reads', 'writes'];

    /** The `legacy_keys` source of a language row: it has no Legacy row of its own. */
    public const LANGUAGE = 'Members:language';

    private const SKILLS = 'member_skill';

    private const BATCH = 500;

    private Run $run;

    public function import(Run $run): void
    {
        $this->run = $run;

        $this->categoryHistory();
        $this->boardPositions();
        $this->languagesAndSkills();
    }

    /** `MembersCategoryHistory`: one entry per Category change, and Reinstate's marker. */
    private function categoryHistory(): void
    {
        $changes = $this->run->sync(CategoryChange::class, self::HISTORY_OWNED);
        $orphans = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table('MembersCategoryHistory')->orderBy('ID')) as $row) {
            $memberId = $this->memberId($row->MemberID);

            if ($memberId === null) {
                $orphans[] = (int) $row->MemberID;

                continue;
            }

            $category = MemberMap::category($row->CategoryCode);

            if ($category === null && ! MemberMap::isReinstate($row->CategoryCode)) {
                $this->run->warn('category_changes', "Member {$row->MemberID}: the history entry {$row->ID} has the Category \"{$row->CategoryCode}\", which is not known: left out.");

                continue;
            }

            $date = DateText::date((string) $row->YYYYMMDD);

            if ($date === null) {
                $this->run->warn('category_changes', "Member {$row->MemberID}: the history entry {$row->ID} has no date (\"{$row->YYYYMMDD}\"): left out.");

                continue;
            }

            $changes->put('MembersCategoryHistory', $row->ID, [
                'member_id' => $memberId,
                'category' => $category === null ? CategoryChange::REINSTATE : $category[0]->value,
                'date' => $date,
                'departure_reason' => $category[1] ?? null,
            ]);
        }

        $this->reportOrphans('category_changes', 'MembersCategoryHistory', $orphans);
    }

    /** `MembersBoardPositions`: free text, with free-text years. */
    private function boardPositions(): void
    {
        $positions = $this->run->sync(BoardPosition::class, self::POSITION_OWNED);
        $orphans = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table('MembersBoardPositions')->orderBy('PositionID')) as $row) {
            $position = trim((string) $row->Position);

            // Legacy holds rows with nothing in them.
            if ($position === '') {
                continue;
            }

            $memberId = $this->memberId($row->MemberID);

            if ($memberId === null) {
                $orphans[] = (int) $row->MemberID;

                continue;
            }

            $positions->put('MembersBoardPositions', $row->PositionID, [
                'member_id' => $memberId,
                'position' => $position,
                'years' => trim((string) $row->Years) ?: null,
            ]);
        }

        $this->reportOrphans('board_positions', 'MembersBoardPositions', $orphans);
    }

    /** The language texts and the skill codes on each `Members` row. */
    private function languagesAndSkills(): void
    {
        $languages = $this->run->sync(MemberLanguage::class, self::LANGUAGE_OWNED);
        $skills = new SkillMap($this->run);

        // v2 allows a language once per Member, so a row made in v2 is taken over, not doubled.
        $existing = [];

        foreach (MemberLanguage::query()->toBase()->get(['id', 'member_id', 'language_code']) as $language) {
            $existing["{$language->member_id}:".LanguageText::key($language->language_code)] = (int) $language->id;
        }

        $ticked = [];
        $unknown = [];

        $rows = $this->run->legacy->rows($this->run->legacy->table(MemberImporter::SOURCE)
            ->select(['MemberID', 'First_Language', 'Other_Languages_Spoken', 'Skills_Code'])
            ->orderBy('MemberID'));

        foreach ($rows as $row) {
            $memberId = $this->memberId($row->MemberID);

            if ($memberId === null) {
                continue;
            }

            $parsed = LanguageText::parse($row->First_Language, $row->Other_Languages_Spoken);

            foreach ($parsed['languages'] as $code => $can) {
                $key = $row->MemberID.':'.LanguageText::key($code);
                $owned = ['member_id' => $memberId, 'language_code' => $code] + $can;
                $id = $existing["{$memberId}:".LanguageText::key($code)] ?? null;

                if ($id !== null && ! $languages->has(self::LANGUAGE, $key) && ! $languages->isKeyed($id)) {
                    $languages->adopt(self::LANGUAGE, $key, $id, $owned);
                } else {
                    $languages->put(self::LANGUAGE, $key, $owned);
                }
            }

            foreach ($parsed['unparsed'] as $text) {
                $this->run->warn('member_languages', "Member {$row->MemberID}: the language text \"{$text}\" was not understood: left out.");
            }

            foreach (self::skillCodes((string) $row->Skills_Code) as $code) {
                if (isset($skills->ids[$code])) {
                    $ticked["{$memberId}|{$skills->ids[$code]}"] = [$memberId, $skills->ids[$code]];
                } else {
                    $unknown[$code] = ($unknown[$code] ?? 0) + 1;
                }
            }
        }

        foreach ($unknown as $code => $members) {
            $name = isset($skills->names[$code]) ? " ({$skills->names[$code]})" : '';
            $this->run->warn(self::SKILLS, "The skill code \"{$code}\"{$name} is not a v2 skill: left out for {$members} ".($members === 1 ? 'Member' : 'Members').'.');
        }

        $this->syncSkills($ticked);
    }

    /**
     * The skill codes in a `Skills_Code` text ("1COPY;2PBSP;"), each once. The leading digit is
     * a proficiency level nothing reads; MORE and EXEC are not skills. Free text typed among the
     * codes comes back as it is, and matches no skill.
     *
     * @return list<string>
     */
    private static function skillCodes(string $text): array
    {
        $codes = [];

        foreach (explode(';', $text) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $code = preg_match('/^\d?([A-Za-z]{2,10})$/', $part, $found) === 1 ? strtoupper($found[1]) : $part;

            if (! in_array($code, SkillMap::DROPPED, true)) {
                $codes[$code] = $code;
            }
        }

        return array_values($codes);
    }

    /**
     * Make `member_skill` exactly the ticks Legacy has. The pivot has no id, so it cannot have a
     * Legacy key: it is compared whole, and a tick made in v2 goes like any other v2-born row.
     *
     * @param  array<string, array{int, int}>  $ticked  "member|skill" => [member id, skill id]
     *
     * @throws DeletionBrake
     */
    private function syncSkills(array $ticked): void
    {
        $counts = $this->run->counts(self::SKILLS);
        $stale = [];

        foreach (DB::table(self::SKILLS)->orderBy('member_id')->orderBy('skill_id')->get() as $row) {
            if (isset($ticked["{$row->member_id}|{$row->skill_id}"])) {
                unset($ticked["{$row->member_id}|{$row->skill_id}"]);
                $counts->unchanged++;
            } else {
                $stale[(int) $row->member_id][] = (int) $row->skill_id;
            }
        }

        $deleted = array_sum(array_map(count(...), $stale));
        $total = $counts->unchanged + $deleted;

        if (! $this->run->allowMassDelete && $deleted > $total * Run::BRAKE) {
            throw new DeletionBrake(self::SKILLS, $deleted, $total);
        }

        foreach ($stale as $memberId => $skillIds) {
            DB::table(self::SKILLS)->where('member_id', $memberId)->whereIn('skill_id', $skillIds)->delete();
        }

        foreach (array_chunk(array_values($ticked), self::BATCH) as $rows) {
            DB::table(self::SKILLS)->insert(array_map(fn (array $row) => ['member_id' => $row[0], 'skill_id' => $row[1]], $rows));
        }

        $counts->deleted += $deleted;
        $counts->inserted += count($ticked);
    }

    /** The v2 Member a Legacy row belongs to, or null when Legacy no longer has that Member. */
    private function memberId(mixed $legacyId): ?int
    {
        return $legacyId === null ? null : $this->run->idOf(Member::class, MemberImporter::SOURCE, (int) $legacyId);
    }

    /**
     * Report the rows that point at a Member Legacy does not have, in one line per table: Legacy
     * deletes a Member row and leaves what hung off it.
     *
     * @param  list<int>  $memberIds  one per orphan row
     */
    private function reportOrphans(string $area, string $table, array $memberIds): void
    {
        if ($memberIds === []) {
            return;
        }

        $rows = count($memberIds);
        $members = array_unique($memberIds);
        sort($members);

        $this->run->error($area, $rows.' '.$table.($rows === 1 ? ' row points' : ' rows point').' at Members Legacy does not have (MemberIDs '.implode(', ', $members).'): not imported.');
    }
}
