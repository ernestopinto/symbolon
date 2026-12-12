<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_evidences', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('discovery_id')->constrained('discoveries')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('capture_session_id')->nullable()->constrained('capture_sessions')->restrictOnDelete();
            $table->string('role', 32);
            $table->string('storage_disk', 32);
            $table->string('storage_path', 255);
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->decimal('captured_lat', 10, 7);
            $table->decimal('captured_lng', 10, 7);
            $table->decimal('gps_accuracy_meters', 8, 2);
            $table->decimal('distance_to_spot_meters', 8, 2);
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->index(['discovery_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_evidences');
    }
};
