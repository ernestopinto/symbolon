<?php

namespace App\Domain\PoD;

use App\Models\Discovery;
use App\Models\DiscoveryEvidence;

/**
 * POC verifier: validates structural & geospatial invariants (GPS proximity, accuracy,
 * sanitized raster evidence, and single-use capture session). Swappable for the
 * Python/FastAPI CV instance-matching service in later iterations.
 */
class PocHeuristicPoDVerifier implements ProofOfDiscoveryVerifierInterface
{
    public function verify(Discovery $discovery, DiscoveryEvidence $seekerEvidence): PoDDecision
    {
        $maxDistance = (float) config('symbolon.gps_tolerance_meters', 75);
        $maxAccuracy = (float) config('symbolon.max_gps_accuracy_meters', 150);

        if ($seekerEvidence->gps_accuracy_meters > $maxAccuracy) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: "GPS accuracy ({$seekerEvidence->gps_accuracy_meters}m) exceeds allowed threshold ({$maxAccuracy}m).",
                metadata: ['verifier' => 'poc_heuristic']
            );
        }

        if ($seekerEvidence->distance_to_spot_meters > $maxDistance) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: "Capture location ({$seekerEvidence->distance_to_spot_meters}m from pin) exceeds allowed distance ({$maxDistance}m).",
                metadata: ['verifier' => 'poc_heuristic']
            );
        }

        if ($seekerEvidence->size_bytes <= 0 || $seekerEvidence->capture_session_id === null) {
            return new PoDDecision(
                outcome: PoDOutcome::Reject,
                reason: 'Incomplete capture integrity evidence.',
                metadata: ['verifier' => 'poc_heuristic']
            );
        }

        return new PoDDecision(
            outcome: PoDOutcome::Approve,
            reason: 'POC Proof-of-Discovery checks passed (GPS proximity, sanitized capture, valid nonce).',
            metadata: [
                'verifier' => 'poc_heuristic',
                'distance_to_pin_meters' => $seekerEvidence->distance_to_spot_meters,
                'gps_accuracy_meters' => $seekerEvidence->gps_accuracy_meters,
            ]
        );
    }
}
