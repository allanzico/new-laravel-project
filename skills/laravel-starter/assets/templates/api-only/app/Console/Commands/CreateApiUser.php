<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateApiUser extends Command
{
    protected $signature = 'app:create-api-user';

    protected $description = 'Create a local API account without a default password';

    public function handle(): int
    {
        $data = ['name' => $this->ask('Name'), 'email' => strtolower((string) $this->ask('Email')),
            'password' => $this->secret('Password (minimum 12 characters)')];
        Validator::make($data, ['name' => 'required|string|max:100', 'email' => 'required|email|unique:users',
            'password' => 'required|string|min:12'])->validate();
        $user = User::forceCreate($data + ['email_verified_at' => now()]);
        Audit::record('account.create', null, 'user:'.$user->id);

        return self::SUCCESS;
    }
}
