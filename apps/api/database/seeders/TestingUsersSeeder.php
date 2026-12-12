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

class TestingUsersSeeder extends Seeder
{
    /**
     * Synthetic local/testing users documented in docs/testing-users.md.
     *
     * @return list<array{
     *     email: string,
     *     password: string,
     *     display_name: string,
     *     birth_date: string,
     *     coarse_region: CoarseRegion,
     *     bio: string,
     *     interests: list<string>
     * }>
     */
    private function users(): array
    {
        return [
            [
                'email' => 'ana.porto@symbolon.test',
                'password' => 'symbolon1',
                'display_name' => 'Ana',
                'birth_date' => '1988-05-14',
                'coarse_region' => CoarseRegion::Porto,
                'bio' => 'Drawn to quiet alleys, analog film, and small handmade objects with a story.',
                'interests' => ['Art', 'Nature', 'Architecture', 'Photography'],
            ],
            [
                'email' => 'pedro.porto@symbolon.test',
                'password' => 'symbolon2',
                'display_name' => 'Pedro',
                'birth_date' => '1981-09-22',
                'coarse_region' => CoarseRegion::Porto,
                'bio' => 'Independent cinema, vinyl records, and slow walks along the river.',
                'interests' => ['Cinema', 'Music', 'Travel', 'Coffee'],
            ],
            [
                'email' => 'clara.braga@symbolon.test',
                'password' => 'symbolon3',
                'display_name' => 'Clara',
                'birth_date' => '1997-03-08',
                'coarse_region' => CoarseRegion::Braga,
                'bio' => 'Ceramics hobbyist and independent bookstore wanderer exploring northern trails.',
                'interests' => ['Ceramics', 'Books', 'Hiking', 'Design'],
            ],
        ];
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('TestingUsersSeeder may only run in local or testing environments.');
        }

        DB::transaction(function (): void {
            foreach ($this->users() as $data) {
                $user = User::query()->where('email', $data['email'])->first() ?? new User;
                $user->name = $data['display_name'];
                $user->email = $data['email'];
                $user->password = $data['password'];
                $user->platform_role = PlatformRole::Member;
                $user->account_status = AccountStatus::Active;
                $user->email_verified_at = $user->email_verified_at ?? now();
                $user->save();

                $profile = UserProfile::query()->where('user_id', $user->id)->first() ?? new UserProfile;
                $profile->user_id = $user->id;
                $profile->display_name = $data['display_name'];
                $profile->birth_date = $data['birth_date'];
                $profile->bio = $data['bio'];
                $profile->interests = $data['interests'];
                $profile->coarse_region_code = $data['coarse_region']->value;
                $profile->coarse_region_label = $data['coarse_region']->label();
                $profile->moderation_status = ModerationStatus::Approved;
                $profile->save();
            }
        });
    }
}
