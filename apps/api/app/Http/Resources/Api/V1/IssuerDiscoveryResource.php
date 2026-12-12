<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\EvidenceRole;
use App\Models\Discovery;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEvidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Self-only view for the Issuer managing their own discovery.
 *
 * @mixin Discovery
 */
class IssuerDiscoveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $object = $this->object;
        /** @var DiscoveryEvidence|null $placementEvidence */
        $placementEvidence = $this->evidences
            ->first(static fn (DiscoveryEvidence $ev): bool => $ev->role === EvidenceRole::IssuerPlacement);

        /** @var DiscoveryClaim|null $winningClaim */
        $winningClaim = $this->relationLoaded('claims')
            ? $this->claims->first(static fn (DiscoveryClaim $claim): bool => $claim->is_winner)
            : null;

        $interpretation = $this->relationLoaded('interpretation') ? $this->interpretation : null;
        $journeyUuid = $this->relationLoaded('journeyRound') ? $this->journeyRound?->journey?->uuid : null;

        $ttlMinutes = (int) config('symbolon.evidence_url_ttl_minutes', 15);

        return [
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'mode' => $this->mode->value,
            'coarseRegionCode' => $this->coarse_region_code,
            'coarseRegionLabel' => $this->coarse_region_label,
            'pinnedLat' => $this->pinned_lat,
            'pinnedLng' => $this->pinned_lng,
            'maxSeekers' => $this->max_seekers,
            'rejectionReason' => $this->rejection_reason,
            'releaseAt' => $this->release_at?->toIso8601String(),
            'releasedAt' => $this->released_at?->toIso8601String(),
            'expiresAt' => $this->expires_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'object' => $object !== null ? [
                'uuid' => $object->uuid,
                'category' => $object->category->value,
                'categoryLabel' => $object->category->label(),
                'title' => $object->title,
                'hint' => $object->hint,
                'requiresInterpretation' => $object->requires_interpretation,
            ] : null,
            'placementEvidence' => $placementEvidence !== null ? [
                'uuid' => $placementEvidence->uuid,
                'photoUrl' => URL::temporarySignedRoute(
                    'api.v1.evidences.show',
                    now()->addMinutes($ttlMinutes),
                    ['evidenceUuid' => $placementEvidence->uuid]
                ),
                'distanceToPinMeters' => $placementEvidence->distance_to_spot_meters,
                'gpsAccuracyMeters' => $placementEvidence->gps_accuracy_meters,
                'capturedAt' => $placementEvidence->captured_at?->toIso8601String(),
            ] : null,
            'winningFinder' => $winningClaim?->seeker !== null
                ? (new PublicProfileResource($winningClaim->seeker))->resolve($request)
                : null,
            'interpretation' => $interpretation !== null ? [
                'uuid' => $interpretation->uuid,
                'responseText' => $interpretation->response_text,
                'submittedAt' => $interpretation->submitted_at?->toIso8601String(),
            ] : null,
            'journeyUuid' => $journeyUuid,
            'transitions' => StateTransitionResource::collection($this->transitions)->resolve($request),
        ];
    }
}
