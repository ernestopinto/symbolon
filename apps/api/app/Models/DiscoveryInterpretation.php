<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DiscoveryInterpretation extends Model
{
    /**
     * Intentionally empty — interpretations are created exclusively through JourneyService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $interpretation): void {
            if (empty($interpretation->uuid)) {
                $interpretation->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Discovery, $this>
     */
    public function discovery(): BelongsTo
    {
        return $this->belongsTo(Discovery::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seeker_user_id');
    }
}
