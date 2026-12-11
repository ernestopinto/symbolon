<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserProfilePhoto;

class UserProfilePhotoPolicy
{
    public function delete(User $actor, UserProfilePhoto $photo): bool
    {
        return ! $actor->isSuspended() && $actor->id === $photo->user_id;
    }
}
