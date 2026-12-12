<?php

namespace App\Domain\StateMachine;

use App\Enums\DiscoveryStatus;

class DiscoveryStateMachine implements StateMachineInterface
{
    public function entityType(): string
    {
        return 'discovery';
    }

    /**
     * @return array<string, list<string>>
     */
    public function allowedTransitions(): array
    {
        return [
            DiscoveryStatus::Draft->value => [
                DiscoveryStatus::PendingValidation->value,
                DiscoveryStatus::Cancelled->value,
            ],
            DiscoveryStatus::PendingValidation->value => [
                DiscoveryStatus::ApprovedWaitingRelease->value,
                DiscoveryStatus::Rejected->value,
                DiscoveryStatus::Cancelled->value,
            ],
            DiscoveryStatus::ApprovedWaitingRelease->value => [
                DiscoveryStatus::OpenForDiscovery->value,
                DiscoveryStatus::Suspended->value,
                DiscoveryStatus::Cancelled->value,
            ],
            DiscoveryStatus::OpenForDiscovery->value => [
                DiscoveryStatus::ClaimPending->value,
                DiscoveryStatus::Suspended->value,
                DiscoveryStatus::Expired->value,
                DiscoveryStatus::Cancelled->value,
            ],
            DiscoveryStatus::ClaimPending->value => [
                DiscoveryStatus::AwaitingInterpretation->value,
                DiscoveryStatus::AwaitingIssuerDecision->value,
                DiscoveryStatus::Accepted->value,
                DiscoveryStatus::OpenForDiscovery->value,
                DiscoveryStatus::Suspended->value,
            ],
            DiscoveryStatus::AwaitingInterpretation->value => [
                DiscoveryStatus::AwaitingIssuerDecision->value,
                DiscoveryStatus::Expired->value,
                DiscoveryStatus::Suspended->value,
            ],
            DiscoveryStatus::AwaitingIssuerDecision->value => [
                DiscoveryStatus::Accepted->value,
                DiscoveryStatus::Dismissed->value,
                DiscoveryStatus::Expired->value,
            ],
            DiscoveryStatus::Suspended->value => [
                DiscoveryStatus::OpenForDiscovery->value,
                DiscoveryStatus::Cancelled->value,
            ],
            DiscoveryStatus::Rejected->value => [],
            DiscoveryStatus::Accepted->value => [],
            DiscoveryStatus::Dismissed->value => [],
            DiscoveryStatus::Expired->value => [],
            DiscoveryStatus::Cancelled->value => [],
        ];
    }
}
