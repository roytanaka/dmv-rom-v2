<?php

namespace App\Http\Controllers;

use App\Enums\AudienceKey;
use App\Enums\BroadcastKind;
use App\Enums\PostAudience;
use App\Http\Requests\DeletePostRequest;
use App\Http\Requests\PinPostRequest;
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
use App\Support\Posts\PostFeed;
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
    private const PER_PAGE = 20;

    public function __construct(
        private readonly HtmlSanitizer $sanitizer,
        private readonly AudienceResolver $audiences,
        private readonly BroadcastWriter $broadcasts,
    ) {}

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
        $allMembers = $group === null && $request->query('audience') === PostAudience::AllMembers->value;

        // Pinned Posts sit above page one only and never count toward (or repeat in) the pages.
        $posts = PostFeed::query($viewer, $group, $allMembers)
            ->where('pinned', false)
            ->simplePaginate(self::PER_PAGE)
            ->withQueryString();
        $pinned = $posts->onFirstPage() ? PostFeed::pinned($viewer, $group, $allMembers) : [];

        $postable = PostAudiences::postableBy($viewer);
        $filter = match (true) {
            $group !== null => $this->filterOption($request, $group),
            $allMembers => $this->filterOption($request, PostAudience::AllMembers),
            default => null,
        };

        return Inertia::render('news/Index', [
            'pinned' => array_map(fn (Post $post) => PostPayload::card($post, $viewer), $pinned),
            'posts' => collect($posts->items())->map(fn (Post $post) => PostPayload::card($post, $viewer))->all(),
            // The active filter; `can_post` (a UI hint) puts New post in its empty state.
            'filter' => $filter === null ? null : [...$filter, 'can_post' => collect($postable)->contains('key', $filter['key'])],
            'filterOptions' => [
                $this->filterOption($request, null),
                $this->filterOption($request, PostAudience::AllMembers),
                ...array_map(
                    fn (Group $group) => $this->filterOption($request, $group),
                    PostFeed::filterGroups($viewer),
                ),
            ],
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

            if ($request->boolean('pinned')) {
                $post->pin();
            }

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

    /** The body reduced to the Broadcast allowlist; a body with nothing left is refused. */
    private function sanitizedBody(string $body): string
    {
        $clean = $this->sanitizer->sanitize($body);

        if (trim(strip_tags($clean)) === '') {
            throw ValidationException::withMessages(['body' => __('validation.required', ['attribute' => 'body'])]);
        }

        return $clean;
    }

    /**
     * One feed filter: Everything (null), All Members, or a Group. `key` matches the composer's
     * Audience keys (`all_members`, `group:<id>`); `href` opens its first page in this locale.
     *
     * @return array{key: string|null, label: string, group_id: int|null, href: string}
     */
    private function filterOption(Request $request, Group|PostAudience|null $filter): array
    {
        return match (true) {
            $filter instanceof Group => [
                'key' => 'group:'.$filter->id,
                'label' => $filter->name,
                'group_id' => $filter->id,
                'href' => $request->url().'?'.http_build_query(['group' => $filter->slug]),
            ],
            $filter === PostAudience::AllMembers => [
                'key' => PostAudience::AllMembers->value,
                'label' => (string) __('audience.all_members'),
                'group_id' => null,
                'href' => $request->url().'?'.http_build_query(['audience' => PostAudience::AllMembers->value]),
            ],
            default => [
                'key' => null,
                'label' => (string) __('news.filter.everything'),
                'group_id' => null,
                'href' => $request->url(),
            ],
        };
    }
}
