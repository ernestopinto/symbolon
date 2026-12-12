<?php

namespace App\Models;

use App\Enums\ObjectCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SymbolonObject extends Model
{
    /**
     * Intentionally excludes issuer_user_id and uuid.
     *
     * @var list<string>
     */
    protected $fillable = [
        'category',
        'title',
        'hint',
        'requires_interpretation',
        'policy_attested_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $object): void {
            if (empty($object->uuid)) {
                $object->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ObjectCategory::class,
            'requires_interpretation' => 'boolean',
            'policy_attested_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issuer_user_id');
    }
}
