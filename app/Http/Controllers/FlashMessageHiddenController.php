<?php

namespace App\Http\Controllers;

use App\Models\FlashMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The Flash Message pop-up's Don't show again and Undo (#1162, ADR-0043 §5): the reader's own
 * hidden row. Close is the dialog's alone and never reaches the server.
 */
class FlashMessageHiddenController extends Controller
{
    /** Don't show again: the message never pops up for this Member again. */
    public function store(Request $request, FlashMessage $flashMessage): RedirectResponse
    {
        Gate::authorize('hide', $flashMessage);

        $flashMessage->hiddenBy()->syncWithoutDetaching([$request->user()->id => ['created_at' => now()]]);

        return back();
    }

    /** Undo, while the dialog is open. */
    public function destroy(Request $request, FlashMessage $flashMessage): RedirectResponse
    {
        Gate::authorize('hide', $flashMessage);

        $flashMessage->hiddenBy()->detach($request->user()->id);

        return back();
    }
}
