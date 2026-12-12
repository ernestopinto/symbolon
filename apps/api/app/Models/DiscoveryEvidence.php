<?php

namespace App\Models;

use App\Enums\EvidenceRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DiscoveryEvidence extends Model
{
    protected $table = 'discovery_evidences';

    /**
     * Strictly private evidence record; never exposed directly to peers.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'storage_disk',
        'storage_path',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $evidence): void {
            if (empty($evidence->uuid)) {
                $evidence->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => EvidenceRole::class,
            'size_bytes' => 'integer',
            'captured_lat' => 'float',
            'captured_lng' => 'float',
            'gps_accuracy_meters' => 'float',
            'distance_to_spot_meters' => 'float',
            'captured_at' => 'datetime',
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
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }
}
