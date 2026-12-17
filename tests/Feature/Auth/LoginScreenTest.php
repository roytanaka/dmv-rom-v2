<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

// Pins the server-observable properties of the redesigned login (#157): component name and bilingual string resolution.
class LoginScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_renders_the_redesigned_component(): void
    {
        $this->get('/login')->assertInertia(
            fn (Assert $page) => $page->component('auth/Login')->where('canResetPassword', true)
        );
    }

    public function test_framework_auth_messages_are_preserved(): void
    {
        // Adding lang/{en,fr}/auth.php must not shadow Laravel's own auth keys,
        // or login-failure / password-confirmation messages break.
        $this->assertSame('These credentials do not match our records.', __('auth.failed', [], 'en'));
        $this->assertSame('The provided password is incorrect.', __('auth.password', [], 'en'));
    }
}
