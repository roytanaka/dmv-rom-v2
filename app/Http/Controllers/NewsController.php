<?php

namespace App\Http\Controllers;

use App\Enums\PostAudience;
use App\Http\Requests\DeletePostRequest;
use App\Http\Requests\PinPostRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Group;
use App\Models\Post;
use App\Support\Posts\FeedFilterOptions;
use App\Support\Posts\PostAudiences;
use App\Support\Posts\PostEmail;
use App\Support\Posts\PostFeed;
use App\Support\Posts\PostPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * News: a feed of Posts, each for All Members or one Group's Whole Group (ADR-0040, spec #980).
 * Authority lives in the PostPolicy, enforced in the Form Requests; the page's `can` hints and
 * Audience list are UI hints only.
 */
class NewsController extends Controller
{
    private const PER_PAGE = 20;

    /**
     * One page of the viewer's readable Posts, newest first, narrowed by the URL's filter
     * (`?audience=all_members` or `?group=<slug>`); the filter chips; the Older / Newer links;
     * and the Audiences they may post to (empty means no New post button).
     */
    public function index(Request $request): Response
    {
        $viewer = $request->user();
        $group = $request->filled('group')
            ? Group::query()->where('slug', $request->string('group')->value())->firstOrFail()
            : null;
        $filter = $group ?? ($request->query('audience') === PostAudience::AllMembers->value ? PostAudience::AllMembers : null);

        // Pinned Posts sit above page one only and never count toward (or repeat in) the pages.
        $posts = PostFeed::query($viewer, $filter)
            ->where('pinned', false)
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();
        $pinned = $posts->onFirstPage() ? PostFeed::pinned($viewer, $filter) : [];

        $postable = PostAudiences::postableBy($viewer);
        $active = $filter === null ? null : FeedFilterOptions::option($filter, $request->url());

        return Inertia::render('news/Index', [
            'pinned' => array_map(fn (Post $post) => PostPayload::card($post, $viewer), $pinned),
            'posts' => collect($posts->items())->map(fn (Post $post) => PostPayload::card($post, $viewer))->all(),
            // The active filter; `can_post` (a UI hint) puts New post in its empty state.
            'filter' => $active === null ? null : [...$active, 'can_post' => collect($postable)->contains('key', $active['key'])],
            'filterOptions' => FeedFilterOptions::for($viewer, $request->url()),
            'paging' => ['newer' => $posts->previousPageUrl(), 'older' => $posts->nextPageUrl()],
            'postableAudiences' => $postable,
        ]);
    }

    /**
     * One Post in full, under the feed's read rules: a Member who may not read it gets 403, even
     * with the link.
     */
    public function show(Request $request, Post $post): Response
    {
        Gate::authorize('view', $post);

        $post->load(['author', 'group.parent']);

        return Inertia::render('news/Show', [
            'post' => PostPayload::card($post, $request->user()),
        ]);
    }

    /**
     * Post to the chosen Audience. The Audience was re-checked, and the body sanitised like a
     * Broadcast body, in the Form Request. With "Also email it" ticked, the same transaction queues a
     * normal Broadcast to the matching Audience (#983).
     */
    public function store(StorePostRequest $request, PostEmail $email): RedirectResponse
    {
        $audience = PostAudience::from($request->string('audience')->value());
        $author = $request->user();
        $group = $audience === PostAudience::Group ? $request->group() : null;

        DB::transaction(function () use ($request, $email, $audience, $author, $group): void {
            $post = Post::create([
                'author_id' => $author->getKey(),
                'audience' => $audience,
                'group_id' => $group?->getKey(),
                'title' => $request->string('title')->value(),
                'body' => $request->sanitizedBody(),
            ]);
            $post->setRelation('group', $group);

            if ($request->boolean('pinned')) {
                $post->pin();
            }

            if ($request->boolean('email')) {
                $email->send($post, $author);
            }
        });

        return back();
    }

    /**
     * Edit a Post's title and body. Editing never re-sends anything and marks the Post edited.
     */
    public function update(UpdatePostRequest $request, Post $post): RedirectResponse
    {
        $post->update([
            'title' => $request->string('title')->value(),
            'body' => $request->sanitizedBody(),
            'edited_at' => now(),
        ]);

        return back();
    }

    public function destroy(DeletePostRequest $request, Post $post): RedirectResponse
    {
        $post->delete();

        return back();
    }

    /**
     * Pin a Post (replacing its Audience's previous pin) or unpin it.
     */
    public function pin(PinPostRequest $request, Post $post): RedirectResponse
    {
        if ($request->boolean('pinned')) {
            $post->pin();
        } else {
            $post->update(['pinned' => false]);
        }

        return back();
    }
}
