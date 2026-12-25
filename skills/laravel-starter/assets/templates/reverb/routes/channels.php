<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', static fn ($user, mixed $id): bool => (string) $user->getAuthIdentifier() === (string) $id);
