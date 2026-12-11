<?php

namespace Tests\Feature\Api\V1;

use App\Enums\AccountStatus;
use App\Enums\CoarseRegion;
use App\Enums\ModerationStatus;
use App\Enums\PlatformRole;
use App\Models\User;
use App\Models\UserProfilePhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private function validRegistrationPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'ana.silva@example.test',
            'password' => 'Symbolon2026!',
            'password_confirmation' => 'Symbolon2026!',
            'display_name' => 'Ana Silva',
            'birth_date' => Carbon::today()->subYears(30)->toDateString(),
            'bio' => 'Analog photography and quiet coastal walks.',
            'interests' => ['Photography', 'Architecture', 'Coffee'],
            'coarse_region_code' => CoarseRegion::Porto->value,
        ], $overrides);
    }

    public function test_adult_user_can_register_and_receives_bearer_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload());

        $response->assertCreated()
            ->assertJsonStructure([
                'token',
                'tokenType',
                'user' => [
                    'uuid',
                    'email',
                    'platformRole',
                    'accountStatus',
                    'profile' => [
                        'displayName',
                        'age',
                        'bio',
                        'interests',
                        'coarseRegionCode',
                        'coarseRegionLabel',
                        'moderationStatus',
                        'photos',
                    ],
                ],
            ])
            ->assertJsonPath('tokenType', 'Bearer')
            ->assertJsonPath('user.email', 'ana.silva@example.test')
            ->assertJsonPath('user.platformRole', PlatformRole::Member->value)
            ->assertJsonPath('user.accountStatus', AccountStatus::Active->value)
            ->assertJsonPath('user.profile.age', 30)
            ->assertJsonPath('user.profile.coarseRegionLabel', 'Porto region')
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.profile.birth_date')
            ->assertJsonMissingPath('user.profile.birthDate');

        $this->assertStringContainsString('|sym_', (string) $response->json('token'));

        $this->assertDatabaseHas('users', [
            'email' => 'ana.silva@example.test',
            'platform_role' => PlatformRole::Member->value,
            'account_status' => AccountStatus::Active->value,
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'display_name' => 'Ana Silva',
            'coarse_region_code' => CoarseRegion::Porto->value,
        ]);
    }

    public function test_underage_registration_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload([
            'birth_date' => Carbon::today()->subYears(17)->toDateString(),
        ]));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['birth_date']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_profiles', 0);
    }

    public function test_login_logout_and_generic_error_prevent_enumeration(): void
    {
        $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload())->assertCreated();

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => 'ana.silva@example.test',
            'password' => 'WrongPassword99',
        ]);
        $unknownEmail = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.test',
            'password' => 'WrongPassword99',
        ]);

        $wrongPassword->assertUnauthorized()->assertExactJson(['message' => 'Invalid credentials.']);
        $unknownEmail->assertUnauthorized()->assertExactJson(['message' => 'Invalid credentials.']);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'ANA.SILVA@example.test',
            'password' => 'Symbolon2026!',
        ]);
        $login->assertOk();
        $token = (string) $login->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        // Reset cached guard state between requests in the same test method.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_suspended_account_cannot_login_or_use_existing_token(): void
    {
        $register = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload())->assertCreated();
        $token = (string) $register->json('token');

        $user = User::query()->where('email', 'ana.silva@example.test')->firstOrFail();
        $user->account_status = AccountStatus::Suspended;
        $user->save();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ana.silva@example.test',
            'password' => 'Symbolon2026!',
        ])->assertUnauthorized()->assertExactJson(['message' => 'Invalid credentials.']);

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_profile_update_blocks_mass_assignment_and_xss_or_crlf_payloads(): void
    {
        $register = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload())->assertCreated();
        $token = (string) $register->json('token');

        // Attempt HTML/XSS payload in display_name and bio.
        $this->withToken($token)->putJson('/api/v1/me/profile', [
            'display_name' => '<script>alert(1)</script>',
            'bio' => 'Hello <img src=x onerror=alert(1)>',
            'interests' => ['Art'],
            'coarse_region_code' => CoarseRegion::Porto->value,
        ])->assertUnprocessable()->assertJsonValidationErrors(['display_name', 'bio']);

        // Attempt CRLF injection in display_name.
        $this->withToken($token)->putJson('/api/v1/me/profile', [
            'display_name' => "Ana\r\nX-Injected: true",
            'bio' => 'Clean bio',
            'interests' => ['Art'],
            'coarse_region_code' => CoarseRegion::Porto->value,
        ])->assertUnprocessable()->assertJsonValidationErrors(['display_name']);

        // Valid update with extra protected fields that must be ignored.
        $update = $this->withToken($token)->putJson('/api/v1/me/profile', [
            'display_name' => 'Ana M.',
            'bio' => 'Collecting small ceramics and cinema tickets.',
            'interests' => ['Ceramics', 'Cinema'],
            'coarse_region_code' => CoarseRegion::Braga->value,
            'platform_role' => PlatformRole::Admin->value,
            'account_status' => AccountStatus::Suspended->value,
            'moderation_status' => ModerationStatus::Rejected->value,
            'birth_date' => '1950-01-01',
        ]);

        $update->assertOk()
            ->assertJsonPath('user.platformRole', PlatformRole::Member->value)
            ->assertJsonPath('user.accountStatus', AccountStatus::Active->value)
            ->assertJsonPath('user.profile.displayName', 'Ana M.')
            ->assertJsonPath('user.profile.coarseRegionLabel', 'Braga region')
            ->assertJsonPath('user.profile.age', 30);
    }

    public function test_profile_photos_enforce_max_three_magic_mime_exif_strip_and_ownership(): void
    {
        Storage::fake('local');

        $ana = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload())->assertCreated();
        $anaToken = (string) $ana->json('token');

        $pedro = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload([
            'email' => 'pedro@example.test',
            'display_name' => 'Pedro',
        ]))->assertCreated();
        $pedroToken = (string) $pedro->json('token');

        // Reject disguised SVG uploaded with .jpg extension.
        $fakeSvg = UploadedFile::fake()->createWithContent(
            'avatar.jpg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );
        $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => $fakeSvg], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        // Upload 3 valid images (inject a synthetic JPEG comment marker into the first to verify GD re-encode strips metadata).
        $jpegWithMetadata = $this->createJpegWithComment('GPS_EXIF_LEAK_41.1579_-8.6291');

        $firstUpload = $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => $jpegWithMetadata], ['Accept' => 'application/json'])
            ->assertCreated();
        $firstPhotoUuid = (string) $firstUpload->json('photo.uuid');
        $signedPhotoUrl = (string) $firstUpload->json('photo.url');

        // Verify stored file has metadata stripped and lives outside webroot on private disk.
        $storedPhoto = UserProfilePhoto::query()->where('uuid', $firstPhotoUuid)->firstOrFail();
        $storedBytes = Storage::disk('local')->get($storedPhoto->storage_path);
        $this->assertNotNull($storedBytes);
        $this->assertStringNotContainsString('GPS_EXIF_LEAK_41.1579_-8.6291', $storedBytes);

        // Verify signed URL streams safely with nosniff, while unsigned URL is forbidden.
        $this->get($signedPhotoUrl)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson("/api/v1/photos/{$firstPhotoUuid}")->assertForbidden();

        // Upload photos 2 and 3.
        $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => UploadedFile::fake()->image('two.png', 200, 200)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.position', 2);

        $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => UploadedFile::fake()->image('three.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.position', 3);

        // 4th photo must be rejected.
        $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => UploadedFile::fake()->image('four.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo']);

        // BOLA/IDOR check: Pedro cannot delete Ana's photo.
        $this->app['auth']->forgetGuards();
        $this->withToken($pedroToken)
            ->deleteJson("/api/v1/me/photos/{$firstPhotoUuid}")
            ->assertForbidden();

        // Ana can delete her own photo, and slot 1 becomes available again.
        $this->app['auth']->forgetGuards();
        $this->withToken($anaToken)
            ->deleteJson("/api/v1/me/photos/{$firstPhotoUuid}")
            ->assertNoContent();
        Storage::disk('local')->assertMissing($storedPhoto->storage_path);

        $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => UploadedFile::fake()->image('replacement.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('photo.position', 1);
    }

    public function test_public_profile_enforces_strict_privacy_boundary(): void
    {
        Storage::fake('local');

        $ana = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload())->assertCreated();
        $anaUuid = (string) $ana->json('user.uuid');
        $anaToken = (string) $ana->json('token');

        $photoRes = $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => UploadedFile::fake()->image('one.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertCreated();
        $pendingPhotoRes = $this->withToken($anaToken)
            ->post('/api/v1/me/photos', ['photo' => UploadedFile::fake()->image('two.jpg', 200, 200)], ['Accept' => 'application/json'])
            ->assertCreated();

        // Mark second photo pending — must not appear on peer public profile.
        $pendingPhoto = UserProfilePhoto::query()->where('uuid', $pendingPhotoRes->json('photo.uuid'))->firstOrFail();
        $pendingPhoto->moderation_status = ModerationStatus::Pending;
        $pendingPhoto->save();

        $pedro = $this->postJson('/api/v1/auth/register', $this->validRegistrationPayload([
            'email' => 'pedro@example.test',
            'display_name' => 'Pedro',
        ]))->assertCreated();
        $pedroToken = (string) $pedro->json('token');

        $this->app['auth']->forgetGuards();
        $publicRes = $this->withToken($pedroToken)
            ->getJson("/api/v1/profiles/{$anaUuid}")
            ->assertOk();

        $profileData = $publicRes->json('profile');
        $this->assertSame(
            ['userUuid', 'displayName', 'age', 'bio', 'interests', 'coarseRegionLabel', 'photos'],
            array_keys($profileData)
        );
        $this->assertCount(1, $profileData['photos']);
        $this->assertSame($photoRes->json('photo.uuid'), $profileData['photos'][0]['uuid']);
        $this->assertArrayNotHasKey('email', $profileData);
        $this->assertArrayNotHasKey('birth_date', $profileData);
        $this->assertArrayNotHasKey('platformRole', $profileData);
        $this->assertArrayNotHasKey('accountStatus', $profileData);
    }

    public function test_security_headers_and_auth_rate_limiting_are_enforced(): void
    {
        $response = $this->getJson('/api/v1/regions');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'");

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'ratelimit@example.test',
                'password' => 'InvalidPass123',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ratelimit@example.test',
            'password' => 'InvalidPass123',
        ])->assertTooManyRequests();
    }

    private function createJpegWithComment(string $comment): UploadedFile
    {
        $img = imagecreatetruecolor(64, 64);
        $bg = imagecolorallocate($img, 45, 74, 59);
        imagefill($img, 0, 0, $bg);
        ob_start();
        imagejpeg($img, null, 90);
        $jpegBytes = (string) ob_get_clean();
        imagedestroy($img);

        // Insert a JPEG COM (0xFFFE) segment right after SOI (0xFFD8) simulating embedded EXIF/metadata.
        $length = strlen($comment) + 2;
        $comSegment = "\xFF\xFE".pack('n', $length).$comment;
        $payload = substr($jpegBytes, 0, 2).$comSegment.substr($jpegBytes, 2);

        return UploadedFile::fake()->createWithContent('with_exif.jpg', $payload);
    }
}
