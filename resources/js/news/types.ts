// The shapes News pages receive (ADR-0040, spec #980). Single-sourced here so the feed, the
// Post page and a Group's Overview share them. Server side: App\Support\Posts\PostPayload and
// App\Support\Posts\PostAudiences.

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
    // Sanitised HTML (HtmlSanitizer allowlist), safe to render with v-html.
    body: string;
    audience: 'all_members' | 'group';
    group: { id: number; name: string; slug: string } | null;
    author: { id: number; name: string; photo: string | null };
    created_at: string;
    edited_at: string | null;
    pinned: boolean;
    // UI hints from the PostPolicy; the server enforces every write.
    can: { update: boolean; delete: boolean };
}
