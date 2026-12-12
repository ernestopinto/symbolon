<?php

namespace App\Policies;

use App\Models\Journey;
use App\Models\User;

class JourneyPolicy
{
    public function participate(User $actor, Journey $journey): bool
    {
        return ! $actor->isSuspended() && $journey->isParticipant($actor);
    }

    public function proposePostCycle(User $actor, Journey $journey): bool
    {
        return ! $actor->isSuspended()
            && $journey->isInitiator($actor)
            && $journey->canProposePostCycleOptions();
    }

    public function useChat(User $actor, Journey $journey): bool
    {
        return ! $actor->isSuspended()
            && $journey->isParticipant($actor)
            && $journey->canUseChat();
    }
}
