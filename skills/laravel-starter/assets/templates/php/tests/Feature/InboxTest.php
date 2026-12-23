<?php

use App\Models\User;
use App\Notifications\InboxMessage;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

it('limits inbox changes to the recipient', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $message = $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => InboxMessage::class, 'data' => ['message' => 'Hello']]);
    $web = Route::has('dashboard');
    $read = function (User $reader) use ($web, $message) {
        if ($web) {
            return $this->actingAs($reader)->patch('/inbox/'.$message->id);
        }
        Sanctum::actingAs($reader, ['inbox']);

        return $this->patchJson('/api/v1/inbox/'.$message->id);
    };
    $read($other)->assertNotFound();
    expect($message->fresh()->read_at)->toBeNull();
    $read($user)->assertStatus($web ? 302 : 204);
    expect($user->unreadNotifications()->count())->toBe(0);
});
