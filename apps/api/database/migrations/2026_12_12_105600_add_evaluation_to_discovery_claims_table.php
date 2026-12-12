<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_claims', function (Blueprint $table): void {
            $table->jsonb('evaluation_summary')->nullable()->after('decision_reason');
            $table->unsignedSmallInteger('retry_count')->default(0)->after('evaluation_summary');
        });
    }

    public function down(): void
    {
        Schema::table('discovery_claims', function (Blueprint $table): void {
            $table->dropColumn(['evaluation_summary', 'retry_count']);
        });
    }
};
