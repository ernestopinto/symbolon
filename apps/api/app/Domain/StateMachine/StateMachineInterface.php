<?php

namespace App\Domain\StateMachine;

interface StateMachineInterface
{
    public function entityType(): string;

    /**
     * Map of current state value => list of allowed next state values.
     *
     * @return array<string, list<string>>
     */
    public function allowedTransitions(): array;
}
