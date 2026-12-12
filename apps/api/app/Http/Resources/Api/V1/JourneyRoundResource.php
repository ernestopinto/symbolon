<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\ClaimStatus;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryStatus;
use App\Enums\EvidenceRole;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEntry;
use App\Models\DiscoveryEvidence;
use App\Models\JourneyRound;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * @mixin JourneyRound
 */
class JourneyRoundResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewerId = $request->user()?->id;
        $isMyIssuerTurn = $viewerId !== null && $viewerId === $this->issuer_user_id;
        $isMySeekerTurn = $viewerId !== null && $viewerId === $this->designated_seeker_user_id;

        $discovery = $this->discovery;
        $object = $discovery?->object;

        /** @var DiscoveryEntry|null $myEntry */
        $myEntry = ($isMySeekerTurn && $discovery !== null)
            ? $discovery->entries->first(static fn (DiscoveryEntry $e): bool => $e->seeker_user_id === $viewerId)
            : null;

        $canSeeCoords = false;
        if ($discovery !== null) {
            if ($isMyIssuerTurn) {
                $canSeeCoords = true;
            } elseif (
                $isMySeekerTurn
                && $myEntry !== null
                && $myEntry->status === DiscoveryEntryStatus::Enrolled
                && in_array($discovery->status, [DiscoveryStatus::OpenForDiscovery, DiscoveryStatus::ClaimPending], true)
            ) {
                $canSeeCoords = true;
            }
        }

        /** @var DiscoveryClaim|null $myLatestClaim */
        $myLatestClaim = ($myEntry !== null && $discovery !== null)
            ? $discovery->claims->first(static fn (DiscoveryClaim $c): bool => $c->seeker_user_id === $viewerId)
            : null;

        $maxRetries = (int) config('symbolon.pod_max_claim_retries', 3);
        $ttlMinutes = (int) config('symbolon.evidence_url_ttl_minutes', 15);

        // Privacy invariant (NFR-02): placement photo is ONLY ever shown to the issuer who uploaded it.
        /** @var DiscoveryEvidence|null $myPlacementEvidence */
        $myPlacementEvidence = ($isMyIssuerTurn && $discovery !== null && $discovery->relationLoaded('evidences'))
            ? $discovery->evidences->first(static fn (DiscoveryEvidence $ev): bool => $ev->role === EvidenceRole::IssuerPlacement)
            : null;

        return [
            'uuid' => $this->uuid,
            'cycleNumber' => $this->cycle_number,
            'roundNumber' => $this->round_number,
            'myRole' => $isMyIssuerTurn ? 'issuer' : ($isMySeekerTurn ? 'seeker' : 'none'),
            'issuerName' => $this->issuer?->profile?->display_name ?? $this->issuer?->username,
            'designatedSeekerName' => $this->designatedSeeker?->profile?->display_name ?? $this->designatedSeeker?->username,
            'completedAt' => $this->completed_at?->toIso8601String(),
            'discovery' => $discovery !== null ? [
                'uuid' => $discovery->uuid,
                'status' => $discovery->status->value,
                'mode' => $discovery->mode->value,
                'coarseRegionCode' => $discovery->coarse_region_code,
                'coarseRegionLabel' => $discovery->coarse_region_label,
                'pinnedLat' => $canSeeCoords ? $discovery->pinned_lat : null,
                'pinnedLng' => $canSeeCoords ? $discovery->pinned_lng : null,
                'expiresAt' => $discovery->expires_at?->toIso8601String(),
                'myPlacementPhotoUrl' => $myPlacementEvidence !== null
                    ? URL::temporarySignedRoute(
                        'api.v1.evidences.show',
                        now()->addMinutes($ttlMinutes),
                        ['evidenceUuid' => $myPlacementEvidence->uuid]
                    )
                    : null,
                'object' => $object !== null ? [
                    'uuid' => $object->uuid,
                    'category' => $object->category->value,
                    'categoryLabel' => $object->category->label(),
                    'title' => $object->title,
                    'hint' => $object->hint,
                ] : null,
                'interpretation' => $discovery->interpretation !== null ? [
                    'uuid' => $discovery->interpretation->uuid,
                    'responseText' => $discovery->interpretation->response_text,
                    'submittedAt' => $discovery->interpretation->submitted_at?->toIso8601String(),
                ] : null,
                'myClaim' => $myLatestClaim !== null ? [
                    'uuid' => $myLatestClaim->uuid,
                    'status' => $myLatestClaim->status->value,
                    'isWinner' => $myLatestClaim->is_winner,
                    'retryCount' => $myLatestClaim->retry_count,
                    'maxRetries' => $maxRetries,
                    'canRetry' => $myLatestClaim->status === ClaimStatus::NeedsRetry
                        && $myLatestClaim->retry_count < $maxRetries
                        && $myEntry !== null
                        && $myEntry->status === DiscoveryEntryStatus::Enrolled,
                    'decisionReason' => $myLatestClaim->decision_reason,
                    'submittedAt' => $myLatestClaim->server_received_at?->toIso8601String(),
                    'decidedAt' => $myLatestClaim->decided_at?->toIso8601String(),
                    'distanceToPinMeters' => $myLatestClaim->evidence?->distance_to_spot_meters,
                    'photoUrl' => $myLatestClaim->evidence !== null
                        ? URL::temporarySignedRoute(
                            'api.v1.evidences.show',
                            now()->addMinutes($ttlMinutes),
                            ['evidenceUuid' => $myLatestClaim->evidence->uuid]
                        )
                        : null,
                ] : null,
            ] : null,
        ];
    }
}
