// What the New post / Edit post sheet holds each time it opens (spec #980). A new Post opens
// blank, with "Also email it" and "Pin it" unticked and the Audience pre-selected when the
// opener names one or there is only one; an edited Post opens with its title and body.
//
// The sheet sets these as the form's defaults before resetting, because Inertia's useForm
// makes the last submitted data its defaults after a successful request: a bare `reset()`
// would reopen the sheet with the previous post's text and ticks.
import type { PostAudienceOption } from './types';

export interface ComposerFields {
    audience_key: string;
    title: string;
    body: string;
    email: boolean;
    pinned: boolean;
}

export function composerFields(
    post: { title: string; body: string } | null | undefined,
    audiences: PostAudienceOption[],
    audienceKey?: string | null,
): ComposerFields {
    if (post) {
        return { audience_key: '', title: post.title, body: post.body, email: false, pinned: false };
    }

    const named = audiences.find((option) => option.key === audienceKey);

    return {
        audience_key: named?.key ?? (audiences.length === 1 ? audiences[0].key : ''),
        title: '',
        body: '',
        email: false,
        pinned: false,
    };
}
