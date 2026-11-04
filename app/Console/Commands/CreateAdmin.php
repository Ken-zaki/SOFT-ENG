<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('sinag:create-admin {email} {name?}')]
#[Description('Create or update a SINAG administrator')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $validation = Validator::make(
            ['email' => $email],
            ['email' => ['required', 'email']],
        );

        if ($validation->fails()) {
            $this->error('A valid email address is required.');

            return self::FAILURE;
        }

        $password = $this->secret('Password');
        if ($password === null || mb_strlen($password) < 10) {
            $this->error('The password must be at least 10 characters.');

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $this->argument('name') ?? ($user->exists ? $user->name : str($email)->before('@')->toString());
        $user->role = 'admin';
        $user->password = $password;
        $user->save();

        $this->info($user->wasRecentlyCreated ? 'Admin user created.' : 'Admin user updated.');

        return self::SUCCESS;
    }
}
