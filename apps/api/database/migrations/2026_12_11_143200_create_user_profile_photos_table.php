<?php

use App\Enums\ModerationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profile_photos', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('storage_disk', 32);
            $table->string('storage_path', 255);
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->string('moderation_status', 32)->default(ModerationStatus::Approved->value);
            $table->timestamps();

            $table->unique(['user_id', 'position']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE user_profile_photos ADD CONSTRAINT user_profile_photos_position_check CHECK (position >= 1 AND position <= 3)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profile_photos');
    }
};
