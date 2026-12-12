<?php

namespace App\Enums;

enum ClaimStatus: string
{
    case PendingVerification = 'pending_verification';
    case NeedsRetry = 'needs_retry';
    case ManualReview = 'manual_review';
    case Validated = 'validated';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
