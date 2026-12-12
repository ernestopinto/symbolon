<?php

namespace App\Domain\StateMachine;

use App\Enums\ClaimStatus;

class ClaimStateMachine implements StateMachineInterface
{
    public function entityType(): string
    {
        return 'claim';
    }

    /**
     * @return array<string, list<string>>
     */
    public function allowedTransitions(): array
    {
        return [
            ClaimStatus::PendingVerification->value => [
                ClaimStatus::NeedsRetry->value,
                ClaimStatus::ManualReview->value,
                ClaimStatus::Validated->value,
                ClaimStatus::Rejected->value,
                ClaimStatus::Expired->value,
            ],
            ClaimStatus::NeedsRetry->value => [
                ClaimStatus::PendingVerification->value,
                ClaimStatus::Expired->value,
                ClaimStatus::Rejected->value,
            ],
            ClaimStatus::ManualReview->value => [
                ClaimStatus::Validated->value,
                ClaimStatus::NeedsRetry->value,
                ClaimStatus::Rejected->value,
            ],
            ClaimStatus::Validated->value => [],
            ClaimStatus::Rejected->value => [],
            ClaimStatus::Expired->value => [],
        ];
    }
}
