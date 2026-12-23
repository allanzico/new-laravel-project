<?php

namespace App\Policies;

use App\Models\StoredFile;
use App\Models\User;

final class StoredFilePolicy
{
    public function view(User $user, StoredFile $file): bool
    {
        return ! $user->suspended && $file->user_id === $user->id;
    }

    public function delete(User $user, StoredFile $file): bool
    {
        return $this->view($user, $file);
    }
}
