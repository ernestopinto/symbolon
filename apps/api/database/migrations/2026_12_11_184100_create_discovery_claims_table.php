<?php

use App\Enums\ClaimStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_claims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('discovery_id')->constrained('discoveries')->restrictOnDelete();
            $table->foreignId('entry_id')->constrained('discovery_entries')->restrictOnDelete();
            $table->foreignId('seeker_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('evidence_id')->constrained('discovery_evidences')->restrictOnDelete();
            $table->string('status', 32)->default(ClaimStatus::PendingVerification->value)->index();
            $table->boolean('is_winner')->default(false);
            $table->string('idempotency_key', 64);
            $table->timestamp('server_received_at');
            $table->string('decision_reason', 300)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['discovery_id', 'seeker_user_id', 'idempotency_key'], 'discovery_claims_idempotency_unique');
            $table->index(['discovery_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE UNIQUE INDEX discovery_claims_single_winner_unique ON discovery_claims (discovery_id) WHERE is_winner = true'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_claims');
    }
};
