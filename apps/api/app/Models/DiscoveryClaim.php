<?php

namespace App\Models;

use App\Domain\StateMachine\ClaimStateMachine;
use App\Domain\StateMachine\StatefulEntity;
use App\Domain\StateMachine\StateMachineInterface;
use App\Enums\ClaimStatus;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DiscoveryClaim extends Model implements StatefulEntity
{
    /**
     * Status and winner flags are enforced exclusively via StateTransitionEngine & SeekerDiscoveryService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $claim): void {
            if (empty($claim->uuid)) {
                $claim->uuid = (string) Str::uuid();
            }

            if ($claim->status === null) {
                $claim->status = ClaimStatus::PendingVerification;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ClaimStatus::class,
            'is_winner' => 'boolean',
            'evaluation_summary' => 'array',
            'retry_count' => 'integer',
            'server_received_at' => 'datetime',
            'decided_at' => 'datetime',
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
        return new ClaimStateMachine;
    }

    /**
     * @return BelongsTo<Discovery, $this>
     */
    public function discovery(): BelongsTo
    {
        return $this->belongsTo(Discovery::class);
    }

    /**
     * @return BelongsTo<DiscoveryEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(DiscoveryEntry::class, 'entry_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seeker_user_id');
    }

    /**
     * @return BelongsTo<DiscoveryEvidence, $this>
     */
    public function evidence(): BelongsTo
    {
        return $this->belongsTo(DiscoveryEvidence::class, 'evidence_id');
    }
}
