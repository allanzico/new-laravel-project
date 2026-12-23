<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Principal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

final class TokenController
{
    /** Exchange local account credentials for a scoped device token. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string',
            'device' => 'required|string|max:80', 'abilities' => 'required|array|min:1',
            'abilities.*' => ['required', Rule::in(['profile', 'files:read', 'files:write', 'inbox'])]]);
        $user = User::whereEmail(strtolower($data['email']))->first();
        if (! $user || $user->suspended || $user->is_admin || ! $user->email_verified_at ||
            $user->getAttribute('two_factor_confirmed_at') || ! Hash::check($data['password'], $user->password)) {
            Audit::record('token.issue', $user?->id, null, 'denied');

            return response()->json(['message' => 'Device access denied.'], 401);
        }
        $expiry = now()->addDays(config('starter.token_days'));
        $issued = $user->createToken($data['device'], $data['abilities'], $expiry);
        Audit::record('token.issue', $user->id, 'token:'.$issued->accessToken->getKey());

        return response()->json(['data' => ['token' => $issued->plainTextToken, 'expires_at' => $expiry]], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = Principal::from($request);
        $token = $user->currentAccessToken();
        abort_unless(is_string($request->bearerToken()), 403);
        $token->delete();
        Audit::record('token.revoke', $user->id, 'token:'.$token->getKey());

        return response()->json(null, 204);
    }
}
