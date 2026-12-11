<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UserProfilePhoto extends Model
{
    /**
     * Intentionally excludes user_id, uuid, and moderation_status.
     *
     * @var list<string>
     */
    protected $fillable = [
        'position',
        'storage_disk',
        'storage_path',
        'mime_type',
        'size_bytes',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'storage_disk',
        'storage_path',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $photo): void {
            if (empty($photo->uuid)) {
                $photo->uuid = (string) Str::uuid();
            }

            if ($photo->moderation_status === null) {
                $photo->moderation_status = ModerationStatus::Approved;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'size_bytes' => 'integer',
            'moderation_status' => ModerationStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
