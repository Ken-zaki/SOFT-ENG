<?php

namespace App\Policies;

use App\Models\SyncEvent;
use App\Models\User;

class SyncEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function retry(User $user, SyncEvent $syncEvent): bool
    {
        return $user->role === 'admin';
    }
}
