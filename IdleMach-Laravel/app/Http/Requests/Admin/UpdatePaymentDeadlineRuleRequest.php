<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentDeadlineRule;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class UpdatePaymentDeadlineRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $rule = $this->route('rule');

        return $user instanceof User
            && $user->isActive()
            && $user->isAdmin()
            && $rule instanceof PaymentDeadlineRule;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'min_amount' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'max_amount' => ['nullable', 'numeric', 'gte:min_amount', 'max:9999999999.99'],
            'deadline_minutes' => ['required', 'integer', 'min:1', 'max:525600'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        throw (new ValidationException($validator))
            ->errorBag('businessRule')
            ->redirectTo(route('admin.business-rules'));
    }
}
