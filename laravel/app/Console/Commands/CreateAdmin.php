<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'redecor:create-admin {email} {--name=} {--password-env= : Read the password from this environment variable instead of asking}';

    protected $description = 'Create an administrator, or give one a new password';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $password = (string) ($this->option('password-env') ? getenv($this->option('password-env')) : $this->secret('Password (12 characters or more)'));
        $check = Validator::make(compact('email', 'password'), ['email' => ['required', 'email'], 'password' => ['required', Password::default()]]);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $line) {
                $this->error($line);
            }

            return self::FAILURE;
        }
        $user = User::firstOrNew(['email' => $email]);
        $user->fill(['name' => $this->option('name') ?: ($user->name ?: 'Admin'), 'password' => $password, 'role' => 'admin', 'is_active' => true])->save();
        $this->info($user->wasRecentlyCreated ? 'Administrator created.' : 'Password changed. Other sessions were closed.');

        return self::SUCCESS;
    }
}
