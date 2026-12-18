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
        'attachments_hint' => 'Email only. Up to 10 MB.',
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
    'error' => [
        'audience' => 'Choose one of the listed audiences.',
        'no_tick' => 'Tick Post to News, Email or both.',
        'post_all_members' => 'Post to News is for All members only.',
        'attachments_email' => 'Attachments go with the email only. Tick Email or remove them.',
        'attachments_size' => 'Attachments may total 10 MB at most.',
    ],
];
