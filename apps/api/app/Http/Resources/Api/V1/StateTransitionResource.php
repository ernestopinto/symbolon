<?php

namespace App\Http\Resources\Api\V1;

use App\Models\StateTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StateTransition
 */
class StateTransitionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entityType' => $this->entity_type,
            'entityUuid' => $this->entity_uuid,
            'fromState' => $this->from_state,
            'toState' => $this->to_state,
            'reason' => $this->reason,
            'metadata' => $this->metadata ?? [],
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
