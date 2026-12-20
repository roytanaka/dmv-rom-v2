<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The Skills catalogue becomes Legacy's own (#1221): the 30 skills Legacy still offers, in its
     * 8 categories, under Legacy's codes so the import matches every Member's tick by code. Loaded
     * here, like the fee categories, so it exists wherever the schema does: production never
     * seeds. Category order is Legacy's (by ID); skills render by name, as Legacy lists them.
     *
     * Replaces the hand-transcribed catalogue of PRD #243, which only a seeder ever loaded: any
     * of its rows are removed first, with their ticks.
     */
    public function up(): void
    {
        $now = now();

        DB::table('skills')->whereIn('code', self::PRD_243_SKILLS)->delete();
        DB::table('skill_categories')->whereIn('code', self::PRD_243_CATEGORIES)->delete();

        foreach (self::CATALOGUE as $order => [$code, $name, $skills]) {
            DB::table('skill_categories')->updateOrInsert(
                ['code' => $code],
                ['name' => $name, 'display_order' => $order + 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            );

            $categoryId = DB::table('skill_categories')->where('code', $code)->value('id');

            foreach ($skills as $skillCode => $skillName) {
                DB::table('skills')->updateOrInsert(
                    ['code' => $skillCode],
                    ['category_id' => $categoryId, 'name' => $skillName, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('skills')->whereIn('code', array_merge(...array_map(fn (array $category) => array_keys($category[2]), self::CATALOGUE)))->delete();
        DB::table('skill_categories')->whereIn('code', array_column(self::CATALOGUE, 0))->delete();
    }

    /**
     * Legacy's active `MembersSkillsCategory` rows in ID order, each with its active
     * `MembersSkills` (names trimmed). EXEC and MORE are not skills (ADR-0038 §15).
     *
     * @var list<array{0: string, 1: string, 2: array<string, string>}>
     */
    private const CATALOGUE = [
        ['COMM', 'Communications', [
            'TREF' => 'Translate EN > FR',
            'PRPP' => 'Presentation Preparation',
            'PBSP' => 'Public Speaking',
            'WRED' => 'Writing and Editing',
            'COPY' => 'Copywriting',
        ]],
        ['BUSINESS', 'Business Skills', [
            'FIBD' => 'Finance and Budget Mgmt',
            'ANAT' => 'Analysis of process or data',
        ]],
        ['HRMGMT', 'Human Resource Management', [
            'RCRT' => 'Recruitment',
            'HRSC' => 'Human Resources Professional',
            'TRNG' => 'Teaching and Training',
            'CHNG' => 'Change Management',
        ]],
        ['CRM', 'Customer Relations', [
            'PBRL' => 'Internal Collaboration',
            'CSCM' => 'Customer Service, DEI (Diversity, Equity and Inclusion)',
        ]],
        ['ORGZ', 'Organizational Skills', [
            'SCHD' => 'Scheduling',
            'PRJM' => 'Project Management',
            'TIME' => 'Time Management',
        ]],
        ['PROFSS', 'Professional Skills', [
            'FLVD' => 'Film, Video and Photography',
            'GOVN' => 'Governance',
            'ARTG' => 'Art and Graphics',
            'LIBR' => 'Librarian or Archivist',
            'RSCH' => 'Research',
        ]],
        ['DIGITAL', 'Digital Knowledge', [
            'EXCL' => 'Spreadsheets',
            'PWPT' => 'Slideshows',
            'SOCL' => 'Social Media',
            'WBPR' => 'Web Programming',
            'WDPR' => 'Word Processing',
            'DPUB' => 'Desktop Publishing',
        ]],
        ['LDR', 'Leadership Skills', [
            'COCH' => 'Coaching',
            'PRBS' => 'Problem Solving',
            'STRT' => 'Strategic Thinking and Planning',
        ]],
    ];

    /** The PRD #243 catalogue's codes, removed above. */
    private const PRD_243_SKILLS = [
        'copywriting', 'editing-proofreading', 'translation', 'public-speaking', 'social-media',
        'photography', 'graphic-design', 'bookkeeping', 'budgeting', 'project-management',
        'event-planning', 'fundraising', 'spreadsheets', 'web-programming', 'database-management',
        'data-entry', 'video-editing', 'it-support', 'coaching-mentoring', 'facilitation',
        'committee-chairing', 'recruitment', 'conflict-resolution',
    ];

    private const PRD_243_CATEGORIES = ['communications', 'business-skills', 'digital-knowledge', 'leadership-skills'];
};
