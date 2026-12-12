<?php

namespace App\Domain\StateMachine;

use BackedEnum;
use DomainException;

class InvalidStateTransitionException extends DomainException
{
    public function __construct(
        public readonly string $entityType,
        public readonly string $fromState,
        public readonly string $toState,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? "Transition from '{$fromState}' to '{$toState}' is not permitted for {$entityType}."
        );
    }

    public static function forStates(string $entityType, BackedEnum $from, BackedEnum $to, ?string $reason = null): self
    {
        return new self($entityType, (string) $from->value, (string) $to->value, $reason);
    }
}
