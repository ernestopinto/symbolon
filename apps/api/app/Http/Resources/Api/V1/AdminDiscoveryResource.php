<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\EvidenceRole;
use App\Models\Discovery;
use App\Models\DiscoveryEvidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Restricted moderation view for Admin / Moderator roles only.
 *
 * @mixin Discovery
 */
class AdminDiscoveryResource extends JsonResource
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

        $ttlMinutes = (int) config('symbolon.evidence_url_ttl_minutes', 15);

        return [
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'mode' => $this->mode->value,
            'coarseRegionCode' => $this->coarse_region_code,
            'coarseRegionLabel' => $this->coarse_region_label,
            'pinnedLat' => $this->pinned_lat,
            'pinnedLng' => $this->pinned_lng,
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
            'issuer' => $this->issuer !== null
                ? (new PublicProfileResource($this->issuer))->resolve($request)
                : null,
            'placementEvidence' => $placementEvidence !== null ? [
                'uuid' => $placementEvidence->uuid,
                'photoUrl' => URL::temporarySignedRoute(
                    'api.v1.evidences.show',
                    now()->addMinutes($ttlMinutes),
                    ['evidenceUuid' => $placementEvidence->uuid]
                ),
                'capturedLat' => $placementEvidence->captured_lat,
                'capturedLng' => $placementEvidence->captured_lng,
                'distanceToPinMeters' => $placementEvidence->distance_to_spot_meters,
                'gpsAccuracyMeters' => $placementEvidence->gps_accuracy_meters,
                'capturedAt' => $placementEvidence->captured_at?->toIso8601String(),
            ] : null,
            'transitions' => StateTransitionResource::collection($this->transitions)->resolve($request),
        ];
    }
}
