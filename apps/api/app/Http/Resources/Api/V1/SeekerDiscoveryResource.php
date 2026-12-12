<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\ClaimStatus;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryStatus;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Seeker's view of an enrolled or completed search.
 * Privacy invariants:
 * - Exact pickup coordinates (pinnedLat/pinnedLng) are revealed ONLY while enrolled & discovery active (FR-06).
 * - Issuer's private placement evidence photo is NEVER exposed to seekers (NFR-02).
 * - Raw algorithmic certainty scores are NEVER exposed to seekers.
 *
 * @mixin DiscoveryEntry
 */
class SeekerDiscoveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $discovery = $this->discovery;
        $object = $discovery?->object;

        $canSeeExactSpot = $this->status === DiscoveryEntryStatus::Enrolled
            && $discovery !== null
            && in_array($discovery->status, [
                DiscoveryStatus::OpenForDiscovery,
                DiscoveryStatus::ClaimPending,
            ], true);

        /** @var DiscoveryClaim|null $latestClaim */
        $latestClaim = $this->claims->first();
        $ttlMinutes = (int) config('symbolon.evidence_url_ttl_minutes', 15);
        $maxRetries = (int) config('symbolon.pod_max_claim_retries', 3);

        return [
            'entryUuid' => $this->uuid,
            'entryStatus' => $this->status->value,
            'enrolledAt' => $this->enrolled_at?->toIso8601String(),
            'closedAt' => $this->closed_at?->toIso8601String(),
            'discovery' => $discovery !== null ? [
                'uuid' => $discovery->uuid,
                'status' => $discovery->status->value,
                'mode' => $discovery->mode->value,
                'coarseRegionCode' => $discovery->coarse_region_code,
                'coarseRegionLabel' => $discovery->coarse_region_label,
                'pinnedLat' => $canSeeExactSpot ? $discovery->pinned_lat : null,
                'pinnedLng' => $canSeeExactSpot ? $discovery->pinned_lng : null,
                'expiresAt' => $discovery->expires_at?->toIso8601String(),
                'object' => $object !== null ? [
                    'uuid' => $object->uuid,
                    'category' => $object->category->value,
                    'categoryLabel' => $object->category->label(),
                    'title' => $object->title,
                    'hint' => $object->hint,
                    'requiresInterpretation' => $object->requires_interpretation,
                ] : null,
                'issuer' => $discovery->issuer !== null
                    ? (new PublicProfileResource($discovery->issuer))->resolve($request)
                    : null,
                'interpretation' => $discovery->relationLoaded('interpretation') && $discovery->interpretation !== null ? [
                    'uuid' => $discovery->interpretation->uuid,
                    'responseText' => $discovery->interpretation->response_text,
                    'submittedAt' => $discovery->interpretation->submitted_at?->toIso8601String(),
                ] : null,
                'journeyUuid' => $discovery->relationLoaded('journeyRound')
                    ? $discovery->journeyRound?->journey?->uuid
                    : null,
            ] : null,
            'myClaim' => $latestClaim !== null ? [
                'uuid' => $latestClaim->uuid,
                'status' => $latestClaim->status->value,
                'isWinner' => $latestClaim->is_winner,
                'retryCount' => $latestClaim->retry_count,
                'maxRetries' => $maxRetries,
                'canRetry' => $latestClaim->status === ClaimStatus::NeedsRetry
                    && $latestClaim->retry_count < $maxRetries
                    && $this->status === DiscoveryEntryStatus::Enrolled,
                'decisionReason' => $latestClaim->decision_reason,
                'submittedAt' => $latestClaim->server_received_at?->toIso8601String(),
                'decidedAt' => $latestClaim->decided_at?->toIso8601String(),
                'distanceToPinMeters' => $latestClaim->evidence?->distance_to_spot_meters,
                'photoUrl' => $latestClaim->evidence !== null
                    ? URL::temporarySignedRoute(
                        'api.v1.evidences.show',
                        now()->addMinutes($ttlMinutes),
                        ['evidenceUuid' => $latestClaim->evidence->uuid]
                    )
                    : null,
            ] : null,
        ];
    }
}
