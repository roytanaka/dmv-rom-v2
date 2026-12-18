<?php

namespace App\Http\Controllers;

use App\Enums\AudienceKey;
use App\Http\Requests\SendCommunicationRequest;
use App\Support\Communications\CommunicationAudiences;
use App\Support\Communications\CommunicationSender;
use App\Support\Communications\FlashMessageSection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Officer Tools › Communications (#1160, spec #1158, ADR-0043): the one page an org-wide sender
 * speaks to the whole DMV from. Behind the `communications` Feature flag (the route 404s while it
 * is off) and the `enter-communications` gate (an org-wide sender or the super-tier).
 */
class CommunicationsController extends Controller
{
    public function show(Request $request, CommunicationAudiences $audiences, FlashMessageSection $flash): Response
    {
        Gate::authorize('enter-communications');

        return Inertia::render('officer/Communications', [
            'audiences' => $audiences->for($request->user()),
            'sent' => $request->session()->get('communicationsSent'),
            // Flash Messages (#1161, ADR-0043 §4).
            'flash' => $flash->for($request->user()),
        ]);
    }

    /**
     * Post or email (ADR-0043 §2): send one message, then come back to the page, which reads
     * what was sent once.
     */
    public function store(SendCommunicationRequest $request, CommunicationSender $sender): RedirectResponse
    {
        $sent = $sender->send(
            $request->user(),
            AudienceKey::from($request->string('audience')->value()),
            $request->filled('parameter') ? $request->string('parameter')->value() : null,
            $request->boolean('news'),
            $request->boolean('email'),
            $request->string('subject')->value(),
            $request->sanitizedBody(),
            $request->attachmentFiles(),
        );

        return back()->with('communicationsSent', $sent);
    }
}
