<?php

namespace App\Http\Requests\Profile;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Only authenticated users may submit a profile update.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * Normalize the email before validation so uniqueness is checked on the
     * exact value that will be stored.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('email')) {
            return;
        }

        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge([
                'email' => Str::lower(trim($email)),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Only name and email are accepted. Role, status, password and
     * email_verified_at are deliberately absent and are never returned by
     * validated().
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->getKey()),
            ],
            'current_password' => [
                Rule::requiredIf($this->emailIsChanging()),
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (! $this->emailIsChanging() || ! is_string($value) || $value === '') {
                        return;
                    }

                    if (! Hash::check($value, $user->password)) {
                        $fail('The current password is incorrect.');
                    }
                },
            ],
        ];
    }

    /**
     * Get custom messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password to change your email address.',
        ];
    }

    /**
     * Determine whether the submitted email differs from the stored email.
     */
    private function emailIsChanging(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $email = $this->input('email');

        if (! is_string($email)) {
            return false;
        }

        return Str::lower(trim($email)) !== Str::lower((string) $user->email);
    }
}
