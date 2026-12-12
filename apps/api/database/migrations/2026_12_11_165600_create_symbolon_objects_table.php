<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('symbolon_objects', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('issuer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 40);
            $table->string('title', 80);
            $table->string('hint', 240)->nullable();
            $table->boolean('requires_interpretation')->default(false);
            $table->timestamp('policy_attested_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('symbolon_objects');
    }
};
