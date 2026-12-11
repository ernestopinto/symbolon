<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\CoarseRegion;
use App\Enums\ModerationStatus;
use App\Enums\PlatformRole;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * @param  array{
     *     email: string,
     *     password: string,
     *     display_name: string,
     *     birth_date: string,
     *     bio?: string|null,
     *     interests?: list<string>,
     *     coarse_region_code: string,
     *     device_name?: string|null
     * }  $validated
     * @return array{user: User, token: string}
     */
    public function register(array $validated): array
    {
        $region = CoarseRegion::from($validated['coarse_region_code']);
        $normalizedEmail = strtolower(trim($validated['email']));
        $displayName = trim($validated['display_name']);
        $deviceName = trim((string) ($validated['device_name'] ?? 'symbolon-client')) ?: 'symbolon-client';

        /** @var User $user */
        $user = DB::transaction(function () use ($validated, $normalizedEmail, $displayName, $region): User {
            $user = new User([
                'name' => $displayName,
                'email' => $normalizedEmail,
                'password' => $validated['password'],
            ]);
            $user->platform_role = PlatformRole::Member;
            $user->account_status = AccountStatus::Active;
            $user->save();

            $profile = new UserProfile([
                'display_name' => $displayName,
                'birth_date' => $validated['birth_date'],
                'bio' => isset($validated['bio']) ? trim($validated['bio']) : null,
                'interests' => $this->normalizeInterests($validated['interests'] ?? []),
                'coarse_region_code' => $region->value,
                'coarse_region_label' => $region->label(),
            ]);
            $profile->user_id = $user->id;
            $profile->moderation_status = ModerationStatus::Approved;
            $profile->save();

            return $user;
        });

        $token = $user->createToken($deviceName)->plainTextToken;
        $user->load(['profile', 'profilePhotos']);

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    public function login(string $email, string $password, ?string $deviceName = null): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = User::query()->where('email', $normalizedEmail)->first();

        // Always return a generic authentication failure to prevent email/status enumeration.
        if ($user === null || ! Hash::check($password, $user->password) || $user->isSuspended()) {
            throw new AuthenticationException('Invalid credentials.');
        }

        $tokenName = trim((string) ($deviceName ?? 'symbolon-client')) ?: 'symbolon-client';
        $token = $user->createToken($tokenName)->plainTextToken;
        $user->load(['profile', 'profilePhotos']);

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    /**
     * @param  list<string>  $interests
     * @return list<string>
     */
    private function normalizeInterests(array $interests): array
    {
        $clean = array_map(static fn (string $tag): string => trim($tag), $interests);
        $nonEmpty = array_filter($clean, static fn (string $tag): bool => $tag !== '');

        return array_values(array_unique($nonEmpty));
    }
}
