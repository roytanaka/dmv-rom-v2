<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteFavouriteRequest;
use App\Http\Requests\LikeFavouriteRequest;
use App\Http\Requests\StoreFavouriteRequest;
use App\Http\Requests\UpdateFavouriteRequest;
use App\Models\Favourite;
use App\Models\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Favourites on the Objects tab (#1062, ADR-0039 §8): post, like, change and remove. Every
 * mutation is authorized in its Form Request through the FavouritePolicy; legacy checked nothing on
 * the server (§11).
 */
class FavouriteController extends Controller
{
    /**
     * Post a Favourite with the poster's own like, as legacy did.
     */
    public function store(StoreFavouriteRequest $request, Group $group): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $favourite = Favourite::create([...$request->validated(), 'member_id' => $request->user()->id]);
            $favourite->likers()->attach($request->user()->id);
        });

        return back();
    }

    /**
     * Change the note.
     */
    public function update(UpdateFavouriteRequest $request, Favourite $favourite): RedirectResponse
    {
        $favourite->update($request->validated());

        return back();
    }

    /**
     * Like it, once. There is no unlike.
     */
    public function like(LikeFavouriteRequest $request, Favourite $favourite): RedirectResponse
    {
        $favourite->likers()->attach($request->user()->id);

        return back();
    }

    /**
     * Remove it; its likes go with it.
     */
    public function destroy(DeleteFavouriteRequest $request, Favourite $favourite): RedirectResponse
    {
        $favourite->delete();

        return back();
    }
}
