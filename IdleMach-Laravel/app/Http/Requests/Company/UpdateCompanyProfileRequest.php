<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateCompanyProfileRequest extends FormRequest
{
    /**
     * Only the real, owner-editable companies columns are accepted.
     *
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'company_name',
        'gst_number',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'pincode',
        'description',
    ];

    /**
     * Only an active owner with their own company may submit this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->isOwner()
            && $user->company instanceof Company;
    }

    /**
     * Normalize nullable and ordinary text values before validation.
     */
    protected function prepareForValidation(): void
    {
        $prepared = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);

                if (($field === 'gst_number' || $field === 'description') && $value === '') {
                    $value = null;
                }

                if ($field === 'email' && $value !== null) {
                    $value = Str::lower($value);
                }
            }

            $prepared[$field] = $value;
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * Validation rules matching the real companies table constraints.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        /** @var Company $company */
        $company = $user->company;

        return [
            'company_name' => ['required', 'string', 'max:255'],
            'gst_number' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('companies', 'gst_number')->ignore($company->getKey()),
            ],
            'phone' => ['required', 'string', 'regex:/^[0-9+ ]{7,20}$/'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'address' => ['required', 'string', 'max:2000'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
            'pincode' => ['required', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company_name.required' => 'Enter the company name.',
            'gst_number.unique' => 'This GST number is already registered to another company.',
            'phone.regex' => 'Enter a valid phone number.',
            'address.required' => 'Enter the company address.',
            'city.required' => 'Enter the company city.',
            'state.required' => 'Enter the company state.',
            'pincode.required' => 'Enter the company pincode.',
        ];
    }
}
