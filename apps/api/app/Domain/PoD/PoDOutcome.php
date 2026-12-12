<?php

namespace App\Domain\PoD;

enum PoDOutcome: string
{
    case Approve = 'approve';
    case NeedsRetry = 'needs_retry';
    case ManualReview = 'manual_review';
    case Reject = 'reject';
}
