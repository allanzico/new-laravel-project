<?php

namespace App\Http\Controllers;

use App\Services\Principal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class InboxController
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['unread' => Principal::from($request)->unreadNotifications()->count(),
            'messages' => Principal::from($request)->notifications()->paginate(20)]);
    }

    public function read(Request $request, string $message): JsonResponse|RedirectResponse
    {
        $messages = Principal::from($request)->notifications();
        if ($message === 'all') {
            $messages->whereNull('read_at')->update(['read_at' => now()]);
        } else {
            $messages->findOrFail($message)->markAsRead();
        }

        return $request->is('api/*') ? response()->json(null, 204) : back();
    }
}
