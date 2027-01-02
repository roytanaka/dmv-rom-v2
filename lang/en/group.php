<?php

// Strings for the Group detail page (#188, PRD #186) — the committee shell every
// Group runs on: a banner header, the section-tab strip, and the Overview tab.
// Chrome strings, translated like all chrome (ADR-0004); the Group's own name and
// member-entered content (About Us) render as-authored and never enter this lookup.
// Mirrors lang/fr/group.php key-for-key.
return [
    // In-body section tabs (sticky under the banner). The base triad plus the muted
    // "soon" stubs that appear only for a capability the Group actually runs.
    'tab' => [
        'overview' => 'Overview',
        'members' => 'Members',
        'meetings' => 'Meetings',
        'documents' => 'Documents',
        'scheduling' => 'Scheduling',
        'tours' => 'Tours',
        'objects' => 'Objects',
        'hours' => 'Hours',
        'settings' => 'Settings',
    ],
    // Marker on a capability tab whose feature has not shipped yet.
    'soon' => 'Soon',

    // Banner / header chrome.
    'archived' => 'Archived',
    'ended' => 'Ended :date',

    // Overview tab.
    'about' => 'About Us',
    'about_empty' => 'No description yet.',
    'children' => 'Groups',
    // The Overview's latest Posts card (#987, spec #980).
    'news' => 'News',
    'news_empty' => 'No posts for this group yet.',
    'news_all' => 'See all news',
    'leadership' => 'Leadership',
    'leadership_empty' => 'No officers recorded.',
    'facts' => 'At a glance',
    'facts_members' => '{1} :count member|[2,*] :count members',
    'facts_meets' => 'Holds meetings',
    'facts_dates' => ':start – :end',
    'facts_starts' => 'Starts :date',
    'facts_ends' => 'Ends :date',
    // The How to join card (#867, ADR-0037 §3). The join steps render as-authored; the
    // fallback line shows when the Group has written none.
    'how_to_join' => 'How to join',
    'how_to_join_empty' => 'To join this group, contact its Chair.',
    // The root DMV Group has no Chair; its leadership is the DMV Executive.
    'how_to_join_empty_root' => 'To join the DMV, contact the DMV Executive.',
    // The join notice on a non-member's Meetings or Tours tab (#869, ADR-0037 §2), above a
    // "How to join" link to the card.
    'members_only' => 'For members of this group',

    // Add donor and Edit donor on a Group that takes donors (#1210, ADR-0038 §16).
    'donor' => [
        'add' => 'Add donor',
        'add_title' => 'Add donor',
        'matches' => 'Already on file',
        'on_roster' => 'Already on the roster',
        'add_existing' => 'Add',
        'create' => 'Create donor',
        'edit' => 'Edit donor',
        'edit_title' => 'Edit donor: :name',
        // Edit donor refuses a changed email or membership number once the Donor has a password.
        'signed_in_locked' => 'Locked once the donor has signed in. The Records office can change it.',
        // Remove a Donor (#1211): the confirmation says whether the person or only the membership goes.
        'remove' => 'Remove donor',
        'confirm_remove_person' => 'Remove this donor? They have no other group and no hours, so their record is deleted too, with their donations. This cannot be undone.',
        'confirm_remove_membership' => 'Remove this donor from the group? Their donations here are deleted. Their record stays, because they belong to another group, have hours or are a Member. This cannot be undone.',
    ],

    // Roster tab (#189) — the Group-scoped Directory surface.
    'roster' => [
        'search' => [
            'label' => 'Search by name',
            'placeholder' => 'Search by name',
        ],
        'column' => [
            'name' => 'Name',
            'roles' => 'Roles',
            'contact' => 'Contact',
            'standing' => 'Standing',
            // A roster manager sees both standings, each in its own column (#877).
            'dmv_standing' => 'DMV standing',
            'group_standing' => 'Group standing',
            'actions' => 'Actions',
        ],
        // Shown in the contact cell when the viewer may not see contact details.
        'no_contact' => '—',
        'empty' => 'No members yet.',
        'no_matches' => 'No members match your search.',

        // Officer roster CRUD (#192) — shown only to a Secretary / Chair / super-tier
        // (server-gated via `can.manageRoster`). The validation strings surface from
        // the Form Requests when a bad role or a hard-remove with history is rejected.
        'role_unavailable' => 'That role is not available for this group.',
        'cannot_hard_remove' => 'This member has history and cannot be removed. Resign them instead.',
        'show_past' => 'Show past members',
        'manage' => 'Manage',
        'add' => 'Add member',
        'add_title' => 'Add member',
        'add_search' => 'Search all members',
        // The count of selected Members (#873): 'Add 3 to group'.
        'add_submit' => '{0} Add to group|[1,*] Add :count to group',
        'add_remove_selected' => 'Remove :name',
        'add_unknown' => 'One of these members could not be found.',
        'add_already_member' => 'One of these members is already in this group.',
        'add_roles_one_member' => 'Roles can be set for one member at a time.',
        'no_candidates' => 'No members match your search.',
        'edit_title' => 'Manage membership: :name',
        'field' => [
            'standing' => 'Standing',
            'roles' => 'Roles',
            'position' => 'Position',
            'loa_start' => 'Leave starts',
            'loa_end' => 'Leave ends',
        ],
        'resign' => 'Resign member',
        'confirm_resign' => 'Resign this member? Their history is kept and they can be reinstated.',
        // A Resigned row's menu (#1011 follow-up): back to Full, with no roles.
        'reinstate' => 'Reinstate member',
        'confirm_reinstate' => 'Reinstate this member? They return as Full, with no roles. You can add roles under Manage.',
        'remove' => 'Remove (added in error)',
        'confirm_remove' => 'Permanently remove this member? This cannot be undone.',
        'save' => 'Save',
        'cancel' => 'Cancel',
    ],

    // Within-Group standing labels (App\Enums\MembershipStatus), distinct from a
    // Member's DMV-wide standing. Shown as a roster badge only when not Full.
    'standing' => [
        'full' => 'Full',
        'loa' => 'On leave',
        'trainee' => 'Trainee',
        'transitional' => 'Transitional',
        'auxiliary' => 'Auxiliary',
        'projects' => 'Projects',
        'emeritus' => 'Emeritus',
        'inactive' => 'Inactive',
        'resigned' => 'Resigned',
        'deceased' => 'Deceased',
        'donor' => 'Donor',
    ],

    // Meetings tab (#190) — the Group's first own-data, members-only surface.
    'meetings' => [
        'empty' => 'No meetings yet.',
        // Headings over the two blocks the list is split into.
        'upcoming' => 'Upcoming',
        'past' => 'Past',
        'video' => 'Join video call',
        'link' => [
            'agenda' => 'Agenda',
            'minutes' => 'Minutes',
            'report' => 'Report',
        ],
        // Officer CRUD (#193) — shown only to a Secretary / Chair / super-tier
        // (server-gated via `can`). A hidden meeting carries the Draft badge.
        'draft' => 'Draft',
        'new' => 'New meeting',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'create_title' => 'New meeting',
        'edit_title' => 'Edit meeting',
        'confirm_delete' => 'Delete this meeting? This cannot be undone.',
        // Behind the `meetings` flag (#1193, ADR-0044 §5).
        'publish' => 'Publish',
        'unpublish' => 'Move to draft',
        // Copy a meeting into a new draft (#1197).
        'copy' => 'Copy',
        'copy_title' => 'Copy meeting',
        'participants' => 'Participants',
        // A Group's Executive as a Participant entry (ADR-0044 §9): "DMV · Executive".
        'executive_label' => ':group · Executive',
        // The Participant picker (#1194).
        'participant_search' => 'Search Groups and people',
        'participant_no_matches' => 'No matches.',
        'participant_remove' => 'Remove :name',
        'participants_required' => 'Add at least one Participant.',
        'participant_unknown' => 'Pick a Group or person from the list.',
        // Meeting files (#1195, ADR-0044 §4), behind the `meetings` flag. Kinds use `link.*`.
        'files' => 'Files',
        'add_file' => 'Add a file',
        'upload' => 'Add file',
        'no_files' => 'No files yet',
        'remove_file' => 'Remove',
        'confirm_remove_file' => 'Remove this file? This cannot be undone.',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'field' => [
            'title' => 'Title',
            'held_at' => 'Date and time',
            'description' => 'Description',
            'location' => 'Location',
            'video_url' => 'Video link',
            'published' => 'Published (visible to members)',
            'links' => 'Document links',
            'file_kind' => 'Type',
            'report_name' => 'Report name',
            'file' => 'File',
        ],
    ],

    // Officer edits on the Overview (#191) — inline About Us and banner selection.
    // Shown only to a Secretary / Chair / super-tier (server-gated via `can`).
    'edit' => [
        'about' => 'Edit',
        'about_title' => 'Edit About Us',
        'about_placeholder' => 'Describe this group…',
        'how_to_join' => 'Edit',
        'how_to_join_placeholder' => 'Explain how to join this group…',
        'banner' => 'Change banner',
        'banner_title' => 'Choose a banner',
        'save' => 'Save',
        'cancel' => 'Cancel',
    ],

    // The curated banner set (#191) — full-bleed photos of ROM landmarks. The
    // neutral default applies when none is set.
    'banner' => [
        'aria' => 'Group banner',
        'option' => [
            'rotunda' => 'Rotunda',
            'crystal' => 'Crystal',
            'gallery' => 'Gallery',
            'mural' => 'Mural',
            'stained-glass' => 'Stained glass',
            'totem' => 'Totem',
        ],
    ],

    // The Settings tab (#604, ADR-0027) when none of its cards applies to the viewer.
    'settings_empty' => 'This group has no settings you can change.',
    // The Settings tab as one form (#1074, spec #1071): section cards, an index from `lg`, one
    // Save bar. Each on/off setting is an On/Off control; its details show only while it is on.
    'settings_form' => [
        'emails' => 'Emails to members',
        'sign_ups' => 'Sign-ups',
    ],
    // The Settings tab's Sub-groups section (#888, #1078, ADR-0036 §11): a link to DMV Settings, for the
    // Group's Chair or Secretary.
    'settings_sub_groups' => [
        'heading' => 'Sub-groups',
        'link' => 'Manage sub-groups',
    ],
    // The Settings tab's Tours card (#788, ADR-0033 §1, §4) — the Group's Tour list and which
    // shift kinds each Tour is given on, kept by a Vetting officer or the Chair.
    'tours' => [
        'heading' => 'Tours',
        'description' => 'List the tours this group gives. Choose the shift kinds each tour is given on. A tour open to all needs no qualification. Retire a tour to keep it off new sign-ups.',
        'empty' => 'This group has no tours yet.',
        'add_label' => 'Add a tour',
        'add' => 'Add',
        'rename' => 'Rename',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'retire' => 'Retire',
        'restore' => 'Restore',
        'retired_badge' => 'Retired',
        // The label over the retired tours, listed after the active ones (#1255).
        'retired_heading' => 'Retired',
        'name_label' => 'Name',
        'open_to_all' => 'Open to all',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
        'shift_kinds' => 'Shift kinds',
        'shift_kinds_title' => 'Shift kinds for :tour',
        'no_kinds' => 'This group has no shift kinds yet.',
        'delete' => 'Delete',
        'delete_title' => 'Delete :tour?',
        'delete_body' => 'You cannot undo this.',
        'cannot_delete' => 'This tour has qualifications, sign-ups or group tours. Retire it instead.',
        // The read-only list of a kind's Tours on the Shift kinds card.
        'kind_tours' => 'Tours: :tours',
    ],

    // The Tour rules card (#793, ADR-0033 §7): what happens to qualifications when a standing changes.
    // The Group tours card (#794, ADR-0032 §6): the booking types and the group-tour settings.
    'booking_types' => [
        'heading' => 'Group tours',
        'types_heading' => 'Booking types',
        'empty' => 'This group has no booking types yet.',
        'name' => 'Name',
        'rate_per_visitor' => 'Rate per visitor ($)',
        'rate_per_docent_hour' => 'Rate per docent-hour ($)',
        'rates' => ':visitor per visitor, :hour per docent-hour',
        'add' => 'Add booking type',
        'add_title' => 'Add a booking type',
        'edit' => 'Edit',
        'edit_title' => 'Edit :name',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'retire' => 'Retire',
        'restore' => 'Restore',
        'retired_badge' => 'Retired',
        'move_up_named' => 'Move :name up',
        'move_down_named' => 'Move :name down',
        'delete' => 'Delete',
        'delete_title' => 'Delete :name?',
        'delete_body' => 'You cannot undo this.',
        'cannot_delete' => 'Group tours use this booking type. Retire it instead.',
        'shift_kind_label' => 'Group-tour shift kind',
        'none' => 'None',
        'label_label' => 'Group-tour schedule name',
        // The list inside the Settings form saves as you go (#1076).
        'saves_as_you_go' => 'Changes to booking types save as you make them.',
        'show_retired' => '{1} Show :count retired type|[2,*] Show :count retired types',
        'hide_retired' => 'Hide retired types',
    ],

    // Bookings (#795, ADR-0032 §1, §4, §5) — on screen always "Group tours", never "Bookings".
    'bookings' => [
        // The fallback group-tour Schedule label when the Group has set none.
        'default_label' => 'Group tours',
        'add' => 'Add group tour',
        'add_title' => 'Add a group tour',
        'save' => 'Add',
        'cancel' => 'Cancel',
        'badge' => 'Group tour',
        'field' => [
            'date' => 'Date',
            'starts_time' => 'Start',
            'ends_time' => 'End',
            'docents_needed' => 'Docents needed',
            'tour' => 'Tour',
            'type' => 'Booking type',
            'client' => 'Client',
            'visitors' => 'Expected visitors',
            'leader' => 'Group leader',
            'order_number' => 'Order number',
            'order_date' => 'Order date',
            'comments' => 'Comments',
        ],
        'choose' => 'Choose…',
        'visitors' => '{1} :count visitor|[2,*] :count visitors',
        'leader' => 'Leader: :leader',
        'order' => 'Order :number',
        'ordered_on' => 'ordered :date',
        'no_shift_kind' => 'Set the group-tour shift kind in Group Settings first.',
        'group_tour_schedule_locked' => 'Shifts on a group-tour schedule come from group tours. Add a group tour instead.',
        'booking_shift_locked' => 'This shift belongs to a group tour. Change the group tour instead.',
        'group_tour_schedule_published' => 'A group-tour schedule stays published.',
        // Changing and deleting (#796).
        'edit' => 'Edit',
        'delete' => 'Delete',
        'edit_title' => 'Edit group tour',
        'update' => 'Save',
        'confirm_delete' => 'Delete this group tour?',
        'delete_body' => 'You cannot undo this.',
        'delete_signups_body' => 'The sign-ups of :names will be removed too. You cannot undo this.',
        'group_tour_schedule_holds_bookings' => 'This schedule still holds group tours. Move or delete them first.',
        // Earned and the Statistician's correction (#797, ADR-0032 §7).
        'earned' => [
            'line' => 'Earned: :amount',
            'worked_out' => 'worked out',
            'corrected' => 'corrected',
            'correct' => 'Correct Earned',
            'title' => 'Correct Earned',
            'field' => 'Earned',
            'save' => 'Save',
            'clear' => 'Clear correction',
            'cancel' => 'Cancel',
        ],
    ],

    // Booking mails (#799, ADR-0032 §9): the buttons on a group tour and the copy-address field on
    // the Group tours card.
    'booking_mails' => [
        'send_request' => 'Send request',
        'send_confirmation' => 'Send confirmation',
        'request_sent' => 'Request queued.',
        'confirmation_sent' => 'Confirmation queued.',
        // While the Beta mail switch is on, nothing is queued (#1281).
        'held' => 'Not sent: email is off on Beta.',
        'copy_email_label' => 'Copy every group-tour email to',
    ],

    'tour_rules' => [
        'heading' => 'Tour rules',
        'trainee_label' => 'Trainee tour',
        'none' => 'None',
        'starter_label' => 'Starter tours',
        'no_tours' => 'This group has no tours yet.',
        'loa_label' => 'LOA removes qualifications',
        'trainee_is_starter' => 'The trainee tour cannot also be a starter tour.',
    ],

    // The Tours page (#792, ADR-0033 §5): who gives each active Tour, for Members of the Group.
    'tours_page' => [
        'empty' => 'This group has no tours yet.',
        'open_to_all' => 'Open to all',
        'none' => 'No one yet.',
        'open_to_all_none' => 'Any member may give this tour.',
        'last_vet_date' => 'Last vet date',
        'no_date' => 'No date',
        'search_label' => 'Search tours or members',
        'shown' => '{1} :shown of :total tour|[2,*] :shown of :total tours',
        'no_match' => 'No tours match.',
        'member_count' => '{1} :count member|[2,*] :count members',
        'any_member' => 'Any member',
        'no_one' => 'No one yet',
        'email' => 'Email',
        'email_label' => 'Email members of :tour',
        'edit' => 'Edit qualifications',
    ],

    // The Objects tab (#1059, ADR-0039 §3): the Group's Objects A to Z, with a search box.
    'objects_page' => [
        'empty' => 'This group has no objects yet.',
        'search_label' => 'Search objects',
        'shown' => '{1} :shown of :total object|[2,*] :shown of :total objects',
        'no_match' => 'No objects match.',
        'unavailable' => 'Unavailable',
        // The detail (#1060).
        'select_prompt' => 'Select an object to see its details.',
        'back' => 'Back to objects',
        'status_line' => [
            'available' => 'Available. Volunteers can pick it for a shift.',
            'unavailable' => 'Unavailable. Volunteers can’t pick it for a shift.',
            'archived' => 'Archived. It is off the list.',
        ],
        'folder' => 'Information package',
        'past_year' => 'Past 12 months',
        'uses' => '{0} No uses|{1} :count use|[2,*] :count uses',
        'last_used' => 'Last used',
        'never_used' => 'Never',
        'coming_up' => 'Coming up',
        'nothing_coming_up' => 'No upcoming sign-ups carry this object.',
        // Officer management (#1061).
        'archived' => 'Archived (:count)',
        'add' => [
            'open' => 'Add Object',
            'title' => 'Add an object',
            'name_label' => 'Name',
            'folder_label' => 'Folder',
            'no_folder' => 'No folder',
            'save' => 'Add',
            'archived_clash' => 'An archived object is called :name.',
            'restore' => 'Restore :name',
        ],
        'actions' => [
            'rename' => 'Rename',
            'rename_title' => 'Rename the object',
            'name_label' => 'Name',
            'edit_comment' => 'Edit comment',
            'comment_title' => 'Edit the comment',
            'comment_label' => 'Comment',
            'change_folder' => 'Change folder',
            'folder_title' => 'Change the folder',
            'folder_label' => 'Folder',
            'no_folder' => 'No folder',
            'mark_unavailable' => 'Mark Unavailable',
            'make_available' => 'Make Available',
            'archive' => 'Archive',
            'restore' => 'Restore',
            'save' => 'Save',
            'cancel' => 'Cancel',
            'confirm_unavailable' => 'Mark :name Unavailable?',
            'confirm_archive' => 'Archive :name?',
            'upcoming' => '{1} 1 upcoming sign-up has this object. It keeps the object.|[2,*] :count upcoming sign-ups have this object. They keep the object.',
        ],
    ],

    // The Objects tab's Favourites view (#1062, ADR-0039 §3, §8).
    'favourites' => [
        'switch_label' => 'Show',
        'objects' => 'Objects',
        'favourites' => 'Favourites (:count)',
        'intro' => 'Every volunteer’s favourite object and why they like it. Like the ones you agree with.',
        'empty' => 'No favourites yet.',
        'add' => 'Add Your Favourite',
        'add_title' => 'Add your favourite',
        'change_title' => 'Change your favourite',
        'object' => 'Object',
        'object_placeholder' => 'Choose an object',
        'why' => 'Why I like it',
        'posted_by' => 'Posted by',
        'likes' => 'Likes',
        'like' => 'Like · :count',
        'like_label' => 'Like :poster’s favourite on :object',
        'like_count' => '{1} :count like|[0,*] :count likes',
        'change' => 'Change',
        'remove' => 'Remove',
        'remove_title' => 'Remove this favourite?',
        'remove_body' => 'The note on :object and its likes are removed.',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'error' => [
            'duplicate' => 'You already have a favourite on this object.',
            'already_liked' => 'You already like this favourite.',
        ],
    ],

    // The qualification screens (#789, ADR-0033 §3, §4): by Tour and by Member.
    'qualifications' => [
        'back' => 'Back to tours',
        'tour_heading' => 'Who gives :tour',
        'member_heading' => 'Tours :name gives',
        'active_heading' => 'Qualified',
        'inactive_heading' => 'Inactive',
        'none_active' => 'No one yet.',
        'none_active_member' => 'No tours yet.',
        'column_member' => 'Member',
        'column_tour' => 'Tour',
        'column_last_vet_date' => 'Last vet date',
        'no_date' => 'No date',
        'add' => 'Add',
        'add_member_title' => 'Add a member to :tour',
        'add_tour_title' => 'Add a tour for :name',
        'member_label' => 'Member',
        'tour_label' => 'Tour',
        'last_vet_date_label' => 'Last vet date',
        'change_date' => 'Change date',
        'change_date_title' => 'Change the last vet date',
        'remove' => 'Remove',
        'remove_title' => 'Remove this qualification?',
        'remove_body' => 'The member can no longer sign up for this tour.',
        'retired_tour' => 'Retired',
        'not_current' => 'Not a current member',
        'save' => 'Save',
        'cancel' => 'Cancel',
        // The roster row's link to the by-Member screen.
        'future_date' => "The last vet date can't be in the future.",
        'roster_link' => 'Tours',
    ],

    // Donations on a Friends Group roster (#1212, ADR-0038 §16): the Last donation column and
    // the membership's Donations dialog.
    'donations' => [
        'last_donation' => 'Last donation',
        'sort' => 'Sort by last donation',
        'roster_link' => 'Donations',
        'title' => 'Donations from :name',
        'empty' => 'No donations yet.',
        'column_date' => 'Date',
        'column_amount' => 'Amount',
        'date_label' => 'Date',
        'amount_label' => 'Amount',
        'add' => 'Add donation',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'confirm_delete' => 'Delete this donation?',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'future_date' => "The donation date can't be in the future.",
    ],

    // Section panels not yet built in this slice.
    'coming_soon' => 'This section is coming soon.',

    // Scheduling tab (#353, ADR-0021 §1) — the Schedule read surface.
    'scheduling_panel' => [
        'empty' => 'No schedules yet.',
        // The officer-only past list (ADR-0037 §4) and the link back from it.
        'past_link' => 'Past schedules',
        'current_link' => 'Current schedules',
        'past_empty' => 'No past schedules.',
        'draft_badge' => 'Draft',
        'date_range' => ':start – :end',
        'back_to_list' => 'All schedules',
        // Reminders settings (#486, ADR-0024 §7) — the schedule-admin's on/off switch and lead
        // days for this Group's shift Reminders, shown on the list view.
        'reminders' => [
            'heading' => 'Shift reminders',
            'description' => 'Email members a reminder a few days before each shift they have signed up for.',
            'lead_days_label' => 'Days before the shift',
        ],
        // Empty-desk settings (#487, ADR-0024 §7) — the schedule-admin's on/off switch,
        // look-ahead, and which shift kinds the alert watches, shown on the list view.
        'empty_desk' => [
            'heading' => 'Empty-desk alert',
            'description' => 'Every third day of the month, email members which watched shifts still have no one signed up.',
            'days_ahead_label' => 'Days ahead to check',
            'watched_label' => 'Shift kinds to watch',
            'no_kinds' => 'This group has no shift kinds to watch yet.',
        ],
        // The "Choose who can sign up" card on the Settings tab (#1012, ADR-0021 §4).
        'chosen_audiences' => [
            'heading' => 'Choose who can sign up',
            'description' => 'Let schedulers offer a shift to the groups they choose, or to a saved list of groups such as MIS.',
            'private_note' => 'This group is private. Members of other groups cannot see its schedules, so they cannot sign up.',
        ],
        // Self-serve settings (#582, ADR-0026 §1 and §2) — the schedule-admin's self-serve on/off
        // switch and the unit length in minutes, shown on the list view.
        'self_serve' => [
            'heading' => 'Self-serve shifts',
            'description' => 'Let members write their own shifts on this group\'s published schedules. Each shift signs them up in the same step.',
            'unit_minutes_label' => 'Minutes per unit',
            // Sign up for a shift (#585, ADR-0026 §1, §2) — the member-facing create / edit / delete
            // dialog and its validation, on a published schedule of a self-serve group.
            'write' => 'Sign up for a shift',
            'create_title' => 'Sign up for a shift',
            'edit_title' => 'Edit my shift',
            'confirm_delete' => 'Delete this shift? This removes you from it. You cannot undo this.',
            'edit' => 'Edit',
            'delete' => 'Delete',
            'save' => 'Save',
            'cancel' => 'Cancel',
            'field' => [
                'kind' => 'Station',
                'kind_placeholder' => 'Choose a station',
                'date' => 'Date',
                'starts_at' => 'Start time',
                'units' => 'Units',
            ],
            'ends_at_preview' => 'Ends at :time',
            'units_option' => '{1} :count unit|[2,*] :count units',
            'start_before_today' => 'Choose today or a later day.',
            'kind_required' => 'Choose a station.',
            // A station whose kind maps to Tours (ADR-0033 §2) — those Shifts are the Scheduler's.
            'tour_kind' => 'You cannot write your own shift on a station that has tours.',
            // The station clash warning (#588, ADR-0026 §5) — another interpreter is already on this
            // station at that time. A warning, not a block: the confirm below lets the Member go ahead.
            'station_clash' => 'Another interpreter is already at this station at that time.',
            'station_clash_confirm' => 'Another interpreter will be at this station at that time. Continue?',
            'continue' => 'Continue',
        ],
        // Shift-kind maintenance (#567, ADR-0021 §3) — the schedule-admin's add / rename / retire /
        // reinstate / reorder block, shown on the list view. A kind's name is officer-authored
        // content (ADR-0004); everything here is translated chrome around it.
        'shift_kinds' => [
            'heading' => 'Shift kinds',
            'empty' => 'This group has no shift kinds yet.',
            'add_label' => 'Add a shift kind',
            'name_label' => 'Name',
            'edit' => 'Edit',
            'edit_title' => 'Edit :name',
            'retire' => 'Retire',
            'reinstate' => 'Reinstate',
            'off_site' => 'Off-site',
            'off_site_note' => 'Off-site: objects held a day either side',
            'show_retired' => '{1} Show :count retired kind|[2,*] Show :count retired kinds',
            'hide_retired' => 'Hide retired kinds',
            'move_up_named' => 'Move :name up',
            'move_down_named' => 'Move :name down',
        ],
        // The Tour a Member gives on a sign-up (#790, ADR-0033 §2) — the take dialog's picker.
        'tour' => [
            'field_label' => 'Tour',
            'placeholder' => 'Choose a tour',
            'required' => 'Choose the tour you will give.',
            'not_givable' => 'You cannot give this tour on this shift.',
            // A Scheduler setting a Tour the kind does not offer (#806).
            'not_offered' => 'This tour is not given on this shift.',
            'none_here' => 'This shift has no tours.',
            // Officer placement and changing a seat's Tour (#791, ADR-0033 §6).
            'none' => 'No tour',
            'change' => 'Change tour',
        ],
        // Substituting on a group tour (#798, ADR-0032 §8): a seat-holder cannot drop, they
        // hand the seat to a Member who could take it.
        'substitute' => [
            'action' => 'Substitute',
            'title' => 'Choose a substitute',
            'field_label' => 'Substitute',
            'placeholder' => 'Choose a member',
            'none' => 'No one else can take this tour.',
            'submit' => 'Replace me',
            'not_eligible' => 'This member cannot take this tour.',
        ],
        // Objects maintenance (#584, #1058, ADR-0026 §3, ADR-0039 §3a) — the handling collection a
        // Gallery Interpreter takes onto the floor, A to Z, each Available, Unavailable or Archived.
        'objects' => [
            // Beside an Unavailable Object in the picker, which shows it disabled (ADR-0039 §7).
            'unavailable' => 'Unavailable',
            // Beside an Object another Sign-up holds at the chosen time, which the picker shows
            // disabled before save (#1061, ADR-0039 §7). :when is the holding Shift's start.
            'taken' => 'Taken at :when',
            // The Object picker on the write / take / place flows (#586, ADR-0026 §3) — a
            // searchable multi-select shown only when the group has listed objects.
            'field_label' => 'Objects',
            'search' => 'Search objects',
            'no_matches' => 'No objects match.',
            // Refused on write: the object is already out on another sign-up at an overlapping
            // time. Names the object and the other shift's date and time.
            'clash' => ':object is already out at :when. Choose a different object.',
        ],
        // Authoring (#354) — shown only to a Scheduler / Chair / super-tier
        // (server-gated via `can`). Publish / un-publish are the two state transitions.
        'new' => 'New schedule',
        'edit' => 'Edit',
        'publish' => 'Publish',
        'unpublish' => 'Un-publish',
        'delete' => 'Delete',
        'create_title' => 'New schedule',
        'edit_title' => 'Edit schedule',
        'confirm_delete' => 'Delete this schedule? This cannot be undone.',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'field' => [
            'name' => 'Name',
            'starts_on' => 'Start date',
            'ends_on' => 'End date',
            'description' => 'Description',
        ],
        // Shift authoring form (#356 front end, ADR-0021 §2) — the Scheduler's add / edit /
        // delete controls on an opened Schedule, gated by the server's `can` hints. `edit` /
        // `delete` above are reused; these name the form and its fields. The kind picker draws
        // from the Group's `shift_kinds`; the audience picker offers the two ShiftAudience cases.
        'new_shift' => 'New shift',
        'create_shift_title' => 'New shift',
        'edit_shift_title' => 'Edit shift',
        'confirm_delete_shift' => 'Delete this shift? This cannot be undone.',
        'shift_field' => [
            'date' => 'Date',
            'starts_time' => 'Start time',
            'ends_time' => 'End time',
            'capacity' => 'Capacity',
            'kind' => 'Kind',
            'kind_none' => 'No kind',
            'audience' => 'Audience',
            // The chosen Groups and the saved-list picker (#1012).
            'audience_groups' => 'Groups',
            'audience_list' => 'Add a saved list',
            'audience_list_none' => 'Choose a list',
        ],
        'audience' => [
            'group' => 'Group members',
            'open' => 'Open to all',
            'chosen' => 'Chosen groups',
        ],
        // The chosen audience (#1012, ADR-0021 §4): validation and the label on a Shift card.
        'audience_chosen_off' => 'This group does not offer chosen groups. Choose Group members or Open to all.',
        'audience_groups_required' => 'Choose at least one group.',
        'audience_groups_invalid' => 'Choose only active groups.',
        'audience_card_label' => 'Chosen groups: :groups',
        // Shift authoring (#356, ADR-0021 §2) — validation surfaced by the Form Requests
        // when the date range is enforced both ways: a Shift may not sit outside its
        // Schedule, and a Schedule may not shrink away from the Shifts already on it.
        'shift_outside_range' => 'This shift falls outside the schedule’s date range.',
        // A Shift ends after it starts, on the same day (#1003).
        'shift_ends_before_start' => 'The end time must be after the start time.',
        // The group-tour kind goes on Shifts only through Bookings (#1003).
        'group_tour_kind_refused' => 'This kind is only for group tours. Choose another kind.',
        'schedule_range_conflict' => 'The schedule’s dates cannot leave out a shift already on it. Move or delete those shifts first.',
        // Bulk-create / bulk-delete (#362, ADR-0021 §2) — a bulk run is N single writes
        // plus a report. These name the rows a run skipped: they are useful output, not
        // errors, so they surface as a report on the page rather than a validation failure.
        'bulk' => [
            'skipped_outside_range' => 'Skipped — this day falls outside the schedule’s date range.',
            'skipped_has_sign_ups' => 'Skipped — this shift has members signed up. Remove them first.',
            // Bulk-place a Member's Sign-ups (#363, ADR-0021 §5) — a placed run honours
            // capacity and the one-seat rule per row, skipping and naming what it cannot write.
            'skipped_full' => 'Skipped — this shift is already full.',
            'skipped_already_signed_up' => 'Skipped — this member already has a seat on this shift.',
            // Bulk Change kind (#1097, ADR-0021 §5): a started Shift keeps its kind, so its
            // history stays as it was.
            'skipped_started' => 'Skipped — this shift has already started.',
            'same_kind_refused' => 'Choose a new kind different from the current one.',
            // Bulk-create / bulk-delete Shifts form (#362 front end, ADR-0021 §2) — the
            // labour-saver that makes a month one form run. No interval: a Shift lands on
            // every matching weekday in the range. Delete matches the same filter and
            // confirms before firing, since it removes many rows at once.
            'open' => 'Bulk shifts',
            'title' => 'Bulk-create shifts',
            'change_title' => 'Change the kind of shifts',
            'description' => 'Create a shift at each time on every chosen weekday across a date range. Delete or Change kind acts on every matching shift.',
            'create' => 'Create shifts',
            'delete' => 'Delete matching',
            'change' => 'Change kind',
            // One run takes one or more start / end pairs (#734).
            'add_time' => 'Add time',
            'remove_time' => 'Remove time',
            'confirm_delete' => 'Delete every shift matching this filter? Shifts with members signed up are kept. This cannot be undone.',
            'confirm_change' => 'Change the kind of every shift matching this filter? Shifts with members signed up and shifts that have started are kept as they are.',
            'field' => [
                'starts_time' => 'Start time',
                'ends_time' => 'End time',
                'capacity' => 'Capacity',
                'kind' => 'Kind',
                'kind_none' => 'No kind',
                'new_kind' => 'New kind',
                'weekdays' => 'Days of the week',
                'all_days' => 'All days',
                'from_date' => 'From date',
                'to_date' => 'To date',
            ],
            // The run report (#362 front end) — useful output, not an error: the counts
            // written or removed, and every skipped row with its reason.
            'report' => [
                'created' => '{0} No shifts created.|{1} :count shift created.|[2,*] :count shifts created.',
                'deleted' => '{0} No shifts removed.|{1} :count shift removed.|[2,*] :count shifts removed.',
                'changed' => '{0} No shifts changed.|{1} :count shift changed.|[2,*] :count shifts changed.',
                'skipped_heading' => '{1} :count skipped:|[2,*] :count skipped:',
                'dismiss' => 'Dismiss',
            ],
        ],
        // Bulk-place / bulk-remove a Member's Sign-ups (#363 front end, ADR-0021 §5) — the
        // Member-in-Schedule labour-saver that retires Reception's fortnight: one regular
        // placed across every Shift a filter names, weekly or biweekly, in one run — and
        // unwound the same way. Deliberately distinct from bulk-creating Shifts (#362): a
        // different actor's different moment, so it names its own entry point, form, and
        // report. The interval and its anchor live only in the form; no pattern is stored.
        'bulk_assign' => [
            'open' => 'Bulk sign-ups',
            'title' => 'Bulk-place a member’s sign-ups',
            'description' => 'Place one member on every shift matching this filter across a date range — weekly or biweekly. Remove clears that member from every matching shift.',
            'place' => 'Place member',
            'remove' => 'Remove matching',
            'confirm_remove' => 'Remove this member from every shift matching this filter? This clears their seats. This cannot be undone.',
            'field' => [
                'member' => 'Member',
                'member_none' => 'Choose a member…',
                'member_empty' => 'No placeable members in this group.',
                'weekdays' => 'Days of the week',
                'all_days' => 'All days',
                'starts_time' => 'Start time',
                'ends_time' => 'End time',
                'from_date' => 'From date',
                'to_date' => 'To date',
                'interval' => 'Interval',
                'anchor_date' => 'Anchor date',
                'anchor_hint' => 'Biweekly weeks are counted from this date.',
            ],
            'interval' => [
                'weekly' => 'Every week',
                'biweekly' => 'Every other week',
            ],
            // The run report — useful output, not an error: the seats filled or cleared, and
            // every skipped row with its reason (a full shift, or a seat already held).
            'report' => [
                'placed' => '{0} No seats filled.|{1} :count seat filled.|[2,*] :count seats filled.',
                'removed' => '{0} No seats cleared.|{1} :count seat cleared.|[2,*] :count seats cleared.',
                'skipped_heading' => '{1} :count skipped:|[2,*] :count skipped:',
                'dismiss' => 'Dismiss',
            ],
        ],
        // Sign-up validation (#357, ADR-0021 §Sign-up) — surfaced by the Form Request when a
        // seat cannot be taken, and by the Shift edit when capacity would strand a member.
        'shift_full' => 'This shift is full.',
        'already_signed_up' => 'You are already signed up for this shift.',
        'capacity_below_signups' => 'Capacity cannot go below the number of members already signed up. Remove members first.',
        // Agenda (#355, #357) — the opened Schedule's Shifts, grouped by day. `seats` reads
        // the filled-seat count against capacity; `sign_up` is the take/drop affordance.
        'agenda' => [
            'aria_label' => 'Agenda',
            'show_earlier' => 'Show earlier shifts',
            'empty' => 'No shifts on this schedule yet.',
            'time_range' => ':start – :end',
            'seats' => ':taken / :capacity taken',
            'sign_up' => [
                'take' => 'Sign up',
                'drop' => 'Drop',
                'full' => 'Full',
                'needed' => '{1} :count needed|[2,*] :count needed',
                'nobody' => 'No one signed up yet',
                'signed_up_label' => 'Signed up',
            ],
            // Officer assignment and removal (#359) — shown only to a schedule admin
            // (server-gated via `can.assign` and each seat's `signup_id`).
            'assign' => [
                'place' => 'Place a member',
                'title' => 'Place a member on this shift',
                'search' => 'Search members…',
                'empty' => 'No members to place.',
                'remove' => 'Remove from shift',
                'confirm_remove' => 'Remove this member from the shift?',
            ],
            // Recording after the shift (#445, #652, ADR-0023 §5) — the seat-holder records how many
            // visitors they served, on their own Shift, from five minutes before it ends. The
            // Record shift button stays disabled until a number is typed; the server enforces the
            // rest. The messages carry the server’s refusals.
            'sign_out' => [
                // The Post-shift report section (#652, PRD #651) — one entry per seat under the
                // shift details. `record` is the first save's button: "Record shift", because "Sign
                // out" read as logging out of the site. `record_needs_count` explains the disabled
                // button; `count_help` asks for the viewer's own visitors only, against double counts.
                // `progress` and `recorded` are counted strings (`transChoice`, #668).
                'heading' => 'Post-shift report',
                'progress' => ':recorded of :total recorded',
                'you' => ':name (you)',
                'no_count' => 'No count yet',
                'count_label' => 'Visitors served',
                'count_help' => 'Count only the visitors you served.',
                'count_help_correcting' => 'Count only the visitors :name served.',
                'record' => 'Record shift',
                'record_needs_count' => 'Type the number of visitors to record the shift.',
                'record_needs_provenance' => 'Type the number of visitors and all five origins to record the shift.',
                'change' => 'Change',
                'placeholder' => 'Number',
                'recorded' => ':count visitor|:count visitors',
                'count_required' => 'Enter the number of visitors.',
                'whole_number' => 'Enter a whole number of visitors.',
                'not_negative' => 'The number of visitors cannot be negative.',
                // The Officer's correction (#450, #653, ADR-0023 §5) — Change on every entry in the
                // Post-shift report, with no deadline. `correcting` names whose seat is open so a
                // correction is never mistaken for the viewer's own. `save` and `cancel` close any
                // reopened form, a correction or the viewer's own Change.
                'correcting' => 'Correcting :name’s visitors',
                'save' => 'Save changes',
                'save_needs_count' => 'Type the number of visitors to save your changes.',
                'save_needs_provenance' => 'Type the number of visitors and all five origins to save your changes.',
                'cancel' => 'Cancel',
                // After a save (#668): "Saved." beside the entry, and the hint on another entry's
                // Change while the open form has unsaved changes.
                'saved' => 'Saved.',
                'change_blocked' => 'Save or cancel your changes first.',
                // Who last saved an entry and when (#654) — the seat-holder or an officer's
                // correction. `:time` is the org wall clock, in the viewer's locale.
                'last_edited' => 'Last edited by :name · :time',
                // The optional comment on the viewer's own entry (#655). Only its author and a
                // schedule admin read it; an officer's correction has no comment box.
                'comment_label' => 'Comment (optional)',
                'comment_help' => 'Visitor questions, how the shift went, or anything you noticed on the floor',
                'comment_max' => 'The comment can be at most 2,000 characters.',
                'comment_count' => ':count of :max characters',
                'comment_officer' => 'Only the volunteer can write a comment on their entry.',
                // The tour-leading second box (#447, ADR-0023 §2) — visitors served outside the
                // tour, optional. The label says "outside the tour" so it is never confused with
                // the count beside it; `extra_recorded` reads in the Post-shift report summary.
                'extra_label' => 'Visitors served outside the tour',
                'extra_placeholder' => 'Optional',
                'extra_recorded' => ':count outside the tour',
                'extra_whole_number' => 'Enter a whole number of extra interactions.',
                'extra_not_negative' => 'The number of extra interactions cannot be negative.',
                // GDR's five visitor origins (#448, ADR-0023 §3) — the provenance split beside the
                // count, GDR alone. The five must sum to the count; `provenance_sum` names both
                // totals so the volunteer sees where the numbers disagree. The five labels carry
                // the French wording legacy has shown at sign-out since 2020.
                'provenance_heading' => 'Where the visitors came from',
                'provenance_france_europe' => 'France and Europe',
                'provenance_quebec' => 'Quebec',
                'provenance_toronto' => 'Toronto',
                'provenance_rest_of_canada' => 'Rest of Canada',
                'provenance_other_countries' => 'Other countries',
                'provenance_sum' => 'The five origins add up to :sum, but the visitor count is :count.',
                'provenance_required' => 'Enter a number for every origin.',
                'provenance_whole_number' => 'Enter a whole number of visitors.',
                'provenance_not_negative' => 'The number of visitors cannot be negative.',
            ],
        ],
        // My sign-ups (#449, PRD #443, ADR-0023 §5) — the outstanding-shifts panel: the
        // viewer's own upcoming Shifts plus any past Shift inside the 28-day window still owed a
        // number. It crosses Schedules, so the subtitle names what it reaches; absent, not empty,
        // when there is nothing to show.
        'mine' => [
            'aria_label' => 'My sign-ups',
            'heading' => 'My sign-ups',
            'toggle' => 'Show or hide My sign-ups',
            'subtitle' => 'Your upcoming shifts, and any recent shift that still needs a visitor count.',
            // A Group that collects no count lists upcoming Shifts only (#865).
            'subtitle_upcoming' => 'Your upcoming shifts.',
        ],
        // Calendar (#360) — the month-grid view and its day sheet.
        'calendar' => [
            'aria_label' => 'Calendar',
            'previous' => 'Previous month',
            'next' => 'Next month',
            'shift_count' => '{1} :count shift|[2,*] :count shifts',
        ],
        // Cross-Group open Shifts (#361, ADR-0021 §Sign-up) — other Groups' `open` Shifts the
        // reader discovers, always present but collapsed to a one-line band, always attributed
        // to their owning Group. `summary` heads the collapsed band; `show_all` / `hide_all` is
        // the master open/close-all; `chip` is the Calendar cell's compact count.
        'foreign' => [
            'summary' => '{1} :count more open to you — :group|[2,*] :count more open to you — :group',
            'show_all' => 'Open to me elsewhere',
            'hide_all' => 'Hide other groups’ shifts',
            'chip' => '+:count open',
        ],
    ],

    // Role labels — the Group's officers, by role (leadership at a glance).
    'role' => [
        'chair' => 'Chair',
        'secretary' => 'Secretary',
        'treasurer' => 'Treasurer',
        'scheduler' => 'Scheduler',
        'statistician' => 'Statistician',
        'vetting' => 'Vetting',
        'librarian' => 'Librarian',
        'booker' => 'Booker',
        // Synthetic label for the root DMV Group's executive leadership (President /
        // VPs), which carry no per-Group role row — see GroupController::leadership.
        'executive' => 'Executive',
    ],
];
