// The shapes News pages receive (ADR-0040, spec #980). Single-sourced here so the feed, the
// Post page and a Group's Overview share them. Server side: App\Support\Posts\PostPayload,
// App\Support\Posts\PostAudienceOption and App\Support\Posts\FeedFilterOptions.

// One Audience the viewer may post to: All Members, or one Group's Whole Group.
export interface PostAudienceOption {
    // Stable picker value: `all_members` or `group:<id>`.
    key: string;
    audience: 'all_members' | 'group';
    group_id: number | null;
    label: string;
}

export interface PostCard {
    id: number;
    title: string;
    // Sanitised HTML (HtmlSanitizer allowlist), safe to render with SavedHtml.
    body: string;
    audience: 'all_members' | 'group';
    group: { id: number; name: string; label: string; slug: string } | null;
    author: { id: number | null; name: string; photo: string | null };
    created_at: string;
    edited_at: string | null;
    pinned: boolean;
    // UI hints from the PostPolicy; the server enforces every write.
    can: { update: boolean; delete: boolean; pin: boolean };
}

// A Post's headline, for a Group's Overview (PostPayload::summary).
export interface PostSummary {
    id: number;
    title: string;
    author: { name: string };
    created_at: string;
    edited_at: string | null;
}

// One feed filter chip: Everything (`key` null), All Members (`all_members`) or a Group
// (`group:<id>`, the same keys as PostAudienceOption). `href` opens its first page.
export interface FeedFilterOption {
    key: string | null;
    audience: 'all_members' | 'group' | null;
    label: string;
    group_id: number | null;
    href: string;
}

// The active filter. `can_post` (a UI hint) puts New post in its empty state.
export interface FeedFilter extends FeedFilterOption {
    key: string;
    can_post: boolean;
}

// Older / Newer page links, null at either end.
export interface FeedPaging {
    newer: string | null;
    older: string | null;
}
