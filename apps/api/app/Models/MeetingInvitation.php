<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MeetingInvitation extends Model
{
    /**
     * Intentionally empty — invitations are managed exclusively through JourneyService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected static function booted(): void
    {
        static::creating(function (self $invitation): void {
            if (empty($invitation->uuid)) {
                $invitation->uuid = (string) Str::uuid();
            }

            if ($invitation->status === null) {
                $invitation->status = MeetingStatus::Proposed;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'public_lat' => 'float',
            'public_lng' => 'float',
            'scheduled_for' => 'datetime',
            'status' => MeetingStatus::class,
            'responded_at' => 'datetime',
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
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_user_id');
    }
}
