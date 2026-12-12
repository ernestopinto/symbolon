<?php

namespace Tests\Unit;

use App\Domain\StateMachine\ClaimStateMachine;
use App\Domain\StateMachine\DiscoveryStateMachine;
use App\Domain\StateMachine\JourneyStateMachine;
use App\Domain\StateMachine\StateTransitionEngine;
use App\Enums\ClaimStatus;
use App\Enums\DiscoveryStatus;
use App\Enums\JourneyStatus;
use App\Services\GeoService;
use PHPUnit\Framework\TestCase;

class StateTransitionEngineTest extends TestCase
{
    public function test_discovery_state_machine_enforces_allowed_and_blocked_transitions(): void
    {
        $engine = new StateTransitionEngine;
        $machine = new DiscoveryStateMachine;

        $this->assertTrue($engine->canTransition($machine, DiscoveryStatus::Draft, DiscoveryStatus::PendingValidation));
        $this->assertTrue($engine->canTransition($machine, DiscoveryStatus::PendingValidation, DiscoveryStatus::ApprovedWaitingRelease));
        $this->assertTrue($engine->canTransition($machine, DiscoveryStatus::ApprovedWaitingRelease, DiscoveryStatus::OpenForDiscovery));
        $this->assertTrue($engine->canTransition($machine, DiscoveryStatus::AwaitingIssuerDecision, DiscoveryStatus::Dismissed));

        // Illegal shortcuts & terminal exits must fail closed.
        $this->assertFalse($engine->canTransition($machine, DiscoveryStatus::Draft, DiscoveryStatus::OpenForDiscovery));
        $this->assertFalse($engine->canTransition($machine, DiscoveryStatus::Dismissed, DiscoveryStatus::OpenForDiscovery));
        $this->assertFalse($engine->canTransition($machine, DiscoveryStatus::Accepted, DiscoveryStatus::Cancelled));
        $this->assertFalse($engine->canTransition($machine, DiscoveryStatus::Rejected, DiscoveryStatus::OpenForDiscovery));
    }

    public function test_claim_and_journey_state_machines_enforce_core_invariants(): void
    {
        $engine = new StateTransitionEngine;
        $claimMachine = new ClaimStateMachine;
        $journeyMachine = new JourneyStateMachine;

        $this->assertTrue($engine->canTransition($claimMachine, ClaimStatus::PendingVerification, ClaimStatus::Validated));
        $this->assertTrue($engine->canTransition($claimMachine, ClaimStatus::PendingVerification, ClaimStatus::ManualReview));
        $this->assertFalse($engine->canTransition($claimMachine, ClaimStatus::Rejected, ClaimStatus::Validated));

        $this->assertTrue($engine->canTransition($journeyMachine, JourneyStatus::ReciprocalRoundOpen, JourneyStatus::MinimumCycleComplete));
        $this->assertTrue($engine->canTransition($journeyMachine, JourneyStatus::MinimumCycleComplete, JourneyStatus::ActiveConnected));
        // Chat/connected state cannot be reached before minimum reciprocal cycle completes.
        $this->assertFalse($engine->canTransition($journeyMachine, JourneyStatus::ReciprocalRoundOpen, JourneyStatus::ActiveConnected));
        $this->assertFalse($engine->canTransition($journeyMachine, JourneyStatus::Closed, JourneyStatus::ActiveConnected));
    }

    public function test_geo_service_computes_accurate_haversine_distance(): void
    {
        $geo = new GeoService;

        $samePoint = $geo->distanceMeters(41.1482, -8.6259, 41.1482, -8.6259);
        $this->assertSame(0.0, $samePoint);

        // ~111m north of Palácio de Cristal (~0.001 degree latitude).
        $nearby = $geo->distanceMeters(41.1482, -8.6259, 41.1492, -8.6259);
        $this->assertGreaterThan(100.0, $nearby);
        $this->assertLessThan(125.0, $nearby);
    }
}
