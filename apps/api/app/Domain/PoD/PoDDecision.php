<?php

namespace App\Domain\PoD;

readonly class PoDDecision
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public PoDOutcome $outcome,
        public string $reason,
        public array $metadata = [],
    ) {}
}
