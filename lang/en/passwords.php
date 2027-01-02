<?php

// The password broker's results (English), read as __($status) by Forgot password and Reset
// password (#1284). Laravel's keys; French in lang/fr/passwords.php, mirrored key for key.
return [
    'reset' => 'Your password has been reset.',
    'sent' => 'A reset link will be sent if the account exists.',
    'throttled' => 'Please wait before retrying.',
    'token' => 'This reset link has expired or was already used. Ask for a new one.',
    'user' => 'We can’t find a member with that email address.',
];
