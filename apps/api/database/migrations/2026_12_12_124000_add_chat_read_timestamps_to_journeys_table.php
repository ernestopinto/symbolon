<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journeys', function (Blueprint $table): void {
            $table->timestamp('initiator_last_read_at')->nullable()->after('chat_counterpart_consented_at');
            $table->timestamp('counterpart_last_read_at')->nullable()->after('initiator_last_read_at');
        });
    }

    public function down(): void
    {
        Schema::table('journeys', function (Blueprint $table): void {
            $table->dropColumn(['initiator_last_read_at', 'counterpart_last_read_at']);
        });
    }
};
