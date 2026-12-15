<?php

return [
    // The Sign-up cancellation email (#358, PRD #352, ADR-0021 §Sign-up "Notification") — the
    // first mail in the app. Chrome only: the Member name, Group name, and ShiftKind label are
    // as-authored content, passed in and rendered as-is (ADR-0004).
    'cancellation_email' => [
        'subject' => 'A shift has been dropped',
        'heading' => 'A shift has been dropped',
        'intro' => ':member has dropped their sign-up for a :group shift:',
        'footer' => 'The seat is now open again. No action is required unless you want to fill it.',
        'view_schedule' => 'View the schedule',
    ],
    // The substitution Notice (#798, ADR-0032 §9) — a seat on a group tour handed to another
    // Member. To the old and new Member and the Group's Bookers. Names, the Tour and the client
    // are content (ADR-0004).
    'substitution_email' => [
        'subject' => 'A group tour has a substitute',
        'heading' => 'A group tour has a substitute',
        'intro' => ':new is taking the place of :old on a :group group tour:',
        'view_schedule' => 'View the schedule',
    ],
    // The Reminder email (#486, PRD #352, ADR-0024 §7) — the one bilingual chrome that covers
    // every Group. The Member name, Group name, Schedule name, and ShiftKind label are
    // as-authored content, passed in and rendered as-is (ADR-0004); the date rides the subject.
    'reminder_email' => [
        'subject' => 'Reminder: your :group shift on :date',
        'heading' => 'You have an upcoming shift',
        'intro' => 'Hello :member — this is a reminder of your upcoming :group shift:',
        'footer' => 'Thank you for volunteering. If you can no longer make it, please drop your sign-up so the seat can be filled.',
        'view_schedule' => 'View the schedule',
    ],
    // The minute-grid error (#639, ADR-0028) — a Shift or Meeting time off its 5-minute
    // (or self-serve 15-minute) step.
    'time_off_grid' => 'Choose a time in :minutes-minute steps.',
    // The accessible names of the time picker's selects (#639).
    'time_field' => [
        'hour' => 'Hour',
        'minute' => 'Minute',
    ],
    // The Agenda / Calendar toggle (#360, ADR-0021 §7), on a Group's Schedule and My Calendar
    // (#1047). The choice lives in localStorage; Agenda is the default.
    'view' => [
        'aria_label' => 'Choose a view',
        'agenda' => 'Agenda',
        'calendar' => 'Calendar',
    ],
    // The links under an empty "my Shifts" line (#1026, #1044), on the Dashboard's My next
    // Shifts and My Calendar: the Member's own Groups' Schedules.
    'find' => 'Find a shift on a Schedule:',
];
