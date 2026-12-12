<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discoveries', function (Blueprint $table): void {
            $table->unsignedBigInteger('collection_point_id')->nullable()->change();
            $table->string('coarse_region_code', 32)->nullable()->index()->after('collection_point_id');
            $table->string('coarse_region_label', 100)->nullable()->after('coarse_region_code');
        });
    }

    public function down(): void
    {
        Schema::table('discoveries', function (Blueprint $table): void {
            $table->dropColumn(['coarse_region_code', 'coarse_region_label']);
        });
    }
};
