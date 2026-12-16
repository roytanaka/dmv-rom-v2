<?php

// Settings chrome strings (English) — the Settings → Profile / Password surface
// (#229, PRD #228). Migrated out of the Vue components so the pages translate and
// a French Member stays in French (ADR-0008). Source of truth for both PHP (__())
// and Vue (laravel-vue-i18n `trans`). Mirrors lang/fr/settings.php key-for-key.
return [
    // Settings shell (layouts/settings/Layout.vue).
    'title' => 'Settings',
    'description' => 'Manage your profile and account settings',
    'nav' => [
        'profile' => 'Profile',
        'password' => 'Password',
        'skills' => 'Skills',
    ],

    // Settings → Profile page.
    'profile' => [
        'title' => 'Profile settings',
        'heading' => 'Profile information',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'email' => 'Email address',
        // Contact record (#232) — three phones and a structured home address.
        'contact_heading' => 'Contact details',
        'contact_description' => 'Phone numbers are shown to your Group officers; your home address is visible only to you and DMV Records.',
        'phone' => 'Primary phone',
        'alternate_phone' => 'Alternate phone',
        'business_phone' => 'Business phone',
        'address_heading' => 'Home address',
        'address_street' => 'Street address',
        'address_city' => 'City',
        'address_province' => 'Province',
        'address_postal_code' => 'Postal code',
        'address_country' => 'Country',
        // The Records fields a Member sees about themself (#917, ADR-0038 §3).
        'membership_heading' => 'ROM membership',
        'paid_through_year' => 'Paid-through year',
        'renewal_year' => 'Renewal year',
        'payment_pending' => 'renewed, payment pending',
        'last_award_year' => 'Last award',
        'membership_expiry' => 'ROM membership expiry',
        'membership_lifetime' => 'Life',
        // Profile photo (#233). Public once uploaded; optional (no photo = initials).
        'photo' => 'Profile photo',
        'photo_hint' => 'JPG, PNG, or WebP, up to 5 MB. Cropped to a square automatically.',
        'photo_error_heic' => 'HEIC photos (the iPhone default) aren’t supported. On your phone, re-save or export the picture as JPG and upload that.',
        'photo_error_unsupported' => 'That file type isn’t supported. Please upload a JPG, PNG, or WebP image.',
        'photo_error_too_large' => 'That image is too large. Please upload a photo under :max MB.',
        'photo_remove' => 'Remove photo',
        'photo_public' => 'Show my photo to other Members',
        'current_password' => 'Current password',
        'current_password_hint' => 'Confirm your current password to change your email address.',
        // The section index and Save bar (#1080).
        'sections' => 'Sections',
        'has_problem' => 'Has a problem',
        'save_changes' => 'Save changes',
        'discard' => 'Discard',
        'problems' => '{1} :count problem to fix before you save|[2,*] :count problems to fix before you save',
        'saved' => 'Saved.',
    ],

    // Settings → Skills page. Chrome only — category and skill names render as authored
    // (content, single-language per the bilingual boundary).
    'skills' => [
        'title' => 'Skills',
        'heading' => 'Skills',
        'description' => 'Choose every skill you are willing to use for DMV/ROM. Your selections are confidential — visible only to you and DMV Records, never to other volunteers.',
        'empty' => 'No skills are available to choose from yet.',
        'save' => 'Save',
        'saved' => 'Saved.',
    ],

    // Settings → Password page.
    'password' => [
        'title' => 'Password settings',
        'heading' => 'Update password',
        'description' => 'Ensure your account is using a long, random password to stay secure',
        'current_password' => 'Current password',
        'new_password' => 'New password',
        'confirm_password' => 'Confirm password',
        'save' => 'Save password',
        'saved' => 'Saved',
    ],
];
