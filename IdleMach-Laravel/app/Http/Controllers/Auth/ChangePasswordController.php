<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;

class ChangePasswordController extends Controller
{
    /**
     * Change the authenticated user's own password.
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        // The User model's "hashed" cast stores this as a secure password hash.
        // Only the authenticated user's password is written.
        $user->password = $validated['new_password'];
        $user->save();

        RateLimiter::clear($request->throttleKey($user));
        $request->session()->regenerate();

        $profileRoute = match (true) {
            $user->isAdmin() => 'admin.profile',
            $user->isOwner() => 'owner.profile',
            $user->isBuyer() => 'buyer.profile',
        };

        return redirect()->route($profileRoute)
            ->with('password_status', 'Password changed successfully.');
    }
}
