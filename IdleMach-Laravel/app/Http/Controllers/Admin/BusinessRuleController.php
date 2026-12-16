<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Http\Requests\Admin\UpdatePaymentDeadlineRuleRequest;
use App\Models\PaymentDeadlineRule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class BusinessRuleController extends Controller
{
    public function index(): View
    {
        $rules = PaymentDeadlineRule::query()
            ->orderBy('min_amount')
            ->orderBy('id')
            ->get();

        return view('admin.business-rules', [
            'rules' => $rules,
        ]);
    }

    public function update(UpdatePaymentDeadlineRuleRequest $request, PaymentDeadlineRule $rule): RedirectResponse
    {
        $validated = $request->validated();

        $rule->forceFill([
            'min_amount' => $validated['min_amount'],
            'max_amount' => $validated['max_amount'] !== null && $validated['max_amount'] !== '' ? $validated['max_amount'] : null,
            'deadline_minutes' => $validated['deadline_minutes'],
            'is_active' => $request->boolean('is_active'),
        ])->save();

        return redirect()
            ->route('admin.business-rules')
            ->with('admin_business_rule_status', 'Payment deadline rule updated successfully.');
    }
}
