<?php

namespace App\Providers;

use App\Models\Group;
use App\Models\Member;
use App\Support\Authorization\GroupWrites;
use App\Support\SiteStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Pennant\Feature;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Mcamara\LaravelLocalization\Traits\LoadsTranslatedCachedRoutes;

class AppServiceProvider extends ServiceProvider
{
    // Locale-aware route caching (ADR-0008). The localized routes are incompatible
    // with Laravel's stock `route:cache`; this loads the per-locale cache files
    // produced by `php artisan route:trans:cache` (use that instead of route:cache).
    use LoadsTranslatedCachedRoutes;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RouteServiceProvider::loadCachedRoutesUsing(fn () => $this->loadCachedRoutes());

        // Feature flags (ADR-0042 §10): Pennant defines every flag class in app/Features. A
        // route behind a flag that is off for the Member answers 404, as if it did not exist,
        // not Pennant's default 400. Authorization still runs behind it; a flag never grants.
        Feature::discover();
        EnsureFeaturesAreActive::whenInactive(fn () => abort(404));

        // Every v2 password (ADR-0035 §7): at least 8 characters and nothing else, on Set password,
        // reset and Account settings. No composition rules and no breach-list check (removed in
        // #1277: it refused almost every password Members tried). Pages read the minimum from here
        // for their length hint.
        Password::defaults(fn () => Password::min(8));

        // Strict-model mode everywhere but production (#153, ADR-0017 §1). Silently
        // dropped mass-assignment — the exact vector that could flip `super_tier` —
        // now throws instead of passing quietly, as do lazy loads (N+1) and reads of
        // attributes that were never loaded. On in development and the test suite so
        // these surface before they ship; off in production so a missed case degrades
        // rather than 500s for a volunteer.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Two rules run ahead of every gate and policy, in this order:
        //
        // 1. Inactive Groups are read-only (#839, ADR-0036 §2). A write ability whose subject
        //    belongs to an archived or expired time-boxed Group is refused with `false` — the
        //    one `false` this closure returns. It sits ahead of the super-tier grant on purpose:
        //    a policy can never deny the super-tier, so the only place that binds every actor
        //    is here. GroupWrites holds the write-ability list and the subject → Group map.
        // 2. Super-tier — the one org-wide grant (ADR-0017 §1): `true` grants everything,
        //    `null` falls through to the normal check, so org-wide authority lives in exactly
        //    one place and is never re-checked inside a policy.
        Gate::before(function (Member $member, string $ability, array $arguments) {
            if (GroupWrites::refuses($ability, $arguments)) {
                return false;
            }

            return $member->isAllDmv() ? true : null;
        });

        // Coarse, app-wide ability for chrome/nav (ADR-0017 §9): may this member
        // reach member administration at all? Held via the Records stewardship
        // (ADR-0011); super-tier passes through the Gate::before above. Shared as
        // `auth.can.administerMembers`; fine-grained per-record checks use the
        // MemberPolicy. `can` is a UI hint — the server still enforces every action.
        Gate::define('administer-members', fn (Member $member) => $member->hasMemberAdminAuthority());

        // Coarse, app-wide ability for intake (ADR-0038 §2): may this member run Applicants at
        // all? Held via the `applicants` stewardship (Membership today); super-tier passes through
        // the Gate::before above. Per-Applicant reach (mentor edits, Chair edits all, any Chair
        // reads) belongs to the Applicant policy.
        Gate::define('administer-applicants', fn (Member $member) => $member->hasApplicantAuthority());

        // Granting or revoking super-tier is reserved to super-tier itself (ADR-0017
        // §1): the only org-wide grant administers its own membership. The Gate::before
        // above short-circuits `true` for a super-tier actor, so this definition only
        // ever runs for everyone else — and denies them. Records stewardship or any
        // Group officer role buys nothing here.
        Gate::define('manage-super-tier', fn (Member $member) => false);

