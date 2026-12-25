<?php

use App\Models\User;
use App\Notifications\InboxMessage;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

it('configures reverb broadcasting and broadcasts inbox messages', function () {
    expect((string) file_get_contents(base_path('.env')))->toContain('BROADCAST_CONNECTION=reverb');
    expect(config('broadcasting.connections.reverb.driver'))->toBe('reverb');
    expect(config('reverb.apps.apps.0.key'))->not->toBeEmpty();

    config()->set('broadcasting.default', 'reverb');

    $notification = new InboxMessage('Live ping');
    expect($notification)->toBeInstanceOf(ShouldBroadcast::class);
    $user = User::factory()->make();
    expect($notification->via($user))->toContain('broadcast');
});
