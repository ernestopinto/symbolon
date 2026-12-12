<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JourneyRound extends Model
{
    /**
     * Intentionally empty — rounds are managed exclusively through JourneyService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $round): void {
            if (empty($round->uuid)) {
                $round->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cycle_number' => 'integer',
            'round_number' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Journey, $this>
     */
    public function journey(): BelongsTo
    {
        return $this->belongsTo(Journey::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issuer_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function designatedSeeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'designated_seeker_user_id');
    }

    /**
     * @return BelongsTo<Discovery, $this>
     */
    public function discovery(): BelongsTo
    {
        return $this->belongsTo(Discovery::class);
    }
}
