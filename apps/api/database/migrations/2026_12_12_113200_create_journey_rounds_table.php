<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journey_rounds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('journey_id')->constrained('journeys')->restrictOnDelete();
            $table->unsignedSmallInteger('cycle_number');
            $table->unsignedSmallInteger('round_number');
            $table->foreignId('issuer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('designated_seeker_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('discovery_id')->nullable()->unique()->constrained('discoveries')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['journey_id', 'cycle_number', 'round_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_rounds');
    }
};
