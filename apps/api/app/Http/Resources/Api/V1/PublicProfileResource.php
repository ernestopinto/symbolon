<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\ModerationStatus;
use App\Models\User;
use App\Models\UserProfilePhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Strictly filtered peer-visible profile. Never exposes email, birth_date, platform_role, or raw paths.
 *
 * @mixin User
 */
class PublicProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;
        $approvedPhotos = $this->profilePhotos->filter(
            static fn (UserProfilePhoto $photo): bool => $photo->moderation_status === ModerationStatus::Approved
        )->values();

        return [
            'userUuid' => $this->uuid,
            'displayName' => $profile?->display_name,
            'age' => $profile?->age,
            'bio' => $profile?->bio,
            'interests' => $profile?->interests ?? [],
            'coarseRegionLabel' => $profile?->coarse_region_label,
            'photos' => ProfilePhotoResource::collection($approvedPhotos)->resolve($request),
        ];
    }
}
