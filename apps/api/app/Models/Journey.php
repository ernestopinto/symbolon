<?php

namespace App\Models;

use App\Domain\StateMachine\JourneyStateMachine;
use App\Domain\StateMachine\StatefulEntity;
use App\Domain\StateMachine\StateMachineInterface;
use App\Enums\JourneyStatus;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Journey extends Model implements StatefulEntity
{
    /**
     * Intentionally empty — Journey state and consent fields are mutated exclusively through JourneyService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $journey): void {
            if (empty($journey->uuid)) {
                $journey->uuid = (string) Str::uuid();
            }

            if ($journey->status === null) {
                $journey->status = JourneyStatus::ReciprocalRoundOpen;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => JourneyStatus::class,
            'completed_cycles_count' => 'integer',
            'chat_initiator_consented_at' => 'datetime',
            'chat_counterpart_consented_at' => 'datetime',
            'initiator_last_read_at' => 'datetime',
            'counterpart_last_read_at' => 'datetime',
        ];
    }

    public function getStateAttributeName(): string
    {
        return 'status';
    }

    public function getCurrentState(): BackedEnum
    {
        return $this->status;
    }

    public function getAuditUuid(): string
    {
        return $this->uuid;
    }

    public function getStateMachine(): StateMachineInterface
    {
        return new JourneyStateMachine;
    }

    public function isParticipant(User $user): bool
    {
        return $user->id === $this->initiator_user_id || $user->id === $this->counterpart_user_id;
    }

    public function isInitiator(User $user): bool
    {
        return $user->id === $this->initiator_user_id;
    }

    public function partnerFor(User $user): ?User
    {
        if ($user->id === $this->initiator_user_id) {
            return $this->counterpart;
        }

        if ($user->id === $this->counterpart_user_id) {
            return $this->initiator;
        }

        return null;
    }

    public function hasMutualChatConsent(): bool
    {
        return $this->chat_initiator_consented_at !== null
            && $this->chat_counterpart_consented_at !== null;
    }

    public function isTerminatedOrPaused(): bool
    {
        return in_array($this->status, [JourneyStatus::Paused, JourneyStatus::Closed], true);
    }

    public function canUseChat(): bool
    {
        return $this->completed_cycles_count >= 1
            && $this->hasMutualChatConsent()
            && ! $this->isTerminatedOrPaused();
    }

    public function canProposePostCycleOptions(): bool
    {
        return $this->completed_cycles_count >= 1
            && ! $this->isTerminatedOrPaused();
    }

    public function lastReadAtFor(User $user): ?Carbon
    {
        if ($user->id === $this->initiator_user_id) {
            return $this->initiator_last_read_at;
        }

        if ($user->id === $this->counterpart_user_id) {
            return $this->counterpart_last_read_at;
        }

        return null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiator_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counterpart_user_id');
    }

    /**
     * @return BelongsTo<Discovery, $this>
     */
    public function originDiscovery(): BelongsTo
    {
        return $this->belongsTo(Discovery::class, 'origin_discovery_id');
    }

    /**
     * @return HasMany<JourneyRound, $this>
     */
    public function rounds(): HasMany
    {
        return $this->hasMany(JourneyRound::class)
            ->orderBy('cycle_number')
            ->orderBy('round_number');
    }

    /**
     * @return HasMany<JourneyMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(JourneyMessage::class)->orderBy('id');
    }

    /**
     * @return HasMany<MeetingInvitation, $this>
     */
    public function meetings(): HasMany
    {
        return $this->hasMany(MeetingInvitation::class)->latest('id');
    }

    /**
     * @return HasMany<StateTransition, $this>
     */
    public function transitions(): HasMany
    {
        return $this->hasMany(StateTransition::class, 'entity_id')
            ->where('entity_type', 'journey')
            ->orderBy('id');
    }
}
