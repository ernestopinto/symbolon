<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_interpretations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('discovery_id')->unique()->constrained('discoveries')->restrictOnDelete();
            $table->foreignId('seeker_user_id')->constrained('users')->restrictOnDelete();
            $table->string('response_text', 200);
            $table->timestamp('submitted_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_interpretations');
    }
};
