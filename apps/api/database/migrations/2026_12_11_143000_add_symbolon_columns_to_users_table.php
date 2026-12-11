<?php

use App\Enums\AccountStatus;
use App\Enums\PlatformRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('uuid')->unique()->after('id');
            $table->string('platform_role', 32)->default(PlatformRole::Member->value)->after('password');
            $table->string('account_status', 32)->default(AccountStatus::Active->value)->after('platform_role');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['uuid', 'platform_role', 'account_status']);
        });
    }
};
