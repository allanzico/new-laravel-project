<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AccountSecurity
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->suspended) {
            Auth::logout();
            $request->session()->invalidate();
            abort(403);
        }
        if ($user?->is_admin && $user->hasEnabledTwoFactorAuthentication() && $request->is('user/*two-factor*')) {
            abort_unless($user->can('admin'), 403);
        }
        if ($request->routeIs('two-factor.confirm', 'two-factor.enable', 'two-factor.disable')) {
            $key = 'enrollment:'.$user?->id;
            abort_if(RateLimiter::tooManyAttempts($key, config('starter.limits.enroll')), 429);
            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }
}
