<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InboxMessage extends Notification implements ShouldBroadcast, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(public readonly string $message)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $recipient): array
    {
        return config('broadcasting.default') === 'reverb'
            ? ['database', 'mail', 'broadcast']
            : ['database', 'mail'];
    }

    public function toMail(object $recipient): MailMessage
    {
        return (new MailMessage)->subject('Account update')->line($this->message);
    }

    public function toBroadcast(object $recipient): BroadcastMessage
    {
        return new BroadcastMessage(['message' => $this->message]);
    }

    /** @return array{message:string} */
    public function toArray(object $recipient): array
    {
        return ['message' => $this->message];
    }
}
