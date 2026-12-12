<?php

namespace App\Http\Controllers;

use App\Enums\AudienceKey;
use App\Enums\BroadcastKind;
use App\Enums\PostAudience;
use App\Http\Requests\DeletePostRequest;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Models\Group;
use App\Models\Member;
use App\Models\Post;
use App\Support\Audiences\AudienceContext;
use App\Support\Audiences\AudienceResolver;
use App\Support\Mail\BroadcastWriter;
use App\Support\Mail\HtmlSanitizer;
use App\Support\Posts\PostAudiences;
use App\Support\Posts\PostPayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly AudienceResolver $audiences,
        private readonly BroadcastWriter $broadcasts,
    ) {}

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
     * sanitised like a Broadcast body. With "Also email it" ticked, the same transaction queues a
     * normal Broadcast to the matching Audience (#983).
     */
    public function store(StorePostRequest $request): RedirectResponse
    {
        $audience = PostAudience::from($request->string('audience')->value());
        $author = $request->user();
        $group = $audience === PostAudience::Group ? $request->group() : null;
        $body = $this->sanitizedBody($request->string('body')->value());

        DB::transaction(function () use ($request, $audience, $author, $group, $body): void {
            $post = Post::create([
                'author_id' => $author->getKey(),
                'audience' => $audience,
                'group_id' => $group?->getKey(),
                'title' => $request->string('title')->value(),
                'body' => $body,
            ]);

            if ($request->boolean('email')) {
                $this->emailPost($post, $author, $group);
            }
        });

        return back();
    }

    /**
     * "Also email it" (#983, ADR-0040): the Post as a normal Broadcast from its author, through
     * the Broadcast pipeline: All Members for an All Members Post, the Group's Whole Group for a
     * Group Post, resolved under the picker rule and the no-email skip, then queued for the
     * throttled Drain with the sender's copy. The Broadcast links to the Post, and the mail links
     * to the Post page.
     */
    private function emailPost(Post $post, Member $author, ?Group $group): void
    {
        [$context, $key] = $group === null
            ? [AudienceContext::directory(), AudienceKey::AllMembers]
            : [AudienceContext::group($group), AudienceKey::WholeGroup];

        $this->broadcasts->write([
            'kind' => BroadcastKind::Broadcast,
            'group_id' => $group?->getKey(),
            'post_id' => $post->getKey(),
            'audience_key' => $key->value,
            'subject' => $post->title,
            'body' => $post->body,
            'attachments' => [],
        ], $this->audiences->resolve($author, $context, $key), $author);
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
