<?php

namespace App\Http\Controllers;

use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class ProfileController extends Controller
{
    /**
     * Update the authenticated user's own name and email address.
     */
    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        // Only these two columns are written. role, status, password and
        // email_verified_at are never read from the request.
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->save();

        $profileRoute = match (true) {
            $user->isAdmin() => 'admin.profile',
            $user->isOwner() => 'owner.profile',
            $user->isBuyer() => 'buyer.profile',
        };

        return redirect()->route($profileRoute)
            ->with('status', 'Profile updated successfully.');
    }
}
