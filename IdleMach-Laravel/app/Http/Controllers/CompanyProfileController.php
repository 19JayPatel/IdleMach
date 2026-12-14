<?php

namespace App\Http\Controllers;

use App\Http\Requests\Company\UpdateCompanyProfileRequest;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CompanyProfileController extends Controller
{
    /**
     * Update the authenticated owner's own company record.
     */
    public function update(UpdateCompanyProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->company;

        abort_unless($company instanceof Company, 404, 'Company profile not found.');

        // Reuse the existing ownership policy; admins may view but never edit.
        Gate::authorize('update', $company);

        $validated = $request->validated();

        // Only real companies columns are written. user_id, logo_path and
        // timestamps are never read from the request.
        $company->company_name = $validated['company_name'];
        $company->gst_number = $validated['gst_number'] ?? null;
        $company->phone = $validated['phone'];
        $company->email = $validated['email'];
        $company->address = $validated['address'];
        $company->city = $validated['city'];
        $company->state = $validated['state'];
        $company->pincode = $validated['pincode'];
        $company->description = $validated['description'] ?? null;
        $company->save();

        return redirect()->route('owner.company-profile')
            ->with('company_status', 'Company profile updated successfully.');
    }
}
