<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journey_messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('journey_id')->constrained('journeys')->restrictOnDelete();
            $table->foreignId('sender_user_id')->constrained('users')->restrictOnDelete();
            $table->string('body', 1000);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['journey_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journey_messages');
    }
};
