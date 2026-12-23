<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;

class AccountServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::whereEmail(strtolower((string) $request->input('email')))->first();

            return $user && ! $user->suspended && Hash::check((string) $request->input('password'), $user->password) ? $user : null;
        });
        Event::listen([TwoFactorAuthenticationConfirmed::class, ValidTwoFactorAuthenticationCodeProvided::class],
            function (TwoFactorAuthenticationConfirmed|ValidTwoFactorAuthenticationCodeProvided $event) {
                session()->put('starter.mfa', $event->user->id);
                Audit::record('mfa.verified', $event->user->id);
            });
        Event::listen(TwoFactorAuthenticationDisabled::class, function (TwoFactorAuthenticationDisabled $event) {
            session()->forget('starter.mfa');
            Audit::record('mfa.disabled', $event->user->id);
        });
        Gate::define('admin', fn (User $user) => $user->is_admin && ! $user->suspended &&
            $user->hasEnabledTwoFactorAuthentication() && session('starter.mfa') === $user->id);
        Gate::define('manage-account', fn (User $user, User $target) => $user->can('admin') && ! $target->is_admin && ! $target->is($user));
    }
}
