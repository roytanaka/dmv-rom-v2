<?php

use App\Actions\ChangeCategory;
use App\Actions\RemovePersonalData;
use App\Enums\Category;
use App\Models\Member;
use App\Models\SignIn;
use App\Support\OrgTime;
use Illuminate\Support\Facades\Auth;

/*
 * Access closes when a Member moves to a Category that cannot sign in — Resigned, Withdrawn or
 * Deceased (ADR-0035 §7, amended 2026-12-19, #1117; #1179). Sign-in already refuses them; this covers a
 * session already open and a Remember me cookie. Their next request signs them out and sends them
 * to sign-in. A move between two Categories that can sign in leaves them signed in.
 */

function currentSessionRecaller(Member $member): string
{
    $member->refresh();

    return $member->id.'|'.$member->getRememberToken().'|'.$member->getAuthPassword();
}

/** @return list<Category> */
function departingCategories(): array
{
    return [Category::Resigned, Category::Withdrawn, Category::Deceased];
}

/** @return list<Category> */
function stayingCategories(): array
{
    return array_values(array_filter(Category::cases(), fn (Category $category) => ! in_array($category, departingCategories(), true)));
}

it('signs a Member out on the next request once they move to a Category that cannot sign in', function (Category $category) {
    $member = Member::factory()->create(['category' => Category::Active]);
    $this->actingAs($member)->get('/settings/profile')->assertOk();

    $member->forceFill(['category' => $category])->save();

    $this->get('/settings/profile')->assertRedirect(route('login'));
    $this->assertGuest();
})->with(fn () => departingCategories());

it('keeps a Member signed in in any Category that can sign in', function (Category $category) {
    $member = Member::factory()->create(['category' => $category]);

    $this->actingAs($member)->get('/settings/profile')->assertOk();
    $this->assertAuthenticatedAs($member);
})->with(fn () => stayingCategories());

it('keeps a Member signed in when they move from Active to Donor', function () {
    $member = Member::factory()->create(['category' => Category::Active]);
    $this->actingAs($member)->get('/settings/profile')->assertOk();

    app(ChangeCategory::class)->change($member, Category::Donor, OrgTime::now());

    $this->get('/settings/profile')->assertOk();
    $this->assertAuthenticatedAs($member);
});

it('no longer signs a departed Member in from a Remember me cookie', function (Category $category) {
    $member = Member::factory()->create(['category' => Category::Active]);
    $member->forceFill(['remember_token' => 'remembered-token'])->save();
    $recaller = currentSessionRecaller($member);

    $member->forceFill(['category' => $category])->save();

    $this->withCookie(Auth::guard('web')->getRecallerName(), $recaller)
        ->get('/dashboard')
        ->assertRedirect(route('login'));
    $this->assertGuest();
    expect(SignIn::count())->toBe(0);
})->with(fn () => departingCategories());

it('cycles the remember token when the Category moves to one that cannot sign in', function (Category $from, Category $to) {
    $member = Member::factory()->create(['category' => $from]);
    $member->forceFill(['remember_token' => 'remembered-token'])->save();

    app(ChangeCategory::class)->change($member, $to, OrgTime::now());

    expect($member->fresh()->remember_token)->not->toBe('remembered-token');
})->with([
    'Active to Resigned' => [Category::Active, Category::Resigned],
    'Active to Withdrawn' => [Category::Active, Category::Withdrawn],
    'Donor to Deceased' => [Category::Donor, Category::Deceased],
    'Admin to Resigned' => [Category::Admin, Category::Resigned],
]);

it('keeps the remember token on a move between two Categories that can sign in', function (Category $from, Category $to) {
    $member = Member::factory()->create(['category' => $from]);
    $member->forceFill(['remember_token' => 'remembered-token'])->save();

    app(ChangeCategory::class)->change($member, $to, OrgTime::now());

    expect($member->fresh()->remember_token)->toBe('remembered-token');
})->with([
    'Active to LOA' => [Category::Active, Category::Loa],
    'Active to Donor' => [Category::Active, Category::Donor],
    'Security to Admin' => [Category::Security, Category::Admin],
]);

it('cycles the remember token when personal data is removed', function () {
    $admin = Member::factory()->create();
    $member = Member::factory()->create(['category' => Category::Resigned]);
    $member->forceFill(['remember_token' => 'remembered-token', 'status_date' => '2015-01-01'])->save();

    app(RemovePersonalData::class)->run(2019, $admin);

    expect($member->fresh()->remember_token)->not->toBe('remembered-token');
});
