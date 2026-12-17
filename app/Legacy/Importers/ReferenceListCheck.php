<?php

namespace App\Legacy\Importers;

use App\Legacy\Importer;
use App\Legacy\Maps\SkillMap;
use App\Legacy\Run;
use App\Models\FeeCategory;
use App\Models\ServiceAward;
use App\Models\SkillCategory;

/**
 * The reference lists (spec #1114, #1123): fee categories, Service awards, skills and their
 * categories. v2 seeds its own (ADR-0038 §11), so the import writes none of them. Each run
 * compares Legacy's list with v2's and reports a difference as one warning per list, for the
 * Support-operator to settle with a seeder change.
 */
final class ReferenceListCheck implements Importer
{
    public function import(Run $run): void
    {
        $this->feeCategories($run);
        $this->serviceAwards($run);
        $this->skills($run);
    }

    /** By code: the name, the extra line, the amount and whether it is offered. */
    private function feeCategories(Run $run): void
    {
        $legacy = [];

        foreach ($run->legacy->rows($run->legacy->table('MembersCategoryFees')->orderBy('ID')) as $row) {
            $legacy[trim($row->Code)] = [
                'name' => self::quoted($row->Name),
                'extra' => self::quoted($row->Extra),
                'amount' => number_format((float) $row->Fee, 2, '.', ''),
                'active' => self::yesNo((int) $row->Active === 1),
            ];
        }

        $v2 = FeeCategory::query()->orderBy('id')->get()->mapWithKeys(fn (FeeCategory $fee) => [$fee->code => [
            'name' => self::quoted($fee->name),
            'extra' => self::quoted($fee->extra),
            'amount' => $fee->amount,
            'active' => self::yesNo($fee->active),
        ]])->all();

        $this->report($run, 'fee_categories', 'fee categories', 'MembersCategoryFees', $legacy, $v2);
    }

    /** By code: the name and whether it is offered. */
    private function serviceAwards(Run $run): void
    {
        $legacy = [];

        foreach ($run->legacy->rows($run->legacy->table('MembersServiceAwards')->orderBy('ID')) as $row) {
            $legacy[trim($row->Code)] = ['name' => self::quoted($row->Name), 'active' => self::yesNo((int) $row->Active === 1)];
        }

        $v2 = ServiceAward::query()->orderBy('id')->get()->mapWithKeys(fn (ServiceAward $award) => [$award->code => [
            'name' => self::quoted($award->name),
            'active' => self::yesNo($award->active),
        ]])->all();

        $this->report($run, 'service_awards', 'Service awards', 'MembersServiceAwards', $legacy, $v2);
    }

    /**
     * The skills still offered, matched as {@see SkillMap} matches them, and their categories by
     * name. v2's codes are its own, so only what one side lacks is a difference.
     */
    private function skills(Run $run): void
    {
        $skills = new SkillMap($run);

        $this->report($run, 'skills', 'skills', 'MembersSkills', array_fill_keys($skills->onlyInLegacy, []), array_fill_keys($skills->onlyInV2, []));

        $legacy = [];

        foreach ($run->legacy->rows($run->legacy->table('MembersSkillsCategory')->where('Active', 1)->orderBy('ID')) as $row) {
            $legacy[mb_strtolower(trim($row->Name))] = trim($row->Name);
        }

        $v2 = SkillCategory::query()->where('active', true)->orderBy('display_order')->orderBy('id')->pluck('name')
            ->mapWithKeys(fn (string $name) => [mb_strtolower(trim($name)) => trim($name)])->all();

        $this->report(
            $run, 'skill_categories', 'skill categories', 'MembersSkillsCategory',
            array_fill_keys(array_diff_key($legacy, $v2), []),
            array_fill_keys(array_diff_key($v2, $legacy), []),
        );
    }

    /**
     * Warn once when the two lists differ: the entries only one side has, and the entries both
     * have whose fields differ.
     *
     * @param  array<string, array<string, string>>  $legacy  entry => its fields
     * @param  array<string, array<string, string>>  $v2
     */
    private function report(Run $run, string $area, string $list, string $table, array $legacy, array $v2): void
    {
        $different = [];

        foreach (array_intersect_key($legacy, $v2) as $entry => $fields) {
            $changes = [];

            foreach ($fields as $field => $value) {
                if ($value !== $v2[$entry][$field]) {
                    $changes[] = "{$field} {$value} in Legacy, {$v2[$entry][$field]} in v2";
                }
            }

            if ($changes !== []) {
                $different[] = $entry.' ('.implode('; ', $changes).')';
            }
        }

        $parts = array_filter([
            'Only in Legacy' => implode('; ', array_keys(array_diff_key($legacy, $v2))),
            'Only in v2' => implode('; ', array_keys(array_diff_key($v2, $legacy))),
            'Different' => implode('; ', $different),
        ]);

        if ($parts === []) {
            return;
        }

        $message = "v2's {$list} differ from Legacy's {$table}.";

        foreach ($parts as $label => $entries) {
            $message .= " {$label}: {$entries}.";
        }

        $run->warn($area, $message);
    }

    private static function quoted(?string $text): string
    {
        return '"'.trim((string) $text).'"';
    }

    private static function yesNo(bool $value): string
    {
        return $value ? 'yes' : 'no';
    }
}
