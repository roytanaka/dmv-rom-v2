<?php

// The Emergency information page (#1208, ADR-0038 §4): Security's and Records' read-only list of
// the Current Members' phones and emergency contacts.
return [
    'title' => 'Emergency information',
    'search_last_name' => 'Search by last name',
    'print' => 'Print',
    'empty' => 'No Current Members.',
    'no_match' => 'No Members match that last name.',
    'contact_line' => 'Emergency contact: :name',
    'column' => [
        'name' => 'Name',
        'phone' => 'Primary phone',
        'alternate_phone' => 'Alternate phone',
        'business_phone' => 'Business phone',
        'emergency_contact' => 'Emergency contact',
        'emergency_contact_number' => 'Emergency contact number',
    ],
];
