<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CoarseRegion;
use App\Enums\DiscoveryStatus;
use App\Enums\ObjectCategory;
use App\Enums\PlatformRole;
use App\Models\Discovery;
use App\Models\DiscoveryEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DiscoveryIssueFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{user: User, token: string}
     */
    private function createUserWithToken(string $email, string $displayName, PlatformRole $role = PlatformRole::Member): array
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'password' => 'Symbolon2026!',
            'password_confirmation' => 'Symbolon2026!',
            'display_name' => $displayName,
            'birth_date' => Carbon::today()->subYears(32)->toDateString(),
            'coarse_region_code' => CoarseRegion::Porto->value,
        ])->assertCreated();

        $user = User::query()->where('email', $email)->firstOrFail();

        if ($role !== PlatformRole::Member) {
            $user->platform_role = $role;
            $user->save();
        }

        return [
            'user' => $user,
            'token' => (string) $register->json('token'),
        ];
    }

    public function test_full_free_pin_issue_placement_auto_approval_and_privacy_flow(): void
    {
        Storage::fake('local');

        $issuer = $this->createUserWithToken('issuer@symbolon.test', 'Ana');
        $seeker = $this->createUserWithToken('seeker@symbolon.test', 'Pedro');
        $admin = $this->createUserWithToken('mod@symbolon.test', 'Admin', PlatformRole::Admin);

        // 1. Fetch object categories (no pre-seeded pickup spot catalogue required).
        $this->getJson('/api/v1/object-categories')
            ->assertOk()
            ->assertJsonStructure(['categories']);

        // 2. Issuer freely pins any spot on the map (e.g., anywhere in Porto).
        $pinnedLat = 41.14961;
        $pinnedLng = -8.61099;

        $this->app['auth']->forgetGuards();
        $draft = $this->withToken($issuer['token'])->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Porto region',
            'coarse_region_code' => CoarseRegion::Porto->value,
            'category' => ObjectCategory::CeramicCraft->value,
            'title' => 'Small terracotta bird',
            'hint' => 'Resting near the stone bench facing the river.',
            'requires_interpretation' => true,
            'policy_attested' => true,
            'pinned_lat' => $pinnedLat,
            'pinned_lng' => $pinnedLng,
        ]);

        $draft->assertCreated()
            ->assertJsonPath('discovery.status', DiscoveryStatus::Draft->value)
            ->assertJsonPath('discovery.coarseRegionLabel', 'Porto region');
        $discoveryUuid = (string) $draft->json('discovery.uuid');

        // 3. Enforce max 1 active open discovery per issuer.
        $this->withToken($issuer['token'])->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Porto region',
            'category' => ObjectCategory::WoodenMiniature->value,
            'title' => 'Second object blocked',
            'policy_attested' => true,
            'pinned_lat' => $pinnedLat,
            'pinned_lng' => $pinnedLng,
        ])->assertUnprocessable()->assertJsonValidationErrors(['discovery']);

        // 4. Illegal transition shortcut: Admin cannot approve a draft before placement evidence is submitted.
        $this->app['auth']->forgetGuards();
        $this->withToken($admin['token'])
            ->postJson("/api/v1/admin/discoveries/{$discoveryUuid}/approve")
            ->assertConflict();

        // 5. Request single-use capture nonce and submit placement photo + GPS -> auto-approved to open_for_discovery (DEC-011).
        $this->app['auth']->forgetGuards();
        $captureRes = $this->withToken($issuer['token'])
            ->postJson("/api/v1/discoveries/{$discoveryUuid}/capture-session")
            ->assertCreated();
        $nonce = (string) $captureRes->json('captureSession.nonce');

        $jpegWithExif = $this->createJpegWithComment('EXIF_GPS_SECRET_41.1496_-8.6109');
        $placement = $this->withToken($issuer['token'])->post(
            "/api/v1/discoveries/{$discoveryUuid}/placement",
            [
                'capture_nonce' => $nonce,
                'pinned_lat' => $pinnedLat,
                'pinned_lng' => $pinnedLng,
                'captured_lat' => $pinnedLat + 0.0001,
                'captured_lng' => $pinnedLng + 0.0001,
                'gps_accuracy_meters' => 12.5,
                'photo' => $jpegWithExif,
            ],
            ['Accept' => 'application/json']
        );

        $placement->assertOk()
            ->assertJsonPath('discovery.status', DiscoveryStatus::OpenForDiscovery->value);

        $states = collect($placement->json('discovery.transitions'))->pluck('toState')->all();
        $this->assertSame([
            'draft',
            'pending_validation',
            'approved_waiting_release',
            'open_for_discovery',
        ], $states);

        // Verify EXIF stripped on private disk & signed evidence URL streams with nosniff.
        $evidenceUuid = (string) $placement->json('discovery.placementEvidence.uuid');
        $signedUrl = (string) $placement->json('discovery.placementEvidence.photoUrl');
        $evidence = DiscoveryEvidence::query()->where('uuid', $evidenceUuid)->firstOrFail();
        $storedBytes = Storage::disk('local')->get($evidence->storage_path);
        $this->assertNotNull($storedBytes);
        $this->assertStringNotContainsString('EXIF_GPS_SECRET_41.1496_-8.6109', $storedBytes);

        $this->get($signedUrl)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson("/api/v1/evidences/{$evidenceUuid}")->assertForbidden();

        // 6. Anti-replay: reusing consumed nonce fails closed.
        $this->withToken($issuer['token'])->post(
            "/api/v1/discoveries/{$discoveryUuid}/placement",
            [
                'capture_nonce' => $nonce,
                'pinned_lat' => $pinnedLat,
                'pinned_lng' => $pinnedLng,
                'captured_lat' => $pinnedLat,
                'captured_lng' => $pinnedLng,
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->image('replay.jpg', 120, 120),
            ],
            ['Accept' => 'application/json']
        )->assertUnprocessable()->assertJsonValidationErrors(['capture_nonce']);

        // 7. RBAC: regular member cannot access admin endpoints.
        $this->app['auth']->forgetGuards();
        $this->withToken($seeker['token'])->getJson('/api/v1/admin/discoveries/pending')->assertForbidden();
        $this->withToken($seeker['token'])->postJson("/api/v1/admin/discoveries/{$discoveryUuid}/approve")->assertForbidden();

        // 8. Public discovery listing privacy check: immediately live with ZERO exact coordinates & ZERO evidence URLs!
        $this->app['auth']->forgetGuards();
        $publicFeed = $this->withToken($seeker['token'])
            ->getJson('/api/v1/discoveries')
            ->assertOk()
            ->assertJsonCount(1, 'discoveries');

        $item = $publicFeed->json('discoveries.0');
        $this->assertArrayNotHasKey('pinnedLat', $item);
        $this->assertArrayNotHasKey('pinnedLng', $item);
        $this->assertArrayNotHasKey('latitude', $item);
        $this->assertArrayNotHasKey('longitude', $item);
        $this->assertArrayNotHasKey('placementEvidence', $item);
        $this->assertSame('Porto region', $item['coarseRegionLabel']);
        $this->assertSame('Ana', $item['issuer']['displayName']);
        $this->assertArrayNotHasKey('email', $item['issuer']);
    }

    public function test_global_pin_anywhere_gps_proximity_bola_and_moderation_rejection_rules(): void
    {
        Storage::fake('local');

        $issuer = $this->createUserWithToken('issuer2@symbolon.test', 'Linh');
        $other = $this->createUserWithToken('other@symbolon.test', 'Clara');
        $admin = $this->createUserWithToken('mod2@symbolon.test', 'Mod', PlatformRole::Moderator);

        // Pin anywhere in the world — e.g., Ho Chi Minh City, Vietnam!
        $hcmcLat = 10.776889;
        $hcmcLng = 106.700806;

        $this->app['auth']->forgetGuards();
        $draft = $this->withToken($issuer['token'])->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Ho Chi Minh City',
            'category' => ObjectCategory::NaturalObject->value,
            'title' => 'Carved lotus stone',
            'policy_attested' => true,
            'pinned_lat' => $hcmcLat,
            'pinned_lng' => $hcmcLng,
        ])->assertCreated();
        $discoveryUuid = (string) $draft->json('discovery.uuid');

        // BOLA: another user cannot request capture session, cancel, or read transitions.
        $this->app['auth']->forgetGuards();
        $this->withToken($other['token'])->postJson("/api/v1/discoveries/{$discoveryUuid}/capture-session")->assertForbidden();
        $this->withToken($other['token'])->postJson("/api/v1/discoveries/{$discoveryUuid}/cancel")->assertForbidden();
        $this->withToken($other['token'])->getJson("/api/v1/discoveries/{$discoveryUuid}/transitions")->assertForbidden();

        // Out-of-range GPS (~5 km away from issuer's own pin) is rejected.
        $this->app['auth']->forgetGuards();
        $nonce = (string) $this->withToken($issuer['token'])
            ->postJson("/api/v1/discoveries/{$discoveryUuid}/capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($issuer['token'])->post(
            "/api/v1/discoveries/{$discoveryUuid}/placement",
            [
                'capture_nonce' => $nonce,
                'pinned_lat' => $hcmcLat,
                'pinned_lng' => $hcmcLng,
                'captured_lat' => $hcmcLat + 0.05,
                'captured_lng' => $hcmcLng + 0.05,
                'gps_accuracy_meters' => 15,
                'photo' => UploadedFile::fake()->image('far.jpg', 120, 120),
            ],
            ['Accept' => 'application/json']
        )->assertUnprocessable()->assertJsonValidationErrors(['captured_lat']);

        // Valid placement auto-approves; issuer can cancel while open and quota frees up.
        $this->withToken($issuer['token'])->post(
            "/api/v1/discoveries/{$discoveryUuid}/placement",
            [
                'capture_nonce' => $nonce,
                'pinned_lat' => $hcmcLat,
                'pinned_lng' => $hcmcLng,
                'captured_lat' => $hcmcLat,
                'captured_lng' => $hcmcLng,
                'gps_accuracy_meters' => 15,
                'photo' => UploadedFile::fake()->image('ok.jpg', 120, 120),
            ],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('discovery.status', DiscoveryStatus::OpenForDiscovery->value);

        // If a discovery is placed under moderation review (pending_validation), moderator can reject it.
        $discovery = Discovery::query()->where('uuid', $discoveryUuid)->firstOrFail();
        $discovery->status = DiscoveryStatus::PendingValidation;
        $discovery->save();

        $this->app['auth']->forgetGuards();
        $this->withToken($admin['token'])
            ->postJson("/api/v1/admin/discoveries/{$discoveryUuid}/reject", [
                'reason' => 'Object appears to contain visible text.',
            ])
            ->assertOk()
            ->assertJsonPath('discovery.status', DiscoveryStatus::Rejected->value);

        // Issuer cannot cancel an already rejected terminal discovery (409).
        $this->app['auth']->forgetGuards();
        $this->withToken($issuer['token'])
            ->postJson("/api/v1/discoveries/{$discoveryUuid}/cancel")
            ->assertConflict();

        // After rejection, issuer's active quota is freed so they can register a new draft anywhere.
        $this->withToken($issuer['token'])->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Ho Chi Minh City',
            'category' => ObjectCategory::HobbyTrinket->value,
            'title' => 'Brass miniature compass',
            'policy_attested' => true,
            'pinned_lat' => $hcmcLat,
            'pinned_lng' => $hcmcLng,
        ])->assertCreated();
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

        $length = strlen($comment) + 2;
        $comSegment = "\xFF\xFE".pack('n', $length).$comment;
        $payload = substr($jpegBytes, 0, 2).$comSegment.substr($jpegBytes, 2);

        return UploadedFile::fake()->createWithContent('placement.jpg', $payload);
    }
}
