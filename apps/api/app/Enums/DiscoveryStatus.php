<?php

namespace App\Enums;

enum DiscoveryStatus: string
{
    case Draft = 'draft';
    case PendingValidation = 'pending_validation';
    case Rejected = 'rejected';
    case ApprovedWaitingRelease = 'approved_waiting_release';
    case OpenForDiscovery = 'open_for_discovery';
    case ClaimPending = 'claim_pending';
    case AwaitingInterpretation = 'awaiting_interpretation';
    case AwaitingIssuerDecision = 'awaiting_issuer_decision';
    case Accepted = 'accepted';
    case Dismissed = 'dismissed';
    case Suspended = 'suspended';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /**
     * Statuses that count toward an issuer's active open discovery quota.
     *
     * @return list<string>
     */
    public static function activeQuotaValues(): array
    {
        return [
            self::Draft->value,
            self::PendingValidation->value,
            self::ApprovedWaitingRelease->value,
            self::OpenForDiscovery->value,
            self::ClaimPending->value,
            self::AwaitingInterpretation->value,
            self::AwaitingIssuerDecision->value,
        ];
    }
}
