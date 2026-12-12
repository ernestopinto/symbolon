<?php

namespace App\Http\Resources\Api\V1;

use App\Models\JourneyMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JourneyMessage
 */
class JourneyMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewerId = $request->user()?->id;

        return [
            'uuid' => $this->uuid,
            'senderUuid' => $this->sender?->uuid,
            'senderName' => $this->sender?->profile?->display_name ?? $this->sender?->username,
            'isMine' => $viewerId !== null && $viewerId === $this->sender_user_id,
            'body' => $this->body,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
