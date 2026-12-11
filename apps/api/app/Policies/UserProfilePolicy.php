<?php

namespace App\Policies;

use App\Enums\ModerationStatus;
use App\Models\User;
use App\Models\UserProfile;

class UserProfilePolicy
{
    public function viewPublic(User $viewer, UserProfile $profile): bool
    {
        if ($viewer->isSuspended()) {
            return false;
        }

        $owner = $profile->user;

        if ($owner === null || $owner->isSuspended()) {
            return false;
        }

        if ($viewer->id === $owner->id) {
            return true;
        }

        return $profile->moderation_status === ModerationStatus::Approved;
    }

    public function update(User $actor, UserProfile $profile): bool
    {
        return ! $actor->isSuspended() && $actor->id === $profile->user_id;
    }
}
