<?php

// Strings for News (ADR-0040): a feed of Posts for All Members or one Group. Chrome,
// translated like all chrome (ADR-0004); the Posts themselves are volunteer-authored content
// rendered as-authored and never pass through here. Mirrors lang/fr/news.php.
return [
    'title' => 'News',
    // The byline of a Post with no author: News the Legacy import brought in unsigned (#1128).
    'dmv_author' => 'DMV',
    'empty' => 'No posts yet.',
    'new_post' => 'New post',
    'edited' => 'edited',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'save' => 'Save',
    'cancel' => 'Cancel',
    'publish' => 'Publish',
    'confirm_delete' => 'Delete this post?',
    'edit_post' => 'Edit post',
    'more_actions' => 'More actions for :title',
    'read_more' => 'Read more',
    'show_less' => 'Show less',
    'confirm_delete_body' => '“:title” will be removed for everyone who can see it.',
    'form' => [
        'audience' => 'Audience',
        'audience_placeholder' => 'Choose who sees it',
        'title' => 'Title',
        'body' => 'Body',
        'email' => 'Also email it',
    ],
    'error' => [
        'body_empty' => ':attribute needs some text.',
    ],
    // The line under a Post's email copy (#983), in the reader's language.
    'mail' => [
        'link' => 'Read it on News',
    ],
    'filter' => [
        'label' => 'Filter posts',
        'everything' => 'Everything',
        'empty' => 'No posts for :audience yet.',
    ],
    'paging' => [
        'label' => 'Pages',
        'newer' => 'Newer',
        'older' => 'Older',
    ],
    'pin' => [
        'pin_it' => 'Pin it',
        'pin' => 'Pin',
        'unpin' => 'Unpin',
        'pinned' => 'Pinned',
    ],
];
