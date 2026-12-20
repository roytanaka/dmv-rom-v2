<?php

use App\Models\Member;
use App\Models\Skill;
use App\Models\SkillCategory;

/*
 * The Skills catalogue is Legacy's own (#1221), loaded by a migration so a production database
 * (migrations only, never seeded) has it: Legacy's 30 active skills in its 8 active categories,
 * under Legacy's codes, categories in Legacy's order.
 */

it('holds Legacy\'s skills in Legacy\'s categories with migrations alone', function () {
    expect(SkillCategory::active()->pluck('name')->all())->toBe([
        'Communications', 'Business Skills', 'Human Resource Management', 'Customer Relations',
        'Organizational Skills', 'Professional Skills', 'Digital Knowledge', 'Leadership Skills',
    ])
        ->and(Skill::active()->count())->toBe(30)
        ->and(Skill::count())->toBe(30)
        ->and(SkillCategory::catalog()->every(fn (array $category) => $category['skills']->isNotEmpty()))->toBeTrue();

    $writing = Skill::where('code', 'WRED')->sole();

    expect($writing->name)->toBe('Writing and Editing')
        ->and($writing->category->code)->toBe('COMM')
        ->and(Skill::whereIn('code', ['EXEC', 'MORE', 'CONS'])->exists())->toBeFalse();
});

it('lets a Member select skills straight from the catalogue', function () {
    $member = Member::factory()->create();
    $chosen = Skill::query()->active()->take(3)->pluck('id');

    $member->skills()->sync($chosen);

    expect($member->fresh()->skills->pluck('id')->sort()->values())
        ->toEqual($chosen->sort()->values());
});
