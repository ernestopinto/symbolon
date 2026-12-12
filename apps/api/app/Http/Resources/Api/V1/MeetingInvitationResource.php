<?php

namespace App\Http\Resources\Api\V1;

use App\Models\MeetingInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingInvitation
 */
class MeetingInvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewerId = $request->user()?->id;

        return [
            'uuid' => $this->uuid,
            'proposedByMe' => $viewerId !== null && $viewerId === $this->proposed_by_user_id,
            'placeLabel' => $this->place_label,
            'publicLat' => $this->public_lat,
            'publicLng' => $this->public_lng,
            'scheduledFor' => $this->scheduled_for?->toIso8601String(),
            'note' => $this->note,
            'status' => $this->status->value,
            'respondedAt' => $this->responded_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
