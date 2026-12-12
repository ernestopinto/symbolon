<?php

namespace App\Models;

use App\Enums\DiscoveryEntryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class DiscoveryEntry extends Model
{
    /**
     * All fields controlled by SeekerDiscoveryService to prevent mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $entry): void {
            if (empty($entry->uuid)) {
                $entry->uuid = (string) Str::uuid();
            }

            if ($entry->status === null) {
                $entry->status = DiscoveryEntryStatus::Enrolled;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DiscoveryEntryStatus::class,
            'enrolled_at' => 'datetime',
            'closed_at' => 'datetime',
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

    /**
     * @return HasMany<DiscoveryClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(DiscoveryClaim::class, 'entry_id')->latest('id');
    }
}
