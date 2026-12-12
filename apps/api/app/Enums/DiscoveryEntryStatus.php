<?php

namespace App\Enums;

enum DiscoveryEntryStatus: string
{
    case Enrolled = 'enrolled';
    case Withdrawn = 'withdrawn';
    case ClosedWinner = 'closed_winner';
    case ClosedOtherClaimed = 'closed_other_claimed';
}
