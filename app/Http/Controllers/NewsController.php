<?php

namespace App\Http\Controllers;

use App\Enums\PostAudience;
use App\Http\Requests\DeletePostRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Post;
use App\Support\Mail\HtmlSanitizer;
use App\Support\Posts\PostAudiences;
use App\Support\Posts\PostPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * News: a feed of Posts, each for All Members or one Group's Whole Group (ADR-0040, spec #980).
 * Authority lives in the PostPolicy, enforced in the Form Requests; the page's `can` hints and
 * Audience list are UI hints only.
 */
class NewsController extends Controller
{
    public function __construct(private readonly HtmlSanitizer $sanitizer) {}

    /**
     * The viewer's readable Posts, newest first, and the Audiences they may post to (empty means
     * no New post button).
     */
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        $posts = Post::query()
            ->readableBy($viewer)
            ->with(['author', 'group'])
            ->latest()
            ->latest('id')
            ->get();

        return Inertia::render('news/Index', [
            'posts' => $posts->map(fn (Post $post) => PostPayload::card($post, $viewer))->all(),
            'postableAudiences' => PostAudiences::postableBy($viewer),
        ]);
    }

    /**
     * One Post in full, under the feed's read rules: a Member who may not read it gets 403, even
     * with the link.
     */
    public function show(Request $request, Post $post): Response
    {
        Gate::authorize('view', $post);

        $post->load(['author', 'group']);

        return Inertia::render('news/Show', [
            'post' => PostPayload::card($post, $request->user()),
        ]);
    }

    /**
     * Post to the chosen Audience. The Audience was re-checked in the Form Request; the body is
     * sanitised like a Broadcast body.
     */
    public function store(StorePostRequest $request): RedirectResponse
    {
        $audience = PostAudience::from($request->string('audience')->value());

        Post::create([
            'author_id' => $request->user()->getKey(),
            'audience' => $audience,
            'group_id' => $audience === PostAudience::Group ? $request->group()?->getKey() : null,
            'title' => $request->string('title')->value(),
            'body' => $this->sanitizedBody($request->string('body')->value()),
        ]);

        return back();
    }

    /**
     * Edit a Post's title and body. Editing never re-sends anything and marks the Post edited.
     */
    public function update(UpdatePostRequest $request, Post $post): RedirectResponse
    {
        $post->update([
            'title' => $request->string('title')->value(),
            'body' => $this->sanitizedBody($request->string('body')->value()),
            'edited_at' => now(),
        ]);

        return back();
    }

    public function destroy(DeletePostRequest $request, Post $post): RedirectResponse
    {
        $post->delete();

        return back();
    }

    /** The body reduced to the Broadcast allowlist; a body with nothing left is refused. */
    private function sanitizedBody(string $body): string
    {
        $clean = $this->sanitizer->sanitize($body);

        if (trim(strip_tags($clean)) === '') {
            throw ValidationException::withMessages(['body' => __('validation.required', ['attribute' => 'body'])]);
        }

        return $clean;
    }
}
