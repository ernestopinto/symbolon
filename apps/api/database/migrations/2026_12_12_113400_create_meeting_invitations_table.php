<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_invitations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('journey_id')->constrained('journeys')->restrictOnDelete();
            $table->foreignId('proposed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('place_label', 120);
            $table->decimal('public_lat', 10, 7);
            $table->decimal('public_lng', 10, 7);
            $table->timestamp('scheduled_for');
            $table->string('note', 240)->nullable();
            $table->string('status', 24)->default('proposed')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->index(['journey_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_invitations');
    }
};
