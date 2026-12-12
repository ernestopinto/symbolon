<?php

use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discoveries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('object_id')->unique()->constrained('symbolon_objects')->restrictOnDelete();
            $table->foreignId('issuer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('collection_point_id')->constrained('collection_points')->restrictOnDelete();
            $table->string('mode', 24)->default(DiscoveryMode::Open->value);
            $table->string('status', 40)->default(DiscoveryStatus::Draft->value)->index();
            $table->decimal('pinned_lat', 10, 7)->nullable();
            $table->decimal('pinned_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('max_seekers')->default(5);
            $table->string('rejection_reason', 300)->nullable();
            $table->timestamp('release_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['issuer_user_id', 'status']);
            $table->index(['status', 'mode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discoveries');
    }
};
