<?php

namespace App\Models;

use App\Domain\StateMachine\DiscoveryStateMachine;
use App\Domain\StateMachine\StatefulEntity;
use App\Domain\StateMachine\StateMachineInterface;
use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Discovery extends Model implements StatefulEntity
{
    /**
     * Intentionally excludes status, issuer_user_id, object_id, uuid, and moderation timestamps
     * so state can only change through StateTransitionEngine.
     *
     * @var list<string>
     */
    protected $fillable = [
        'coarse_region_code',
        'coarse_region_label',
        'pinned_lat',
        'pinned_lng',
        'max_seekers',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $discovery): void {
            if (empty($discovery->uuid)) {
                $discovery->uuid = (string) Str::uuid();
            }

            if ($discovery->mode === null) {
                $discovery->mode = DiscoveryMode::Open;
            }

            if ($discovery->status === null) {
                $discovery->status = DiscoveryStatus::Draft;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => DiscoveryMode::class,
            'status' => DiscoveryStatus::class,
            'pinned_lat' => 'float',
            'pinned_lng' => 'float',
            'max_seekers' => 'integer',
            'release_at' => 'datetime',
            'released_at' => 'datetime',
            'expires_at' => 'datetime',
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
        return new DiscoveryStateMachine;
    }

    /**
     * @return BelongsTo<SymbolonObject, $this>
     */
    public function object(): BelongsTo
    {
        return $this->belongsTo(SymbolonObject::class, 'object_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issuer_user_id');
    }

    /**
     * @return HasMany<DiscoveryEvidence, $this>
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(DiscoveryEvidence::class)->latest('id');
    }

    /**
     * @return HasMany<DiscoveryEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(DiscoveryEntry::class);
    }

    /**
     * @return HasMany<DiscoveryClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(DiscoveryClaim::class)->latest('id');
    }

    /**
     * @return HasOne<DiscoveryInterpretation, $this>
     */
    public function interpretation(): HasOne
    {
        return $this->hasOne(DiscoveryInterpretation::class);
    }

    /**
     * @return HasOne<JourneyRound, $this>
     */
    public function journeyRound(): HasOne
    {
        return $this->hasOne(JourneyRound::class);
    }

    /**
     * @return HasMany<StateTransition, $this>
     */
    public function transitions(): HasMany
    {
        return $this->hasMany(StateTransition::class, 'entity_id')
            ->where('entity_type', 'discovery')
            ->orderBy('id');
    }
}
