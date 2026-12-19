<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

// The `routeSegments` shared prop carries a per-locale URI-segment translation table
// (derived from lang/{locale}/routes.php) so the frontend can keep English-canonical
// nav hrefs in the active locale rather than reverting to English on navigation
// (ADR-0008). English is canonical at the root, so it has no entry.
class LocaleRouteSegmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_segments_translate_structural_words_for_french(): void
    {
        $this->actingAs(Member::factory()->create());

        $this->get('/dashboard')->assertInertia(
            fn (Assert $page) => $page
                // No entry for the default locale — English is canonical at the root.
                ->missing('routeSegments.en')
                // Single-word structural segments.
                ->where('routeSegments.fr.dashboard', 'tableau-de-bord')
                ->where('routeSegments.fr.groups', 'groupes')
                ->where('routeSegments.fr.calendar', 'calendrier')
                // Renew (#196) localises via this table: /renew → /fr/renouveler.
                ->where('routeSegments.fr.renew', 'renouveler')
                // Multi-segment officer routes translate each differing word.
                ->where('routeSegments.fr.officer', 'officier')
                ->where('routeSegments.fr.members', 'membres')
                ->where('routeSegments.fr.reports', 'rapports')
                // The Group Settings tab (#604, ADR-0027 §1) links to /groups/{slug}/settings,
                // so its French twin rides the same word as Account settings.
                ->where('routeSegments.fr.settings', 'parametres')
                // DMV Settings' Stewardships section (#841, ADR-0036 §3):
                // /officer/settings/stewardships → /fr/officier/parametres/intendances.
                ->where('routeSegments.fr.stewardships', 'intendances')
                // Site status (#1168): /officer/site-status → /fr/officier/etat-du-site.
                ->where('routeSegments.fr.site-status', 'etat-du-site')
                // Its Help ledger tab (#1169): /officer/site-status/help → /fr/officier/etat-du-site/aide.
                ->where('routeSegments.fr.help', 'aide')
                // The Download log tab (#1170): …/site-status/downloads → …/etat-du-site/telechargements.
                ->where('routeSegments.fr.downloads', 'telechargements')
                // Site status › Flags (#1171): /officer/site-status/flags → …/etat-du-site/indicateurs.
                ->where('routeSegments.fr.flags', 'indicateurs')
        );
    }

    public function test_route_segments_omit_unchanged_words(): void
    {
        $this->actingAs(Member::factory()->create());

        // 'documents' is identical in both locales, so it is not recorded — the
        // frontend passes unknown segments through verbatim.
        $this->get('/dashboard')->assertInertia(
            fn (Assert $page) => $page->missing('routeSegments.fr.documents')
        );
    }
}