        // The Mail status page (ADR-0024 §10) is super-tier only. Like `manage-super-tier`
        // above, the definition denies everyone — the Gate::before short-circuit is the only
        // grant, so Records stewardship or any Group role buys nothing. The controller
        // authorizes it, and the Site status tab strip reads it (App\Support\SiteStatus).
        Gate::define('view-mail-status', fn (Member $member) => false);

        // The Help ledger (ADR-0025 §9), the Site status Help ledger tab (#1169), is super-tier
        // only, exactly like `view-mail-status` above. The definition denies everyone — only the
        // Gate::before short-circuit grants it, so no Group role or stewardship reaches the
        // ledger. The controller authorizes it, and the tab strip reads it (App\Support\SiteStatus).
        Gate::define('view-help-ledger', fn (Member $member) => false);

        // The Flag status page, Site status › Flags (#1086, #1171, ADR-0042 §10), is super-tier
        // only, exactly like the two status pages above: only the Gate::before short-circuit
        // grants it. `view-site-status` counts it only while its Feature flag is on.
        Gate::define('view-flag-status', fn (Member $member) => false);

        // The Document download log (#754, ADR-0030) is super-tier only, like the two status
        // pages above: a Group's Librarian or Chair never reads members' download history. Only
        // the Gate::before short-circuit grants it. The controller authorizes it, and the Site
        // status tab strip reads it (App\Support\SiteStatus).
        Gate::define('view-document-downloads', fn (Member $member) => false);

        // The Site status row (#1167, ADR-0027 §4) passes when any of its tabs is visible to the
        // Member: each tab's own ability, and its Feature flag where it has one. The tab list
        // lives in App\Support\SiteStatus, so adding a tab there widens this ability too. All
        // the tab abilities are super-tier only today, so no one's access widens.
        Gate::define('view-site-status', fn (Member $member) => SiteStatus::visibleTo($member));

        // DMV Settings (#841, ADR-0036 §1, §3) — the org's Group structure and Stewardships —
        // is super-tier only, like the pages above. The definition denies everyone; only the
        // Gate::before short-circuit grants it. Deliberately Group-less: an archived Group's
        // structure form must still open (ADR-0036 §2 binds Group-scoped writes, not this).
        // The controller and the rail item gate on it.
        Gate::define('administer-groups', fn (Member $member) => false);

        // Parent officers in DMV Settings (ADR-0036 §11, PRD #881). A Group's Secretary or Chair
        // administers the structure of every Group below theirs; `administer-groups` above stays
        // the super-tier's whole-org authority (Stewardships, the full tree, every field). The
        // super-tier passes all three through Gate::before. None of these names is in
        // GroupWrites::WRITE_ABILITIES, so an archived subject never trips the inactive-Group
        // rule: a parent officer can still open and unarchive an archived sub-group.
        //
        // Only active Groups confer this authority: an archived or ended Group's officers lose it.
        //
        // Entering DMV Settings at all: the Member administers some active Group (root,
        // Containers aside). One exists query, as the rail asks on every request.
        Gate::define('enter-dmv-settings', fn (Member $member) => $member->administersAnyGroup());
        // Entering Officer Tools › Communications (ADR-0043 §1): an org-wide sender; the
        // super-tier passes through Gate::before. The rail row and the page both ask it.
        Gate::define('enter-communications', fn (Member $member) => $member->isOrgWideSender());
        // Creating a sub-group under $parent: their own Group or one below it, never a Container.
        Gate::define('create-sub-group', fn (Member $member, Group $parent) => $parent->isStructurallyEditable()
            && $member->administersOrOversees($parent));
        // Opening, renaming, moving, archiving or unarchiving $group: the Member administers one
        // of its active strict ancestors. Never their own Group, the root or a Container.
        Gate::define('restructure-group', fn (Member $member, Group $group) => $group->isStructurallyEditable()
            && $member->administersAncestorOf($group));
    }
}
