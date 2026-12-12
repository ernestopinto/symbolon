<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_evidences', function (Blueprint $table): void {
            $table->string('sha256_hash', 64)->nullable()->index()->after('size_bytes');
            $table->string('perceptual_hash', 32)->nullable()->index()->after('sha256_hash');
        });
    }

    public function down(): void
    {
        Schema::table('discovery_evidences', function (Blueprint $table): void {
            $table->dropColumn(['sha256_hash', 'perceptual_hash']);
        });
    }
};
