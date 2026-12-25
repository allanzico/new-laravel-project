<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::get('/_release', static fn () => response()->json([
            'release' => config('starter.release_id', 'local'),
            'status' => 'ok',
        ]));
        Gate::define('viewApiDocs', static fn (?User $user = null): bool => true);
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Password::defaults(fn () => app()->isProduction() ? Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised() : Password::min(8));
        config(['filesystems.disks.r2' => config('starter.r2'), 'queue.connections.database.after_commit' => true]);
        if (config('filesystems.default') === 'r2') {
            $settings = config('starter.r2');
            if (blank($settings['bucket']) || blank($settings['key']) || blank($settings['secret'])
                || ! str_starts_with((string) $settings['endpoint'], 'https://')) {
                throw new \RuntimeException('Provide R2 credentials, an HTTPS endpoint and a dedicated application bucket.');
            }
        }
        foreach (config('starter.limits') as $action => $limit) {
            RateLimiter::for($action, fn (Request $request) => Limit::perMinute($limit)->by(
                $action.':'.($request->user()?->getAuthIdentifier() ?? $request->ip())
            ));
        }
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                Audit::record('login', $event->user->id);
            }
        });
        Event::listen(Failed::class, function (Failed $event) {
            Audit::record('login', $event->user instanceof User ? $event->user->id : null, null, 'denied');
        });
        Event::listen(PasswordReset::class, function (PasswordReset $event) {
            if ($event->user instanceof User) {
                Audit::record('password.reset', $event->user->id);
            }
        });
    }
}
