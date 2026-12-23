<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

final class Principal
{
    public static function from(Request $request): User
    {
        return $request->user() ?? throw new AuthenticationException;
    }
}
