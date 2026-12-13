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

    public function test_login_chrome_resolves_in_english(): void
    {
        $this->assertSame('Sign in', __('auth.login.heading', [], 'en'));
        $this->assertSame('Forgot your password?', __('auth.login.forgot', [], 'en'));
        $this->assertSame('email the office', __('auth.login.help_email', [], 'en'));
        $this->assertSame('Remember me', __('auth.login.remember', [], 'en'));
    }

    public function test_login_chrome_resolves_in_french(): void
    {
        $this->assertSame('Connexion', __('auth.login.heading', [], 'fr'));
        $this->assertSame('Mot de passe oublié?', __('auth.login.forgot', [], 'fr'));
        $this->assertSame('écrivez au bureau', __('auth.login.help_email', [], 'fr'));
        $this->assertSame('Se souvenir de moi', __('auth.login.remember', [], 'fr'));
    }

    public function test_reception_phone_interpolates_into_the_help_text(): void
    {
        $this->assertStringContainsString(
            '(416) 586-8097',
            __('auth.login.help_before', ['phone' => '(416) 586-8097'], 'en')
        );
    }

    public function test_remember_me_checkbox_takes_its_accessible_name_from_the_translation(): void
    {
        // radix-vue names the checkbox from its <label>'s innerText once, at mount, before
        // the translations load, so it caches the raw key (#989). An explicit aria-label
        // bound to trans() wins and stays reactive. The strings themselves are pinned above.
        $source = file_get_contents(resource_path('js/pages/auth/Login.vue'));

        $this->assertMatchesRegularExpression(
            '/<Checkbox\s[^>]*id="remember"[^>]*:aria-label="trans\(\'auth\.login\.remember\'\)"/',
            $source,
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
