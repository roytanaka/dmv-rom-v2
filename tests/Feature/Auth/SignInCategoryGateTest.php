<?php

use App\Enums\Category;
use App\Enums\CategoryGroup;
use App\Models\Member;
use App\Personas\Persona;
use App\Personas\PersonaCatalogue;

/*
 * Whoever can sign in to the Legacy app can sign in to v2 (ADR-0035 §7, amended 2026-12-19, #1117; #1179):
 * every Category except Resigned, Withdrawn and Deceased. Those three fail exactly as a wrong
 * password does, so the form leaks nothing.
 */

/** @return list<Category> */
function categoriesThatCannotSignIn(): array
{
    return [Category::Resigned, Category::Withdrawn, Category::Deceased];
}

/** @return list<Category> */
function categoriesThatCanSignIn(): array
{
    return array_values(array_filter(Category::cases(), fn (Category $category) => ! in_array($category, categoriesThatCannotSignIn(), true)));
}

it('lets a Member of the Current, Admin, Security or Non-member group sign in', function (Category $category) {
    $member = Member::factory()->create(['category' => $category]);

    $this->post(route('login'), ['email' => $member->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($member);
})->with(fn () => categoriesThatCanSignIn());

it('fails a Resigned, Withdrawn or Deceased Member like a wrong password', function (Category $category) {
    $member = Member::factory()->create(['category' => $category]);

    $this->post(route('login'), ['email' => $member->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
})->with(fn () => categoriesThatCannotSignIn());

it('covers every Category group but Resigned and Deceased', function () {
    $groups = array_unique(array_map(fn (Category $category) => $category->group(), categoriesThatCanSignIn()), SORT_REGULAR);

    expect($groups)->toEqualCanonicalizing([CategoryGroup::Current, CategoryGroup::Admin, CategoryGroup::Security, CategoryGroup::NonMember]);
});

it('keeps the support operator and the super-tier personas in the Current group', function () {
    $personas = array_filter(PersonaCatalogue::all(), fn (Persona $persona) => $persona->operator || $persona->superTier);

    expect($personas)->not->toBeEmpty();

    foreach ($personas as $persona) {
        expect($persona->category->group())->toBe(CategoryGroup::Current);
    }
});

it('lets a super-tier Member and a support operator sign in', function () {
    $president = Member::factory()->create();
    $president->forceFill(['super_tier' => true])->save();
    $operator = Member::factory()->create();
    $operator->forceFill(['support_operator' => true])->save();

    foreach ([$president, $operator] as $member) {
        $this->post(route('login'), ['email' => $member->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($member);
        auth()->logout();
    }
});

it('lands a Donor who signs in on the Calendar and keeps them there', function () {
    $member = Member::factory()->category(Category::Donor)->create();

    $this->followingRedirects()
        ->post(route('login'), ['email' => $member->email, 'password' => 'password'])
        ->assertOk();

    $this->assertAuthenticatedAs($member);
    $this->get('/calendar')->assertOk();
});
