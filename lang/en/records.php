<?php

// The Member record (#917, ADR-0038 §3): the Records office's page for one Member. Chrome
// strings, translated like all chrome (ADR-0004). Mirrors lang/fr/records.php.
return [
    'title' => 'Member record',
    'members' => 'Members',
    'save' => 'Save',
    'none' => 'None',

    // The Member lists (#919, ADR-0038 §5).
    'list' => [
        'current' => 'Current',
        'resigned' => 'Resigned',
        'past' => 'Past',
        'deceased' => 'Deceased',
        'admin' => 'Admin',
        'donors' => 'Donors',
        'applicants' => 'Applicants',
    ],
    'column' => [
        'name' => 'Name',
        'category' => 'Category',
        'email' => 'Email',
        'phone' => 'Phone',
        'last_update' => 'Last update',
        'actions' => 'Actions',
    ],
    'action' => [
        'edit' => 'Edit',
        'photo' => 'Photo',
        'reinstate' => 'Reinstate',
        'delete' => 'Delete',
    ],
    'send_email' => 'Send email',
    // The Photo action (#922, ADR-0038 §3).
    'photo' => [
        'title' => 'Photo for :name',
        'file' => 'New photo',
        'public' => 'Show this photo to all Members',
        'cancel' => 'Cancel',
    ],
    'search' => 'Search',
    'search_last_name' => 'Search by last name',
    'list_empty' => 'No Members on this list.',
    'list_no_match' => 'No Members match that last name.',
    'previous' => 'Previous',
    'next' => 'Next',
    'page' => 'Page :current of :last',

    'section' => [
        'standing' => 'Standing',
        'identity' => 'Name and email',
        'contact' => 'Phones',
        'address' => 'Address',
        'rom' => 'ROM membership',
        'dues' => 'Dues',
        'awards' => 'Awards',
        'emergency' => 'Emergency contact',
        'renewal' => 'Renewal',
        'background' => 'Background',
        'languages' => 'Languages',
        'board' => 'Board positions',
        'notes' => 'Notes',
        'groups' => 'Memberships and roles',
    ],

    'field' => [
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email',
        'phone' => 'Primary phone',
        'alternate_phone' => 'Alternate phone',
        'business_phone' => 'Business phone',
        'address_street' => 'Street address',
        'address_city' => 'City',
        'address_province' => 'Province',
        'address_postal_code' => 'Postal code',
        'address_country' => 'Country',
        'membership_number' => 'Membership number',
        'membership_expiry' => 'Expiry',
        'membership_lifetime' => 'Life',
        'amount_paid' => 'Amount paid',
        'paid_through_year' => 'Paid-through year',
        'fee_category' => 'Fee category',
        'entry_year' => 'Entry year',
        'service_awards' => 'Service awards',
        'last_award_year' => 'Last award year',
        'next_award_year' => 'Next award year',
        'other_awards' => 'Other awards',
        'emergency_contact' => 'Emergency contact',
        'emergency_contact_number' => 'Emergency contact number',
        'newsletter_opt_in' => 'Newsletter',
        'code_of_conduct_year' => 'Code of conduct year',
        'renewal_year' => 'Renewal year',
        'renewal_status' => 'Renewal status',
        'renewal_placements' => 'Renewal placements',
        'renewal_other' => 'Other renewal placements',
        'record_form_placements' => 'Record form placements',
        'record_form_other' => 'Other record form placements',
        'mentor_name' => 'Mentor',
        'volunteer_experience' => 'Volunteer experience',
        'past_experience' => 'Past experience',
        'education' => 'Education',
        'new_note' => 'New note',
        'category' => 'Category',
        'status_date' => 'Status date',
        'last_sign_in_at' => 'Last sign-in',
        'sign_ins_count' => 'Sign-ins',
    ],

    'paid_through_add_year' => 'Add a year to the paid-through year',
    'award_years' => ':years years',
    'no_notes' => 'No notes yet.',

    // Member hours (#1151): the Member's hours in every Group over one fiscal year, read only.
    'hours' => [
        'title' => 'Member hours',
        'fiscal_year' => 'Fiscal year',
        'year' => 'Fiscal :year',
        'empty' => 'No hours in this fiscal year.',
    ],

    // The Category history (#920, ADR-0038 §4).
    'history' => [
        'title' => 'Category history',
        'category' => 'Category',
        'date' => 'Date',
        'departure_reason' => 'Departure reason',
        // The link beside the read-only Category (#1188).
        'change' => 'Change',
        'add' => 'Add entry',
        'remove' => 'Remove entry',
        'empty' => 'No entries yet.',
        'reinstate' => 'Reinstate',
        'choose' => 'Choose…',
    ],

    // The renewal placements on the Member record, read only (#1283).
    'placements' => [
        'read_only' => 'From the renewal form. The Member changes these when they renew.',
        'none' => 'No renewal placements saved.',
        'placement' => 'Placement',
        'position' => 'Position',
        'confirmed' => 'Confirmed',
        'not_confirmed' => 'Not confirmed',
        'other_none' => 'No other placements saved.',
    ],

    'add' => 'Add',
    'remove' => 'Remove',
    'add_award' => 'Add an award',
    'remove_award' => 'Remove :award',
    'no_awards' => 'No awards yet.',

    'languages' => [
        'add' => 'Add a language',
        'none' => 'No languages yet.',
        'language' => 'Language',
        'other_name' => 'Other language',
        'speaks' => 'Speaks',
        'reads' => 'Reads',
        'writes' => 'Writes',
        'remove' => 'Remove :language',
        'name' => [
            'en' => 'English',
            'fr' => 'French',
            'asl' => 'American Sign Language',
            'lsq' => 'Langue des signes du Québec',
            'other' => 'Other',
        ],
    ],

    // Add member (#1215, ADR-0038 §5).
    'add' => [
        'button' => 'Add member',
        'title' => 'Add member',
        'category' => 'Category',
        'matches' => 'Already in the records',
        'open' => 'Open record',
        'submit' => 'Add member',
        'cancel' => 'Cancel',
    ],

    // Delete (#921, ADR-0038 §6).
    'delete' => [
        'title' => 'Delete :name',
        'confirm_last_name' => 'Type the last name to confirm',
        'submit' => 'Delete',
        'cancel' => 'Cancel',
        'last_name_mismatch' => 'The last name does not match.',
        'has_hours' => 'This Member has Hours records and cannot be deleted. Use Remove personal data instead.',
        'hosts_invitation' => 'This Member hosts an Invitation and cannot be deleted.',
    ],

    // Remove personal data (#921, ADR-0038 §6).
    'remove_personal_data' => [
        'title' => 'Remove personal data',
        'year' => 'Status date before 1 January of',
        'preview' => 'Preview',
        'members' => 'Resigned or Deceased Members: :count',
        'applicants' => 'Applicants: :count',
        'total' => 'Total: :count',
        'confirm_count' => 'Type the total to confirm',
        'submit' => 'Remove personal data',
        'count_mismatch' => 'The number does not match.',
    ],

    'board' => [
        'add' => 'Add a board position',
        'none' => 'No board positions yet.',
        'position' => 'Position',
        'years' => 'Years',
        'remove' => 'Remove :position',
    ],
];
