<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function payload(User $user, string $token): array
    {
        return ['email' => $user->email, 'token' => $token, 'password' => 'NewPass9!', 'password_confirmation' => 'NewPass9!'];
    }

    public function test_mailed_link_resets_once_and_rotates_remember_token(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active']);
        $this->get(route('login'))->assertSee(route('password.request'));
        $this->get(route('password.request'))->assertOk()->assertSee(route('password.email'));
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $notice = Notification::sent($user, ResetPassword::class)->sole();
        $url = $notice->toMail($user)->actionUrl;
        $this->assertStringStartsWith(config('app.url').'/reset-password/', $url);
        $this->get($url)->assertOk()->assertSee($notice->token)->assertSee($user->email);
        $data = $this->payload($user, $notice->token);
        $this->post(route('password.update'), $data)->assertRedirectToRoute('login')->assertSessionHas('status');
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
        $this->assertNotSame($user->remember_token, $user->fresh()->remember_token);
        $this->assertGuest();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->post(route('password.update'), $data)->assertSessionHasErrors('email');
    }

    public function test_invalid_expired_and_wrong_account_tokens_fail(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $token = Password::createToken($user);
        $this->post(route('password.update'), $this->payload($user, 'invalid'))->assertSessionHasErrors('email');
        $this->post(route('password.update'), $this->payload($other, $token))->assertSessionHasErrors('email');
        $this->travel(61)->minutes();
        $this->post(route('password.update'), $this->payload($user, $token))->assertSessionHasErrors('email');
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertSame($other->password, $other->fresh()->password);
    }

    public function test_validation_preserves_token(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $data = $this->payload($user, Password::createToken($user));
        $this->post(route('password.email'), ['email' => 'bad'])->assertSessionHasErrors('email');
        $this->post(route('password.update'), ['password_confirmation' => 'wrong'] + $data)->assertSessionHasErrors('password');
        $this->post(route('password.update'), ['password' => 'weak', 'password_confirmation' => 'weak'] + $data)->assertSessionHasErrors('password');
        $this->assertTrue(Password::tokenExists($user, $data['token']));
    }

    public function test_responses_are_uniform_and_requests_are_limited(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active']);
        $blocked = User::factory()->create(['status' => 'blocked']);
        $message = null;
        foreach ([$user->email, $blocked->email, 'unknown@example.org', $user->email, $user->email] as $email) {
            $this->post(route('password.email'), compact('email'))->assertRedirect()->assertSessionHas('status');
            $message ??= session('status');
            $this->assertSame($message, session('status'));
        }
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertNothingSentTo($blocked);
        $this->post(route('password.email'), compact('email'))->assertTooManyRequests();
    }

    public function test_log_mailer_never_receives_reset_tokens(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->create(['status' => 'active']);
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }
}
