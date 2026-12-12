<?php

use App\Enums\DiscoveryEntryStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_entries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('discovery_id')->constrained('discoveries')->restrictOnDelete();
            $table->foreignId('seeker_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 32)->default(DiscoveryEntryStatus::Enrolled->value)->index();
            $table->timestamp('enrolled_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['discovery_id', 'seeker_user_id']);
            $table->index(['seeker_user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_entries');
    }
};
