<?php

namespace App\Policies;

use App\Enums\DiscoveryMode;
use App\Enums\PlatformRole;
use App\Models\Discovery;
use App\Models\User;

class DiscoveryPolicy
{
    public function manageAsIssuer(User $actor, Discovery $discovery): bool
    {
        return ! $actor->isSuspended() && $actor->id === $discovery->issuer_user_id;
    }

    public function enrollAsSeeker(User $actor, Discovery $discovery): bool
    {
        if ($actor->isSuspended() || $actor->id === $discovery->issuer_user_id) {
            return false;
        }

        if ($discovery->mode === DiscoveryMode::Reciprocal) {
            return $discovery->journeyRound?->designated_seeker_user_id === $actor->id;
        }

        return true;
    }

    public function viewTransitions(User $actor, Discovery $discovery): bool
    {
        if ($actor->isSuspended()) {
            return false;
        }

        if ($actor->id === $discovery->issuer_user_id) {
            return true;
        }

        return in_array($actor->platform_role, [PlatformRole::Admin, PlatformRole::Moderator], true);
    }

    public function moderate(User $actor): bool
    {
        return ! $actor->isSuspended()
            && in_array($actor->platform_role, [PlatformRole::Admin, PlatformRole::Moderator], true);
    }
}
