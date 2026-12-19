<?php

namespace Tests\Feature;

use App\Console\Commands\DrainDeliveries;
use App\Enums\DeliveryState;
use App\Enums\StewardshipFunction;
use App\Models\Delivery;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MailStatusTest extends TestCase
{
    use RefreshDatabase;

    /** A member holding the Records stewardship — member-admin authority, but not super-tier. */
    private function recordsMember(): Member
    {
        $records = Group::factory()->create();
        $records->stewardships()->create(['function' => StewardshipFunction::MemberAdmin]);

        $member = Member::factory()->create();
        GroupMember::factory()->create(['group_id' => $records->id, 'member_id' => $member->id]);

        return $member;
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/officer/site-status')->assertRedirect('/login');
    }

    public function test_super_tier_sees_the_mail_status_page()
    {
        $this->actingAs(Member::factory()->superTier()->create());

        $this->get('/officer/site-status')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MailStatus'));
    }

    public function test_the_old_mail_status_address_is_gone()
    {
        // Site status took the page over (#1168); the old address has no redirect.
        $this->actingAs(Member::factory()->superTier()->create());

        $this->get('/mail-status')->assertNotFound();
    }

    public function test_the_page_carries_the_site_status_tabs_the_viewer_may_open()
    {
        $this->actingAs(Member::factory()->superTier()->create());

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page
                ->where('siteStatusTabs', [
                    ['href' => '/officer/site-status', 'labelKey' => 'site_status.tab.mail'],
                    ['href' => '/officer/site-status/help', 'labelKey' => 'site_status.tab.help'],
                    ['href' => '/officer/site-status/downloads', 'labelKey' => 'site_status.tab.downloads'],
                ]));
    }

    public function test_a_viewer_who_cannot_see_mail_lands_on_their_first_visible_tab()
    {
        // A future viewer granted only the Help ledger's ability: the bare address sends them
        // to that tab rather than refusing them (#1167 story 16).
        Gate::define('view-help-ledger', fn () => true);
        $this->actingAs(Member::factory()->create());

        $this->get('/officer/site-status')->assertRedirect('/officer/site-status/help');
    }

    public function test_the_french_address_shows_the_mail_page_with_french_tab_hrefs()
    {
        $member = Member::factory()->superTier()->create();

        $this->withLocaleRoutes('fr', function () use ($member) {
            $this->actingAs($member)
                ->get('/fr/officier/etat-du-site')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('MailStatus')
                    ->where('siteStatusTabs.0.href', '/fr/officier/etat-du-site'));
        });
    }

    public function test_the_language_switcher_links_each_address_to_its_twin()
    {
        // #1168: switching language on a Site status tab stays on that tab.
        $member = Member::factory()->superTier()->create();

        $this->actingAs($member)
            ->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page
                ->where('localeSwitcher.options.0', ['code' => 'en', 'label' => 'English', 'url' => null])
                ->where('localeSwitcher.options.1', ['code' => 'fr', 'label' => 'Français', 'url' => url('/fr/officier/etat-du-site')]));

        $this->withLocaleRoutes('fr', function () use ($member) {
            $this->actingAs($member)
                ->get('/fr/officier/etat-du-site')
                ->assertInertia(fn (Assert $page) => $page
                    ->where('localeSwitcher.options.0', ['code' => 'en', 'label' => 'English', 'url' => url('/officer/site-status')])
                    ->where('localeSwitcher.options.1', ['code' => 'fr', 'label' => 'Français', 'url' => null]));
        });
    }

    public function test_the_french_address_refuses_an_ordinary_member()
    {
        $member = Member::factory()->create();

        $this->withLocaleRoutes('fr', function () use ($member) {
            $this->actingAs($member)->get('/fr/officier/etat-du-site')->assertForbidden();
        });
    }

    public function test_a_records_member_without_super_tier_is_forbidden()
    {
        // Member-administration authority (Records) buys nothing here: the gate returns
        // false and only the super-tier short-circuit grants it (ADR-0024 §10).
        $records = $this->recordsMember();
        $this->assertTrue($records->hasMemberAdminAuthority());

        $this->actingAs($records);
        $this->get('/officer/site-status')->assertForbidden();
    }

    public function test_the_four_values_reflect_the_cache_keys_and_delivery_rows()
    {
        $this->actingAs(Member::factory()->superTier()->create());

        $ran = now()->subMinutes(2);
        $errorAt = now()->subMinutes(5);
        $sentAt = now()->subMinutes(3);

        Cache::forever(DrainDeliveries::SCHEDULER_LAST_RAN, $ran);
        Cache::forever(DrainDeliveries::LAST_CONNECTION_ERROR, ['message' => 'Connection refused', 'at' => $errorAt]);

        // Two sent rows: the newest is "mail last sent"; an older one must not win.
        Delivery::factory()->sent($sentAt->copy()->subHour())->create();
        Delivery::factory()->sent($sentAt)->create();
        // Two pending rows the queue is holding.
        Delivery::factory()->count(2)->create(['state' => DeliveryState::Pending]);

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page
                ->component('MailStatus')
                ->where('schedulerLastRan', $ran->toIso8601String())
                ->where('mailLastSent', $sentAt->toIso8601String())
                ->where('lastConnectionError.message', 'Connection refused')
                ->where('lastConnectionError.at', $errorAt->toIso8601String())
                ->where('pendingCount', 2));
    }

    public function test_dead_warns_when_the_scheduler_key_is_missing()
    {
        $this->actingAs(Member::factory()->superTier()->create());

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page->where('warnings.dead', true));
    }

    public function test_dead_warns_when_the_scheduler_key_is_stale()
    {
        $this->actingAs(Member::factory()->superTier()->create());
        Cache::forever(DrainDeliveries::SCHEDULER_LAST_RAN, now()->subMinutes(11));

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page->where('warnings.dead', true));
    }

    public function test_dead_is_quiet_when_the_scheduler_ran_recently()
    {
        $this->actingAs(Member::factory()->superTier()->create());
        Cache::forever(DrainDeliveries::SCHEDULER_LAST_RAN, now()->subMinutes(1));

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page->where('warnings.dead', false));
    }

    public function test_cannot_send_warns_when_the_error_is_newer_than_the_last_send()
    {
        $this->actingAs(Member::factory()->superTier()->create());

        Delivery::factory()->sent(now()->subMinutes(10))->create();
        Cache::forever(DrainDeliveries::LAST_CONNECTION_ERROR, ['message' => 'nope', 'at' => now()->subMinutes(2)]);

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page->where('warnings.cannotSend', true));
    }

    public function test_cannot_send_is_quiet_when_a_send_followed_the_error()
    {
        $this->actingAs(Member::factory()->superTier()->create());

        Cache::forever(DrainDeliveries::LAST_CONNECTION_ERROR, ['message' => 'nope', 'at' => now()->subMinutes(10)]);
        Delivery::factory()->sent(now()->subMinutes(2))->create();

        $this->get('/officer/site-status')
            ->assertInertia(fn (Assert $page) => $page->where('warnings.cannotSend', false));
    }
}
