<?php

namespace Tests\Feature\Auth;

use App\Enums\Category;
use App\Models\Member;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = Member::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    /**
     * The Beta mail-off switch holds Notices and composer mail, never account email (#1281).
     */
    public function test_reset_password_link_is_sent_while_the_beta_mail_switch_is_on()
    {
        config(['mail.daily_pass_off' => true]);
        Notification::fake();

        $user = Member::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    /**
     * "Forgot password" sends a link only to a Member who can sign in (#1179, ADR-0035 §7).
     *
     * @return array<string, array{Category, bool}>
     */
    public static function categories(): array
    {
        $cannot = [Category::Resigned, Category::Withdrawn, Category::Deceased];
        $cases = [];

        foreach (Category::cases() as $category) {
            $cases[$category->value] = [$category, ! in_array($category, $cannot, true)];
        }

        return $cases;
    }

    #[DataProvider('categories')]
    public function test_reset_link_goes_only_to_a_member_who_can_sign_in(Category $category, bool $canSignIn)
    {
        Notification::fake();

        $user = Member::factory()->create(['category' => $category]);

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', __('A reset link will be sent if the account exists.'));

        if ($canSignIn) {
            Notification::assertSentTo($user, ResetPassword::class);
        } else {
            Notification::assertNothingSent();
        }
    }

    public function test_reset_link_goes_to_a_member_who_has_never_chosen_a_password()
    {
        Notification::fake();

        $user = Member::factory()->category(Category::Donor)->firstSignIn()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_an_unknown_email_gets_the_same_message()
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', __('A reset link will be sent if the account exists.'));

        Notification::assertNothingSent();
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = Member::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = Member::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            $this->assertTrue(Hash::check('a-new-password', $user->fresh()->password));

            return true;
        });
    }
}
