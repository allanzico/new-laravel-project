<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\InboxMessage;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Invitations
{
    public function send(string $email, ?User $actor = null, bool $admin = false): void
    {
        $email = strtolower($email);
        if (User::whereEmail($email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This user already has an account.']);
        }
        $token = Str::random(64);
        DB::transaction(function () use ($token, $email, $actor, $admin) {
            DB::table('invitations')->updateOrInsert(['email' => $email], [
                'digest' => hash('sha256', $token), 'admin' => $admin,
                'expires_at' => now()->addHours(config('starter.invite_hours')),
            ]);
            Audit::record($admin ? 'admin.invite' : 'invite', $actor?->id, 'invitation:'.DB::table('invitations')->where('email', $email)->value('id'));
        });
        // The raw invitation is only sent by mail, never persisted in the queue.
        $link = route('invitation.show', ['token' => $token]);
        Mail::raw('You have been invited to '.config('app.name').".\n\nChoose a password to join\n$link\n\nThis invitation expires in ".config('starter.invite_hours').' hours.',
            fn (Message $message) => $message->to($email)->subject('Your invitation'));
    }

    public function accept(string $token, string $name, string $password): User
    {
        return DB::transaction(function () use ($token, $name, $password) {
            $row = DB::table('invitations')->where('digest', hash('sha256', $token))
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_if(! $row, 410);
            $user = User::forceCreate(['name' => $name, 'email' => $row->email, 'password' => $password,
                'email_verified_at' => now(), 'is_admin' => $row->admin]);
            DB::table('invitations')->where('id', $row->id)->delete();
            Audit::record('invitation.accept', $user->id, 'invitation:'.$row->id);
            $user->notify(new InboxMessage('Welcome to '.config('app.name').'. Your account is ready.'));

            return $user;
        });
    }
}
