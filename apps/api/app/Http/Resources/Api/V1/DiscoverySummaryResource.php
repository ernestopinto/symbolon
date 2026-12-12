<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\DiscoveryEntryStatus;
use App\Models\Discovery;
use App\Models\DiscoveryEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public regional discovery summary.
 * Privacy invariant (FR-06 / NFR-02): NEVER exposes exact coordinates or private proof photos.
 *
 * @mixin Discovery
 */
class DiscoverySummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $object = $this->object;
        $viewerId = $request->user()?->id;

        $activeEntries = $this->entries->filter(
            static fn (DiscoveryEntry $entry): bool => $entry->status === DiscoveryEntryStatus::Enrolled
        );

        return [
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'mode' => $this->mode->value,
            'coarseRegionCode' => $this->coarse_region_code,
            'coarseRegionLabel' => $this->coarse_region_label,
            'maxSeekers' => $this->max_seekers,
            'enrolledCount' => $activeEntries->count(),
            'isEnrolledByMe' => $viewerId !== null
                && $activeEntries->contains(static fn (DiscoveryEntry $e): bool => $e->seeker_user_id === $viewerId),
            'isIssuedByMe' => $viewerId !== null && $this->issuer_user_id === $viewerId,
            'releasedAt' => $this->released_at?->toIso8601String(),
            'expiresAt' => $this->expires_at?->toIso8601String(),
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
        ];
    }
}
