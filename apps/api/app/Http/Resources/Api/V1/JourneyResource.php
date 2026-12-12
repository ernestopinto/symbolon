<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Journey;
use App\Models\JourneyMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Participant-only Journey detail resource.
 *
 * @mixin Journey
 */
class JourneyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $isInitiator = $viewer !== null && $this->isInitiator($viewer);
        $partner = $viewer !== null ? $this->partnerFor($viewer) : null;

        $myChatConsented = $isInitiator
            ? $this->chat_initiator_consented_at !== null
            : $this->chat_counterpart_consented_at !== null;
        $partnerChatConsented = $isInitiator
            ? $this->chat_counterpart_consented_at !== null
            : $this->chat_initiator_consented_at !== null;

        $hasOpenRound = $this->rounds->contains(static fn ($round): bool => $round->completed_at === null);

        $unreadMessagesCount = 0;
        if ($viewer !== null && $this->canUseChat()) {
            $lastReadAt = $this->lastReadAtFor($viewer);
            $unreadQuery = JourneyMessage::query()
                ->where('journey_id', $this->id)
                ->where('sender_user_id', '!=', $viewer->id);
            if ($lastReadAt !== null) {
                $unreadQuery->where('created_at', '>', $lastReadAt);
            }
            $unreadMessagesCount = $unreadQuery->count();
        }

        return [
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'completedCyclesCount' => $this->completed_cycles_count,
            'myRole' => $isInitiator ? 'initiator' : 'counterpart',
            'canProposePostCycle' => $isInitiator && $this->canProposePostCycleOptions(),
            'canStartNextCycle' => $isInitiator && $this->canProposePostCycleOptions() && ! $hasOpenRound && $this->next_cycle_proposed_by_user_id === null,
            'nextCycleProposed' => $this->next_cycle_proposed_by_user_id !== null,
            'canAcceptNextCycle' => ! $isInitiator && $this->canProposePostCycleOptions() && ! $hasOpenRound && $this->next_cycle_proposed_by_user_id !== null,
            'chat' => [
                'proposed' => $this->chat_proposed_by_user_id !== null,
                'myConsented' => $myChatConsented,
                'partnerConsented' => $partnerChatConsented,
                'mutualConsent' => $this->hasMutualChatConsent(),
                'canUse' => $this->canUseChat(),
                'canConsent' => $this->canProposePostCycleOptions()
                    && ! $myChatConsented
                    && ($isInitiator || $this->chat_proposed_by_user_id !== null),
                'unreadCount' => $unreadMessagesCount,
            ],
            'pausedByMe' => $viewer !== null && $this->paused_by_user_id === $viewer->id,
            'closedByMe' => $viewer !== null && $this->closed_by_user_id === $viewer->id,
            'closeReason' => $this->close_reason,
            'partner' => $partner !== null
                ? (new PublicProfileResource($partner))->resolve($request)
                : null,
            'rounds' => JourneyRoundResource::collection($this->rounds)->resolve($request),
            'meetings' => MeetingInvitationResource::collection($this->meetings)->resolve($request),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
