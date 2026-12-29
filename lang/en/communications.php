<?php

// Officer Tools › Communications (#1160, spec #1158, ADR-0043): the page's chrome. What a sender
// writes is content and goes out as authored. Mirrors lang/fr/communications.php key-for-key.
return [
    'title' => 'Communications',
    'sections' => [
        'post_or_email' => 'Post or email',
        'flash_messages' => 'Flash Messages',
    ],
    // Post or email (ADR-0043 §2).
    'form' => [
        'to' => 'To',
        'send_as' => 'Send as',
        'post' => 'Post to News',
        'email' => 'Email',
        'subject' => 'Subject',
        'message' => 'Message',
        'attachments' => 'Attachments',
        'attachments_hint' => 'Email only. Up to :size MB.',
        // The button names what will happen.
        'send_post' => 'Post',
        'send_email' => 'Email',
        'send_both' => 'Post and email',
        'sending' => 'Sending…',
    ],
    // What the page says once, after a send.
    'sent' => [
        'posted' => 'Posted to News.',
        'emailed' => 'Email queued for :count member.|Email queued for :count members.',
        'held' => 'Email saved, not sent: email is off on Beta.',
    ],
    // The sender of a Flash Message with no author: imported from the old site (#1136).
    'dmv_sender' => 'DMV',
    // Flash Messages (ADR-0043 §3–§4).
    'flash' => [
        'intro' => 'Pops up on the first page of each visit until the reader chooses Don\'t show again or the end date passes. This list shows every live message you may change.',
        'new' => 'New Flash Message',
        'edit' => 'Edit Flash Message',
        'empty' => 'No live Flash Messages.',
        'to' => 'To',
        'message' => 'Message',
        'ends_on' => 'Show until',
        'by' => 'By',
        'ends' => 'Ends',
        'actions' => 'Actions',
        'signed' => 'Signed: :name',
        'save_new' => 'Show Flash Message',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'edit_action' => 'Edit',
        'end_action' => 'End now',
        'end_confirm' => 'End this Flash Message now? It stops popping up for everyone.',
        'error' => [
            'body' => 'Write a message.',
            'ends_on' => 'Choose the last day to show it.',
            'ends_on_past' => 'The end date cannot be before today.',
        ],
    ],
    // The pop-up on the first page of a visit (ADR-0043 §5).
    'popup' => [
        'title' => 'Flash Messages',
        'count' => ':count message for you|:count messages for you',
        'none_left' => 'None of these will pop up again',
        'to' => 'To :audience',
        'hide' => 'Don\'t show again',
        'hidden' => 'This message won\'t pop up again.',
        'undo' => 'Undo',
        'read_more' => 'Read more',
        'show_less' => 'Show less',
        'close' => 'Close',
    ],
    'error' => [
        'audience' => 'Choose one of the listed audiences.',
        'no_tick' => 'Tick Post to News, Email or both.',
        'post_all_members' => 'Post to News is for All members only.',
        'attachments_email' => 'Attachments go with the email only. Tick Email or remove them.',
        'attachments_size' => 'Attachments may total :size MB at most.',
    ],
];
