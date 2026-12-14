<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator as ValidatorInstance;

class CreateFirstAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * No arguments or options are accepted: role and status must never come
     * from command-line input.
     *
     * @var string
     */
    protected $signature = 'idlemach:create-admin';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the first Admin account from a protected console-only workflow';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // This command is console-only and refuses to create a second admin, but
        // it does not claim atomic protection against concurrent executions.
        if ($this->adminAlreadyExists()) {
            $this->error('An Admin account already exists. No account was created or modified.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Admin name'));
        $email = Str::lower(trim((string) $this->ask('Admin email')));

        $detailsValidator = Validator::make([
            'name' => $name,
            'email' => $email,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
        ]);

        if ($detailsValidator->fails()) {
            $this->reportValidationErrors($detailsValidator, 'The supplied Admin details are invalid.');

            return self::FAILURE;
        }

        // Hidden prompts and confirmation; the password is never echoed.
        $password = (string) $this->secret('Admin password');
        $passwordConfirmation = (string) $this->secret('Confirm admin password');

        $passwordValidator = Validator::make([
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'password' => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
        ], [
            'password.confirmed' => 'The password confirmation does not match.',
        ]);

        if ($passwordValidator->fails()) {
            $this->reportValidationErrors($passwordValidator, 'The Admin password is invalid.');

            return self::FAILURE;
        }

        try {
            $outcome = DB::transaction(function () use ($name, $email, $password): array {
                // Re-check inside the transaction to reduce accidental duplicates,
                // but this is not a complete concurrency guarantee.
                // Limitation: without a database uniqueness constraint or row lock
                // on an admin marker, two concurrent executions could both pass
                // the existence check and insert separate admin accounts.
                if ($this->adminAlreadyExists()) {
                    return ['error' => 'admin_exists'];
                }

                // role and status are assigned only from trusted constants.
                // They are not fillable and are never read from user input.
                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                ]);

                $user->role = User::ROLE_ADMIN;
                $user->status = User::STATUS_ACTIVE;
                $user->save();

                return ['user' => $user];
            });
        } catch (QueryException) {
            // Do not print the exception message: query bindings may contain
            // the submitted password.
            $this->error('The Admin account could not be created. The email address may already be in use.');

            return self::FAILURE;
        }

        if (isset($outcome['error'])) {
            $this->error('An Admin account was created while this command was running. No account was created or modified.');

            return self::FAILURE;
        }

        $this->info('Admin account created successfully.');
        $this->line('Email: '.$outcome['user']->email);

        return self::SUCCESS;
    }

    /**
     * Determine whether an Admin account already exists, regardless of status.
     */
    private function adminAlreadyExists(): bool
    {
        return User::query()->where('role', User::ROLE_ADMIN)->exists();
    }

    /**
     * Print validation failures without ever echoing submitted secret values.
     */
    private function reportValidationErrors(ValidatorInstance $validator, string $summary): void
    {
        $this->error($summary);

        foreach ($validator->errors()->all() as $message) {
            $this->line(' - '.$message);
        }
    }
}
