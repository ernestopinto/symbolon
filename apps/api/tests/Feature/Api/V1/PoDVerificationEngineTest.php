<?php

namespace Tests\Feature\Api\V1;

use App\Domain\PoD\PoDDecision;
use App\Domain\PoD\ProofOfDiscoveryVerifierInterface;
use App\Enums\ClaimStatus;
use App\Enums\CoarseRegion;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryStatus;
use App\Enums\ObjectCategory;
use App\Enums\PlatformRole;
use App\Models\Discovery;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PoDVerificationEngineTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{user: User, token: string}
     */
    private function createUser(string $email, string $displayName, PlatformRole $role = PlatformRole::Member): array
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'password' => 'Symbolon2026!',
            'password_confirmation' => 'Symbolon2026!',
            'display_name' => $displayName,
            'birth_date' => Carbon::today()->subYears(31)->toDateString(),
            'coarse_region_code' => CoarseRegion::Porto->value,
        ])->assertCreated();

        $user = User::query()->where('email', $email)->firstOrFail();
        if ($role !== PlatformRole::Member) {
            $user->platform_role = $role;
            $user->save();
        }

        return ['user' => $user, 'token' => (string) $res->json('token')];
    }

    /**
     * @return array{uuid: string, lat: float, lng: float, refPhotoBytes: string}
     */
    private function createOpenDiscoveryWithRefPhoto(string $issuerToken): array
    {
        $lat = 41.14961;
        $lng = -8.61099;
        $refBytes = $this->renderTexturedSceneBytes(360, 360, shiftX: 0, shiftY: 0, warmPalette: true);

        $this->app['auth']->forgetGuards();
        $draft = $this->withToken($issuerToken)->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Porto region',
            'coarse_region_code' => CoarseRegion::Porto->value,
            'category' => ObjectCategory::CeramicCraft->value,
            'title' => 'White ceramic swan',
            'hint' => 'Resting on the terrace',
            'requires_interpretation' => true,
            'policy_attested' => true,
            'pinned_lat' => $lat,
            'pinned_lng' => $lng,
        ])->assertCreated();

        $uuid = (string) $draft->json('discovery.uuid');

        $nonce = (string) $this->withToken($issuerToken)
            ->postJson("/api/v1/discoveries/{$uuid}/capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($issuerToken)->post(
            "/api/v1/discoveries/{$uuid}/placement",
            [
                'capture_nonce' => $nonce,
                'pinned_lat' => $lat,
                'pinned_lng' => $lng,
                'captured_lat' => $lat,
                'captured_lng' => $lng,
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('issuer_swan.jpg', $refBytes),
            ],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('discovery.status', DiscoveryStatus::OpenForDiscovery->value);

        return ['uuid' => $uuid, 'lat' => $lat, 'lng' => $lng, 'refPhotoBytes' => $refBytes];
    }

    public function test_anti_replay_rejects_exact_copy_and_approves_shifted_fresh_capture(): void
    {
        Storage::fake('local');

        $pedro = $this->createUser('pedro.pod@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.pod@symbolon.test', 'Clara');

        $open = $this->createOpenDiscoveryWithRefPhoto($pedro['token']);
        $uuid = $open['uuid'];

        // Verify issuer evidence persisted sha256 + perceptual hash.
        $issuerEvidence = DiscoveryEvidence::query()->firstOrFail();
        $this->assertNotNull($issuerEvidence->sha256_hash);
        $this->assertSame(64, strlen($issuerEvidence->sha256_hash));
        $this->assertNotNull($issuerEvidence->perceptual_hash);
        $this->assertSame(16, strlen($issuerEvidence->perceptual_hash));

        // Clara enrolls.
        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        // 1. Exact copy replay of Pedro's photo -> REJECTED by anti-replay gate (discovery reopens cleanly).
        $nonce1 = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $replayRes = $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'clara-replay-001',
                'capture_nonce' => $nonce1,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('copy.jpg', $open['refPhotoBytes']),
            ],
            ['Accept' => 'application/json']
        );

        $replayRes->assertOk()
            ->assertJsonPath('search.myClaim.status', ClaimStatus::Rejected->value)
            ->assertJsonPath('search.myClaim.isWinner', false)
            ->assertJsonPath('search.discovery.status', DiscoveryStatus::OpenForDiscovery->value);

        // 2. Shifted / brightness-adjusted fresh shot of the same object -> APPROVED!
        $freshBytes = $this->renderTexturedSceneBytes(360, 360, shiftX: 16, shiftY: 12, warmPalette: true, brightnessDelta: 14);
        $nonce2 = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $validRes = $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'clara-fresh-002',
                'capture_nonce' => $nonce2,
                'captured_lat' => $open['lat'] + 0.00008,
                'captured_lng' => $open['lng'] + 0.00008,
                'gps_accuracy_meters' => 12,
                'photo' => UploadedFile::fake()->createWithContent('fresh_swan.jpg', $freshBytes),
            ],
            ['Accept' => 'application/json']
        );

        $validRes->assertOk()
            ->assertJsonPath('search.myClaim.status', ClaimStatus::Validated->value)
            ->assertJsonPath('search.myClaim.isWinner', true)
            ->assertJsonPath('search.entryStatus', DiscoveryEntryStatus::ClosedWinner->value)
            ->assertJsonPath('search.discovery.status', DiscoveryStatus::AwaitingInterpretation->value)
            ->assertJsonMissingPath('search.myClaim.evaluationSummary');
    }

    public function test_dark_blurry_photo_triggers_needs_retry_and_subsequent_retry_succeeds(): void
    {
        Storage::fake('local');

        $pedro = $this->createUser('pedro.retry@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.retry@symbolon.test', 'Clara');

        $open = $this->createOpenDiscoveryWithRefPhoto($pedro['token']);
        $uuid = $open['uuid'];

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        // 1. Pitch-dark / featureless photo -> NeedsRetry while keeping discovery reserved (claim_pending).
        $darkBytes = $this->renderSolidImageBytes(360, 360, 8, 8, 8);
        $nonce1 = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $retryRes = $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'clara-dark-001',
                'capture_nonce' => $nonce1,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('dark.jpg', $darkBytes),
            ],
            ['Accept' => 'application/json']
        );

        $retryRes->assertOk()
            ->assertJsonPath('search.myClaim.status', ClaimStatus::NeedsRetry->value)
            ->assertJsonPath('search.myClaim.canRetry', true)
            ->assertJsonPath('search.myClaim.retryCount', 0)
            ->assertJsonPath('search.discovery.status', DiscoveryStatus::ClaimPending->value);

        // 2. Clara retries with a clear, shifted fresh photo of the same object -> transitions needs_retry -> pending_verification -> validated!
        $nonce2 = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $freshBytes = $this->renderTexturedSceneBytes(360, 360, shiftX: -14, shiftY: 10, warmPalette: true, brightnessDelta: -10);
        $secondRes = $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'clara-retry-good-002',
                'capture_nonce' => $nonce2,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('retry_good.jpg', $freshBytes),
            ],
            ['Accept' => 'application/json']
        );

        $secondRes->assertOk()
            ->assertJsonPath('search.myClaim.status', ClaimStatus::Validated->value)
            ->assertJsonPath('search.myClaim.isWinner', true)
            ->assertJsonPath('search.myClaim.retryCount', 1);
    }

    public function test_unrelated_photo_routes_to_manual_review_and_admin_can_approve_or_reject(): void
    {
        Storage::fake('local');

        $pedro = $this->createUser('pedro.mod@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.mod@symbolon.test', 'Clara');
        $admin = $this->createUser('admin.mod@symbolon.test', 'Admin', PlatformRole::Admin);

        $open = $this->createOpenDiscoveryWithRefPhoto($pedro['token']);
        $uuid = $open['uuid'];

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        // Completely unrelated blue/green scene -> routes to ManualReview (never auto-approves!).
        $unrelatedBytes = $this->renderTexturedSceneBytes(360, 360, shiftX: 0, shiftY: 0, warmPalette: false);
        $nonce = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $claimRes = $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'clara-unrelated-001',
                'capture_nonce' => $nonce,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('unrelated.jpg', $unrelatedBytes),
            ],
            ['Accept' => 'application/json']
        );

        $claimRes->assertOk()
            ->assertJsonPath('search.myClaim.status', ClaimStatus::ManualReview->value)
            ->assertJsonPath('search.myClaim.isWinner', false);
        $claimUuid = (string) $claimRes->json('search.myClaim.uuid');

        // RBAC: regular member gets 403 on admin claims review endpoints.
        $this->withToken($clara['token'])->getJson('/api/v1/admin/claims/review')->assertForbidden();
        $this->withToken($clara['token'])->postJson("/api/v1/admin/claims/{$claimUuid}/approve")->assertForbidden();

        // Admin inspects side-by-side signed photos + algorithmic summary and approves.
        $this->app['auth']->forgetGuards();
        $this->withToken($admin['token'])
            ->getJson('/api/v1/admin/claims/review')
            ->assertOk()
            ->assertJsonCount(1, 'claims')
            ->assertJsonStructure([
                'claims' => [[
                    'claimUuid',
                    'status',
                    'issuerPhotoUrl',
                    'seekerPhotoUrl',
                    'evaluationSummary',
                ]],
            ]);

        $this->withToken($admin['token'])
            ->postJson("/api/v1/admin/claims/{$claimUuid}/approve")
            ->assertOk()
            ->assertJsonPath('claim.status', ClaimStatus::Validated->value)
            ->assertJsonPath('claim.isWinner', true);

        $this->assertSame(
            DiscoveryStatus::AwaitingInterpretation,
            Discovery::query()->where('uuid', $uuid)->firstOrFail()->status
        );
    }

    public function test_verifier_exception_fails_closed_to_manual_review_and_reject_suspends_discovery(): void
    {
        Storage::fake('local');

        $pedro = $this->createUser('pedro.fc@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.fc@symbolon.test', 'Clara');
        $admin = $this->createUser('admin.fc@symbolon.test', 'Admin', PlatformRole::Admin);

        $open = $this->createOpenDiscoveryWithRefPhoto($pedro['token']);
        $uuid = $open['uuid'];

        // Simulate an unexpected verifier runtime crash — must fail closed (NEVER auto-approve).
        $this->app->bind(ProofOfDiscoveryVerifierInterface::class, static function (): ProofOfDiscoveryVerifierInterface {
            return new class implements ProofOfDiscoveryVerifierInterface
            {
                public function verify(Discovery $discovery, DiscoveryEvidence $seekerEvidence): PoDDecision
                {
                    throw new RuntimeException('Simulated PoD engine crash');
                }
            };
        });

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        $nonce = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $freshBytes = $this->renderTexturedSceneBytes(360, 360, shiftX: 12, shiftY: 8, warmPalette: true);
        $res = $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'clara-crash-001',
                'capture_nonce' => $nonce,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('fresh.jpg', $freshBytes),
            ],
            ['Accept' => 'application/json']
        );

        $res->assertOk()
            ->assertJsonPath('search.myClaim.status', ClaimStatus::ManualReview->value)
            ->assertJsonPath('search.myClaim.isWinner', false);
        $claimUuid = (string) $res->json('search.myClaim.uuid');

        // Admin rejects manual review claim -> discovery transitions to suspended (never blindly reopened).
        $this->app['auth']->forgetGuards();
        $this->withToken($admin['token'])
            ->postJson("/api/v1/admin/claims/{$claimUuid}/reject", [
                'reason' => 'Object does not match the issuer reference.',
            ])
            ->assertOk()
            ->assertJsonPath('claim.status', ClaimStatus::Rejected->value);

        $this->assertSame(
            DiscoveryStatus::Suspended,
            Discovery::query()->where('uuid', $uuid)->firstOrFail()->status
        );
        $this->assertSame(0, DiscoveryClaim::query()->where('is_winner', true)->count());
    }

    private function renderTexturedSceneBytes(
        int $width,
        int $height,
        int $shiftX,
        int $shiftY,
        bool $warmPalette,
        int $brightnessDelta = 0,
    ): string {
        $img = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $sx = $x + $shiftX;
                $sy = $y + $shiftY;
                $dx = $sx - ($width / 2);
                $dy = $sy - ($height / 2);
                $dist = sqrt($dx * $dx + $dy * $dy);

                if ($warmPalette) {
                    // Simulates white ceramic center object + dark grill circle + warm pebbled wall.
                    if ($dist < 58) {
                        $r = 238;
                        $g = 234;
                        $b = 226;
                    } elseif ($dist < 125) {
                        $bar = (($sx % 16) < 4) ? 55 : 0;
                        $r = 68 + $bar;
                        $g = 56 + (int) ($bar * 0.5);
                        $b = 50;
                    } else {
                        $speck = (($sx * 13 + $sy * 7) % 45);
                        $r = 175 + $speck;
                        $g = 158 + $speck;
                        $b = 132 + (int) ($speck * 0.8);
                    }
                } else {
                    // Unrelated vivid blue/green/magenta geometric stripes.
                    $stripe = (($sy % 24) < 12);
                    $r = $stripe ? 25 : 190;
                    $g = $stripe ? 185 : 30;
                    $b = $stripe ? 230 : 195;
                }

                $r = max(0, min(255, $r + $brightnessDelta));
                $g = max(0, min(255, $g + $brightnessDelta));
                $b = max(0, min(255, $b + $brightnessDelta));

                imagesetpixel($img, $x, $y, imagecolorallocate($img, $r, $g, $b));
            }
        }

        ob_start();
        imagejpeg($img, null, 88);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    private function renderSolidImageBytes(int $width, int $height, int $r, int $g, int $b): string
    {
        $img = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($img, $r, $g, $b);
        imagefill($img, 0, 0, $color);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
