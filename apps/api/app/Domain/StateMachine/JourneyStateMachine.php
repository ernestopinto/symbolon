<?php

namespace App\Domain\StateMachine;

use App\Enums\JourneyStatus;

class JourneyStateMachine implements StateMachineInterface
{
    public function entityType(): string
    {
        return 'journey';
    }

    /**
     * @return array<string, list<string>>
     */
    public function allowedTransitions(): array
    {
        return [
            JourneyStatus::ReciprocalRoundOpen->value => [
                JourneyStatus::MinimumCycleComplete->value,
                JourneyStatus::Paused->value,
                JourneyStatus::Closed->value,
            ],
            JourneyStatus::MinimumCycleComplete->value => [
                JourneyStatus::ActiveConnected->value,
                JourneyStatus::ReciprocalRoundOpen->value,
                JourneyStatus::Paused->value,
                JourneyStatus::Closed->value,
            ],
            JourneyStatus::ActiveConnected->value => [
                JourneyStatus::ReciprocalRoundOpen->value,
                JourneyStatus::Paused->value,
                JourneyStatus::Closed->value,
            ],
            JourneyStatus::Paused->value => [
                JourneyStatus::ReciprocalRoundOpen->value,
                JourneyStatus::MinimumCycleComplete->value,
                JourneyStatus::ActiveConnected->value,
                JourneyStatus::Closed->value,
            ],
            JourneyStatus::Closed->value => [],
        ];
    }
}
