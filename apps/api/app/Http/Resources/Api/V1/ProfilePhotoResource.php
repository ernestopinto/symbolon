<?php

namespace App\Http\Resources\Api\V1;

use App\Models\UserProfilePhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * @mixin UserProfilePhoto
 */
class ProfilePhotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ttlMinutes = (int) config('symbolon.photo_url_ttl_minutes', 30);

        return [
            'uuid' => $this->uuid,
            'position' => $this->position,
            'url' => URL::temporarySignedRoute(
                'api.v1.photos.show',
                now()->addMinutes($ttlMinutes),
                ['photoUuid' => $this->uuid]
            ),
            'moderationStatus' => $this->moderation_status->value,
        ];
    }
}
