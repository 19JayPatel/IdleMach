<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    /**
     * Only authenticated users may submit a password change.
     */
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Only the three password fields are accepted. Role, status, email and
     * name are deliberately absent and are never returned by validated().
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'current_password' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    $key = $this->throttleKey($user);

                    if (RateLimiter::tooManyAttempts($key, 5)) {
                        $seconds = RateLimiter::availableIn($key);

                        $fail('Too many password attempts. Please try again in '.$seconds.' seconds.');

                        return;
                    }

                    if (! Hash::check($value, $user->password)) {
                        RateLimiter::hit($key, 60);

                        $fail('The current password is incorrect.');
                    }
                },
            ],
            'new_password' => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
                'same:confirm_password',
            ],
            'confirm_password' => ['required', 'string'],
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
            'current_password.required' => 'Enter your current password.',
            'new_password.same' => 'The new password confirmation does not match.',
        ];
    }

    /**
     * The rate limiter key for incorrect current-password attempts.
     */
    public function throttleKey(User $user): string
    {
        return Str::transliterate('password-change|'.$user->getKey().'|'.$this->ip());
    }
}
