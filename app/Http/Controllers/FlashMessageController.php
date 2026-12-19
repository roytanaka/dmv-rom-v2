<?php

namespace App\Http\Controllers;

use App\Enums\PostAudience;
use App\Http\Requests\StoreFlashMessageRequest;
use App\Http\Requests\UpdateFlashMessageRequest;
use App\Models\FlashMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Communications › Flash Messages (#1161, ADR-0043 §3–§4): write, edit and End now. Behind the
 * `communications` flag like the page; each write re-asks the FlashMessagePolicy.
 */
class FlashMessageController extends Controller
{
    public function store(StoreFlashMessageRequest $request): RedirectResponse
    {
        $audience = PostAudience::from($request->string('audience')->value());

        FlashMessage::create([
            'author_id' => $request->user()->id,
            'audience' => $audience,
            'group_id' => $audience === PostAudience::Group ? $request->group()?->id : null,
            'body' => $request->sanitizedBody(),
            'ends_on' => $request->string('ends_on')->value(),
        ]);

        return back();
    }

    /** Fix the words or move the end date. Hidden rows stay, so nobody who hid it sees it again. */
    public function update(UpdateFlashMessageRequest $request, FlashMessage $flashMessage): RedirectResponse
    {
        $flashMessage->update([
            'body' => $request->sanitizedBody(),
            'ends_on' => $request->string('ends_on')->value(),
        ]);

        return back();
    }

    /** End now: take it down before its end date. */
    public function end(FlashMessage $flashMessage): RedirectResponse
    {
        Gate::authorize('end', $flashMessage);

        if ($flashMessage->ended_at === null) {
            $flashMessage->update(['ended_at' => now()]);
        }

        return back();
    }
}
