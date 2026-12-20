<?php

namespace App\Http\Requests\Concerns;

use App\Support\FeedbackIdentity;

/**
 * The Tester's name on a Feedback item or comment (ADR-0029, ADR-0035 §8). On staging and local
 * logins are shared, so the Tester types it. On Beta ({@see FeedbackIdentity::usesAccountIdentity()},
 * #1186) each Tester signs in as themselves, so the name is the account's real name and anything
 * typed is replaced, the same way the Follower's address is the account's email there.
 */
trait NamesFeedbackTester
{
    protected function prepareForValidation(): void
    {
        if (FeedbackIdentity::usesAccountIdentity() && $this->user() !== null) {
            $this->merge(['tester_name' => mb_substr($this->user()->fullName(), 0, 100)]);
        }
    }
}
