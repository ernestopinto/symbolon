<?php

use App\Enums\ModerationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('display_name', 60);
            $table->date('birth_date');
            $table->string('bio', 500)->nullable();
            $table->jsonb('interests')->default('[]');
            $table->string('coarse_region_code', 32)->index();
            $table->string('coarse_region_label', 100);
            $table->string('moderation_status', 32)->default(ModerationStatus::Approved->value);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
