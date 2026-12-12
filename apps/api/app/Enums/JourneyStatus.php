<?php

namespace App\Enums;

enum JourneyStatus: string
{
    case ReciprocalRoundOpen = 'reciprocal_round_open';
    case MinimumCycleComplete = 'minimum_cycle_complete';
    case ActiveConnected = 'active_connected';
    case Paused = 'paused';
    case Closed = 'closed';
}
