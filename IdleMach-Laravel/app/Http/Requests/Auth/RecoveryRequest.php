<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RecoveryRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = ['email' => ['required', 'string', 'email', 'max:255']];

        if ($this->routeIs('password.update')) {
            $rules['token'] = ['required', 'string', 'max:255'];
            $rules['password'] = ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()];
        }

        return $rules;
    }
}
