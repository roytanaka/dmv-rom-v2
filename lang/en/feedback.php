<?php

// Tester feedback chrome (#676, ADR-0029): the send dialog, the Feedback page, and the
// labels of the Feedback type and status enums. Chrome, so it ships in both locales
// (ADR-0004, ADR-0029 §14). A Tester's message is content and is never translated.
return [
    'title' => 'Feedback',
    'empty' => 'No feedback yet.',

    'dialog' => [
        'title' => 'Send feedback',
        'name' => 'Your name',
        'type' => 'Type',
        'type_placeholder' => 'Choose a type',
        'message' => 'Message',
        'send' => 'Send',
        'cancel' => 'Cancel',
        'see_all' => 'See all feedback',
        'sent' => 'Thank you. Your feedback was sent.',
        'close' => 'Close',
    ],

    'column' => [
        'type' => 'Type',
        'status' => 'Status',
        'name' => 'Name',
        'message' => 'Message',
        'date' => 'Date',
        'comments_and_attachments' => 'Comments and attachments',
        'comments_count' => ':count comment|:count comments',
        'attachments_count' => ':count attachment|:count attachments',
    ],

    // The Feedback page filters (#679, §13).
    'filter' => [
        'type' => 'Type',
        'status' => 'Status',
        'all_types' => 'All types',
        'all_statuses' => 'All statuses',
        // Groups of statuses: Open is New and Confirmed; Closed is the rest.
        'open' => 'Open',
        'closed' => 'Closed',
        'clear' => 'Clear filters',
        'empty' => 'No feedback matches these filters.',
    ],

    // The Support-operator's controls on an item's page (#679, §7).
    'manage' => [
        'title' => 'Manage',
        'status' => 'Status',
        'delete' => 'Delete item',
        'delete_title' => 'Delete Feedback #:id?',
        'delete_body' => 'This deletes the item, its screenshots, and its comments. You cannot undo this.',
        'cancel' => 'Cancel',
    ],

    // One item's page (#677, §13): the captured context, and the comments under it.
    'item' => [
        'title' => 'Feedback #:id',
        'sent_by' => 'Sent by :name',
        'context' => 'Context',
        'page' => 'Page',
        'route' => 'Page name',
        'locale' => 'Language',
        'browser' => 'Browser',
        'viewport' => 'Screen size',
        'member' => 'Logged in as',
        'impersonator' => 'Impersonated by',
        'version' => 'App version',
        'flags' => 'Feature flags',
        'none' => 'None',
    ],

    // Screenshots on an item (#678, §9): the send dialog's drop zone and the item page.
    // The file errors name the file; the dialog and the server use the same words.
    'screenshots' => [
        'title' => 'Screenshots',
        'drop' => 'Drag or paste images here, or',
        'choose' => 'Choose files',
        'list' => 'Screenshots to send',
        'remove' => 'Remove :name',
        'pasted' => 'Pasted image',
        'error_type' => ':name was not added. Use a PNG, JPEG, WebP, or GIF image.',
        'error_size' => ':name was not added. It is larger than 5 MB.',
        'error_limit' => ':name was not added. You can add up to :max screenshots.',
        'error_count' => 'You can add up to :max screenshots.',
    ],

    // "Email me updates" (#857, §15): the follow fields, the flash after a send, the
    // "You're following" receipt, and the stop-updates page. :item is the item's label.
    'follow' => [
        'checkbox' => 'Email me updates',
        'email' => 'Your email',
        'following' => 'Updates go to :email.',
        'item_label' => '#:id :type: :excerpt',
        'reply_on_site' => 'To reply, add a comment on the site. Replies to this email are not read.',
        'view_item' => 'View the item',
        'stop_link' => 'Stop updates for this item',
        'receipt' => [
            'subject' => 'You’re following Feedback :item',
            'heading' => 'You’re following this item',
            'intro' => 'You will get an email each time someone comments on Feedback :item.',
        ],
        'comment' => [
            'subject' => 'New comment on Feedback :item',
            'heading' => 'New comment on Feedback :item',
            'intro' => ':name commented:',
            'images' => 'This comment has images. View the item to see them.',
            'status' => 'Status: :status',
        ],
        'stop' => [
            'title' => 'Stop updates',
            'body' => 'Stop the emails about Feedback :item?',
            'button' => 'Stop updates',
            'stopped' => 'You will get no more updates for Feedback :item.',
            'already' => 'Updates for this item are already stopped.',
        ],
    ],
    // The email to the notify address for each new item (ADR-0029 §16). :item is the item's label.
    'new_item' => [
        'subject' => 'New Feedback :item',
        'heading' => 'New Feedback :item',
        'intro' => ':name sent this from :page:',
        'intro_no_page' => ':name sent this:',
        'screenshots' => 'This item has screenshots. View the item to see them.',
    ],
    'comments' => [
        'title' => 'Comments',
        'empty' => 'No comments yet.',
        'name' => 'Your name',
        'body' => 'Comment',
        'add' => 'Add comment',
        // A comment carries text, images (#778), or both.
        'error_empty' => 'Add a comment, an image, or both.',
        'images' => 'Images',
        'images_list' => 'Images to add',
        'error_limit' => ':name was not added. You can add up to :max images.',
        'error_count' => 'You can add up to :max images.',
        'delete' => 'Delete',
        'delete_label' => 'Delete the comment by :name',
        'delete_title' => 'Delete this comment?',
        'delete_body' => 'The comment by :name goes away for everyone. You cannot undo this.',
        'delete_confirm' => 'Delete comment',
    ],

    // FeedbackType (ADR-0029 §6). Plain words: Testers do not know the word "legacy".
    'type' => [
        'bug' => 'Bug',
        'feature-request' => 'Feature request',
        'translation' => 'Translation',
        'missing-from-new-site' => 'Missing from new site',
        'confusing' => 'Confusing',
        'other' => 'Other',
    ],

    // FeedbackStatus (ADR-0029 §7).
    'status' => [
        'new' => 'New',
        'confirmed' => 'Confirmed',
        'fixed' => 'Fixed',
        'wont-fix' => 'Won’t fix',
        'duplicate' => 'Duplicate',
    ],
];
