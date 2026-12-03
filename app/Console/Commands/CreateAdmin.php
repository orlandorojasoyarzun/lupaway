<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    // No password option on purpose: arguments end up in the shell history.
    protected $signature = 'lupaway:create-admin';

    protected $description = 'Create an admin account (the only way to create one)';

    public function handle(): int
    {
        $name = (string) $this->ask('Name');
        $email = mb_strtolower(trim((string) $this->ask('Email')));
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', 'confirmed', Password::default()],
            ],
        );

        $validator->after(function ($validator) use ($email) {
            // Compare case-insensitively so a differently written email is still a duplicate.
            if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
                $validator->errors()->add('email', 'That email is already registered. Existing users are never promoted.');
            }
        });

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        // role is not mass assignable, so it is set explicitly here.
        $user = (new User)->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => UserRole::Admin,
            'email_verified_at' => now(),
        ]);
        $user->save();

        $this->info("Admin {$email} created.");

        return self::SUCCESS;
    }
}
