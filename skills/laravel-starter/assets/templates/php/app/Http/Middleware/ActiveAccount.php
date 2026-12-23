<?php

namespace App\Http\Middleware;

use App\Services\Principal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ActiveAccount
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Principal::from($request)->suspended, 403);

        return $next($request);
    }
}
