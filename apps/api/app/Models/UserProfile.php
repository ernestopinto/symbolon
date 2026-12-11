<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    /**
     * Intentionally excludes user_id and moderation_status to prevent mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'display_name',
        'birth_date',
        'bio',
        'interests',
        'coarse_region_code',
        'coarse_region_label',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'birth_date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $profile): void {
            if ($profile->moderation_status === null) {
                $profile->moderation_status = ModerationStatus::Approved;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'interests' => 'array',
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

    /**
     * @return Attribute<int, never>
     */
    protected function age(): Attribute
    {
        return Attribute::get(fn (): int => $this->birth_date->age);
    }
}
