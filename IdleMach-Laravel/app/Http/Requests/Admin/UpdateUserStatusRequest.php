<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateUserStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $target = $this->route('user');

        return $user instanceof User
            && $user->isActive()
            && $user->isAdmin()
            && $target instanceof User;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['bail', 'required', 'string', Rule::in([User::STATUS_ACTIVE, User::STATUS_BLOCKED])],
            'return_search' => ['nullable', 'string', 'max:100'],
            'return_role' => ['nullable', 'string', 'max:20'],
            'return_status_filter' => ['nullable', 'string', 'max:20'],
        ];
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        throw (new ValidationException($validator))
            ->errorBag('userStatus')
            ->redirectTo($this->redirectUrl());
    }

    private function redirectUrl(): string
    {
        $target = $this->route('user');
        $id = $target instanceof User ? $target->getKey() : null;

        return route('admin.users', array_filter([
            'search' => $this->input('return_search'),
            'role' => $this->input('return_role'),
            'status' => $this->input('return_status_filter'),
            'user' => $id,
        ], fn ($v) => $v !== null && $v !== ''));
    }
}
