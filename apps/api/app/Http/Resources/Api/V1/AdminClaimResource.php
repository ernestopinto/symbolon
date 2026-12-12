<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\EvidenceRole;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEvidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Restricted Admin / Moderator side-by-side PoD review resource.
 *
 * @mixin DiscoveryClaim
 */
class AdminClaimResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $discovery = $this->discovery;
        $object = $discovery?->object;
        $ttlMinutes = (int) config('symbolon.evidence_url_ttl_minutes', 15);

        /** @var DiscoveryEvidence|null $issuerEvidence */
        $issuerEvidence = $discovery?->evidences
            ->first(static fn (DiscoveryEvidence $ev): bool => $ev->role === EvidenceRole::IssuerPlacement);
        $seekerEvidence = $this->evidence;

        return [
            'claimUuid' => $this->uuid,
            'status' => $this->status->value,
            'isWinner' => $this->is_winner,
            'retryCount' => $this->retry_count,
            'decisionReason' => $this->decision_reason,
            'evaluationSummary' => $this->evaluation_summary ?? [],
            'submittedAt' => $this->server_received_at?->toIso8601String(),
            'discovery' => $discovery !== null ? [
                'uuid' => $discovery->uuid,
                'status' => $discovery->status->value,
                'coarseRegionLabel' => $discovery->coarse_region_label,
                'objectTitle' => $object?->title,
                'objectCategoryLabel' => $object?->category->label(),
            ] : null,
            'issuer' => $discovery?->issuer !== null
                ? (new PublicProfileResource($discovery->issuer))->resolve($request)
                : null,
            'seeker' => $this->seeker !== null
                ? (new PublicProfileResource($this->seeker))->resolve($request)
                : null,
            'issuerPhotoUrl' => $issuerEvidence !== null
                ? URL::temporarySignedRoute(
                    'api.v1.evidences.show',
                    now()->addMinutes($ttlMinutes),
                    ['evidenceUuid' => $issuerEvidence->uuid]
                )
                : null,
            'seekerPhotoUrl' => $seekerEvidence !== null
                ? URL::temporarySignedRoute(
                    'api.v1.evidences.show',
                    now()->addMinutes($ttlMinutes),
                    ['evidenceUuid' => $seekerEvidence->uuid]
                )
                : null,
            'distanceToPinMeters' => $seekerEvidence?->distance_to_spot_meters,
            'gpsAccuracyMeters' => $seekerEvidence?->gps_accuracy_meters,
        ];
    }
}
