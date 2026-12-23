<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Invitations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {--email=}';

    protected $description = 'Invite the first administrator or resend their pending invitation';

    public function handle(Invitations $invites): int
    {
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Administrator email'))));
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:254|unique:users'])->fails()) {
            $this->error('Provide a valid unused email address.');

            return self::FAILURE;
        }

        return Cache::lock('first-admin', 60)->block(5, function () use ($email, $invites) {
            if (User::where('is_admin', true)->exists() || DB::table('invitations')->where('admin', true)
                ->where('expires_at', '>', now())->where('email', '!=', $email)->exists()) {
                $this->error('The first administrator has already been created or invited.');

                return self::FAILURE;
            }
            $invites->send($email, null, true);
            $this->info('Administrator invitation sent. Enroll in two-factor authentication after signing in.');

            return self::SUCCESS;
        });
    }
}
