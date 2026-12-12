<?php

use App\Enums\JourneyStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journeys', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('initiator_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('counterpart_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('origin_discovery_id')->unique()->constrained('discoveries')->restrictOnDelete();
            $table->string('status', 40)->default(JourneyStatus::ReciprocalRoundOpen->value)->index();
            $table->unsignedSmallInteger('completed_cycles_count')->default(0);
            $table->foreignId('chat_proposed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('chat_initiator_consented_at')->nullable();
            $table->timestamp('chat_counterpart_consented_at')->nullable();
            $table->foreignId('next_cycle_proposed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('paused_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('close_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['initiator_user_id', 'status']);
            $table->index(['counterpart_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journeys');
    }
};
