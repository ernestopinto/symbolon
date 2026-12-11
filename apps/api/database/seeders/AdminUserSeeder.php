<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\CoarseRegion;
use App\Enums\ModerationStatus;
use App\Enums\PlatformRole;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower(trim((string) env('SYMBOLON_ADMIN_EMAIL', '')));
        $password = (string) env('SYMBOLON_ADMIN_PASSWORD', '');
        $displayName = trim((string) env('SYMBOLON_ADMIN_NAME', ''));
        $birthDate = trim((string) env('SYMBOLON_ADMIN_BIRTH_DATE', '1990-01-01'));
        $regionCode = trim((string) env('SYMBOLON_ADMIN_REGION', CoarseRegion::Porto->value));

        if ($email === '' || $password === '' || $displayName === '') {
            throw new RuntimeException(
                'SYMBOLON_ADMIN_EMAIL, SYMBOLON_ADMIN_PASSWORD, and SYMBOLON_ADMIN_NAME must be set to seed an admin user.'
            );
        }

        $region = CoarseRegion::from($regionCode);

        DB::transaction(function () use ($email, $password, $displayName, $birthDate, $region): void {
            $user = User::query()->where('email', $email)->first() ?? new User;
            $user->name = $displayName;
            $user->email = $email;
            $user->password = $password;
            $user->platform_role = PlatformRole::Admin;
            $user->account_status = AccountStatus::Active;
            $user->email_verified_at = $user->email_verified_at ?? now();
            $user->save();

            $profile = UserProfile::query()->where('user_id', $user->id)->first() ?? new UserProfile;
            $profile->user_id = $user->id;
            $profile->display_name = $displayName;
            $profile->birth_date = $birthDate;
            $profile->coarse_region_code = $region->value;
            $profile->coarse_region_label = $region->label();
            $profile->interests = $profile->interests ?? [];
            $profile->moderation_status = ModerationStatus::Approved;
            $profile->save();
        });
    }
}
