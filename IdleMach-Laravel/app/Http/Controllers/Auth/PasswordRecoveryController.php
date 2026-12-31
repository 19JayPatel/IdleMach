<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RecoveryRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class PasswordRecoveryController extends Controller
{
    public function send(RecoveryRequest $request): RedirectResponse
    {
        // Never allow reset links to reach the development log or a log fallback.
        $mailer = config('mail.default');
        if (in_array(config("mail.mailers.$mailer.transport"), ['log', 'failover'], true)) {
            return back()->withErrors(['email' => 'Password recovery is unavailable. Please contact support.']);
        }

        $email = $request->validated('email');
        // Keep mail transport latency out of the public response.
        \Illuminate\Support\defer(static function () use ($email): void {
            try {
                Password::sendResetLink(['email' => $email, 'status' => User::STATUS_ACTIVE]);
            } catch (Throwable) {
                Log::error('Password recovery delivery failed.');
            }
        });

        return back()->with('status', 'If your account is eligible, we will send a reset link. Check your inbox and spam folder.');
    }

    public function edit(Request $request, string $token): Response
    {
        return response()->view('public.recovery', [
            'token' => $token,
            'email' => (string) $request->string('email'),
        ])->withHeaders(['Referrer-Policy' => 'same-origin', 'Cache-Control' => 'no-store']);
    }

    public function update(RecoveryRequest $request): RedirectResponse
    {
        $credentials = $request->validated() + ['status' => User::STATUS_ACTIVE];

        $result = DB::transaction(static function () use ($credentials): string {
            // Serialize verification and consumption of the same reset link.
            User::where('email', $credentials['email'])->lockForUpdate()->first();

            return Password::reset($credentials, static function (User $user, string $password): void {
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                $user->saveOrFail();
                event(new PasswordReset($user));
            });
        });

        if ($result !== Password::PASSWORD_RESET) {
            return redirect()->route('password.request')->withErrors(['email' => 'This link is invalid or expired. Request a new link.']);
        }

        return redirect()->route('login')->with('status', 'Password reset successfully. Log in with your new password.');
    }
}
