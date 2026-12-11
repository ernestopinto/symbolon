<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class AuthenticatedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->profile;

        return [
            'uuid' => $this->uuid,
            'email' => $this->email,
            'platformRole' => $this->platform_role->value,
            'accountStatus' => $this->account_status->value,
            'profile' => $profile !== null ? [
                'displayName' => $profile->display_name,
                'age' => $profile->age,
                'bio' => $profile->bio,
                'interests' => $profile->interests ?? [],
                'coarseRegionCode' => $profile->coarse_region_code,
                'coarseRegionLabel' => $profile->coarse_region_label,
                'moderationStatus' => $profile->moderation_status->value,
                'photos' => ProfilePhotoResource::collection($this->profilePhotos)->resolve($request),
            ] : null,
        ];
    }
}
