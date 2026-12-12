<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ClaimStatus;
use App\Enums\CoarseRegion;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryStatus;
use App\Enums\ObjectCategory;
use App\Models\Discovery;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeekerEnrollmentAndClaimTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{user: User, token: string}
     */
    private function createUser(string $email, string $displayName): array
    {
        $res = $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'password' => 'Symbolon2026!',
            'password_confirmation' => 'Symbolon2026!',
            'display_name' => $displayName,
            'birth_date' => Carbon::today()->subYears(30)->toDateString(),
            'coarse_region_code' => CoarseRegion::Porto->value,
        ])->assertCreated();

        return [
            'user' => User::query()->where('email', $email)->firstOrFail(),
            'token' => (string) $res->json('token'),
        ];
    }

    /**
     * @return array{uuid: string, lat: float, lng: float}
     */
    private function createOpenDiscovery(string $issuerToken, bool $requiresInterpretation = true): array
    {
        $lat = 41.14961;
        $lng = -8.61099;

        $this->app['auth']->forgetGuards();
        $draft = $this->withToken($issuerToken)->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Porto region',
            'coarse_region_code' => CoarseRegion::Porto->value,
            'category' => ObjectCategory::WoodenMiniature->value,
            'title' => 'My child memories',
            'hint' => 'Near the park stone wall',
            'requires_interpretation' => $requiresInterpretation,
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
                'photo' => $this->createTexturedJpeg('issuer_ref.jpg', 0, 0),
            ],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('discovery.status', DiscoveryStatus::OpenForDiscovery->value);

        return ['uuid' => $uuid, 'lat' => $lat, 'lng' => $lng];
    }

    public function test_enrollment_coordinate_reveal_withdrawal_and_single_winner_claim_arbitration(): void
    {
        Storage::fake('local');

        $ana = $this->createUser('ana@symbolon.test', 'Ana');
        $pedro = $this->createUser('pedro@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara@symbolon.test', 'Clara');

        $open = $this->createOpenDiscovery($ana['token'], true);
        $uuid = $open['uuid'];

        // 1. Issuer cannot enroll in own discovery.
        $this->app['auth']->forgetGuards();
        $this->withToken($ana['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/enroll")
            ->assertForbidden();

        // 2. Discover listing hides exact coordinates before enrollment.
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])
            ->getJson('/api/v1/discoveries')
            ->assertOk()
            ->assertJsonPath('discoveries.0.enrolledCount', 0)
            ->assertJsonPath('discoveries.0.isEnrolledByMe', false)
            ->assertJsonMissingPath('discoveries.0.pinnedLat');

        // 3. Pedro enrolls -> exact pickup coordinates unlocked!
        $enroll = $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/enroll")
            ->assertCreated()
            ->assertJsonPath('search.entryStatus', DiscoveryEntryStatus::Enrolled->value)
            ->assertJsonPath('search.discovery.pinnedLat', $open['lat'])
            ->assertJsonPath('search.discovery.pinnedLng', $open['lng'])
            ->assertJsonMissingPath('search.discovery.placementEvidence');

        // 4. Pedro withdraws -> exact pickup coordinates immediately revoked!
        $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/withdraw")
            ->assertOk()
            ->assertJsonPath('search.entryStatus', DiscoveryEntryStatus::Withdrawn->value)
            ->assertJsonPath('search.discovery.pinnedLat', null)
            ->assertJsonPath('search.discovery.pinnedLng', null);

        // 5. Pedro re-enrolls and Clara also enrolls (2 concurrent seekers).
        $this->withToken($pedro['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        // Discover shows enrolledCount = 2.
        $this->withToken($clara['token'])
            ->getJson('/api/v1/discoveries')
            ->assertOk()
            ->assertJsonPath('discoveries.0.enrolledCount', 2)
            ->assertJsonPath('discoveries.0.isEnrolledByMe', true);

        // 6. Pedro submits out-of-range GPS first -> rejected with 422.
        $this->app['auth']->forgetGuards();
        $pedroNonce = (string) $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($pedro['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'pedro-far-attempt-1',
                'capture_nonce' => $pedroNonce,
                'captured_lat' => $open['lat'] + 0.05,
                'captured_lng' => $open['lng'] + 0.05,
                'gps_accuracy_meters' => 12,
                'photo' => UploadedFile::fake()->image('far.jpg', 120, 120),
            ],
            ['Accept' => 'application/json']
        )->assertUnprocessable()->assertJsonValidationErrors(['captured_lat']);

        // 7. Pedro submits valid PoD photo (with synthetic EXIF comment) + GPS -> wins atomically!
        $seekerJpeg = $this->createJpegWithComment('SEEKER_EXIF_LOCATION_LEAK');
        $claimRes = $this->withToken($pedro['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'pedro-valid-claim-001',
                'capture_nonce' => $pedroNonce,
                'captured_lat' => $open['lat'] + 0.0001,
                'captured_lng' => $open['lng'] + 0.0001,
                'gps_accuracy_meters' => 10,
                'photo' => $seekerJpeg,
            ],
            ['Accept' => 'application/json']
        );

        $claimRes->assertOk()
            ->assertJsonPath('search.entryStatus', DiscoveryEntryStatus::ClosedWinner->value)
            ->assertJsonPath('search.discovery.status', DiscoveryStatus::AwaitingInterpretation->value)
            ->assertJsonPath('search.myClaim.status', ClaimStatus::Validated->value)
            ->assertJsonPath('search.myClaim.isWinner', true);

        // Verify EXIF stripped on seeker claim photo.
        $claimUuid = (string) $claimRes->json('search.myClaim.uuid');
        $claim = DiscoveryClaim::query()->where('uuid', $claimUuid)->with('evidence')->firstOrFail();
        $storedBytes = Storage::disk('local')->get($claim->evidence->storage_path);
        $this->assertNotNull($storedBytes);
        $this->assertStringNotContainsString('SEEKER_EXIF_LOCATION_LEAK', $storedBytes);

        // 8. Idempotency replay returns original winning claim without creating a second claim.
        $this->withToken($pedro['token'])->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'idempotency_key' => 'pedro-valid-claim-001',
                'capture_nonce' => $pedroNonce,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->image('retry.jpg', 120, 120),
            ],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('search.myClaim.uuid', $claimUuid);

        $this->assertSame(1, DiscoveryClaim::query()->count());

        // 9. Clara's entry is closed (closed_other_claimed), coordinates revoked, and she cannot claim.
        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])
            ->getJson('/api/v1/seek')
            ->assertOk()
            ->assertJsonPath('searches.0.entryStatus', DiscoveryEntryStatus::ClosedOtherClaimed->value)
            ->assertJsonPath('searches.0.discovery.pinnedLat', null)
            ->assertJsonPath('searches.0.discovery.pinnedLng', null);

        $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertUnprocessable();

        // 10. Raw evidence isolation: Ana (issuer) NEVER sees Pedro's seeker claim photo!
        $this->app['auth']->forgetGuards();
        $anaView = $this->withToken($ana['token'])
            ->getJson('/api/v1/me/discoveries')
            ->assertOk();
        $anaJson = json_encode($anaView->json());
        $this->assertIsString($anaJson);
        $this->assertStringNotContainsString($claim->evidence->uuid, $anaJson);
        $this->assertSame(2, DiscoveryEvidence::query()->count());
    }

    public function test_max_seekers_cap_max_active_searches_and_no_interpretation_branch(): void
    {
        Storage::fake('local');

        $ana = $this->createUser('ana2@symbolon.test', 'Ana');
        $pedro = $this->createUser('pedro2@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara2@symbolon.test', 'Clara');

        $open = $this->createOpenDiscovery($ana['token'], false);
        $discovery = Discovery::query()->where('uuid', $open['uuid'])->firstOrFail();
        $discovery->max_seekers = 1;
        $discovery->save();

        // Pedro takes the single seeker slot; Clara is blocked by max_seekers = 1.
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$open['uuid']}/enroll")
            ->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$open['uuid']}/enroll")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discovery']);

        // Without interpretation prompt, validated claim advances straight to awaiting_issuer_decision.
        $this->app['auth']->forgetGuards();
        $nonce = (string) $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$open['uuid']}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($pedro['token'])->post(
            "/api/v1/discoveries/{$open['uuid']}/claims",
            [
                'idempotency_key' => 'pedro-direct-claim-001',
                'capture_nonce' => $nonce,
                'captured_lat' => $open['lat'],
                'captured_lng' => $open['lng'],
                'gps_accuracy_meters' => 10,
                'photo' => $this->createTexturedJpeg('found.jpg', 12, 10),
            ],
            ['Accept' => 'application/json']
        )->assertOk()
            ->assertJsonPath('search.discovery.status', DiscoveryStatus::AwaitingIssuerDecision->value);
    }

    public function test_seeker_active_search_limit_is_configurable_and_enforced(): void
    {
        Storage::fake('local');
        config(['symbolon.max_active_searches_per_seeker' => 1]);

        $ana = $this->createUser('ana3@symbolon.test', 'Ana');
        $clara = $this->createUser('clara3@symbolon.test', 'Clara');
        $pedro = $this->createUser('pedro3@symbolon.test', 'Pedro');

        $first = $this->createOpenDiscovery($ana['token'], true);
        $second = $this->createOpenDiscovery($clara['token'], true);

        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$first['uuid']}/enroll")
            ->assertCreated();

        $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$second['uuid']}/enroll")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discovery']);
    }

    public function test_cors_preflight_allows_idempotency_key_header_on_claim_endpoint(): void
    {
        $response = $this->call(
            'OPTIONS',
            '/api/v1/discoveries/f42f8ec7-c26f-4ccb-a352-b56eae8d5e76/claims',
            [],
            [],
            [],
            [
                'HTTP_ORIGIN' => 'http://localhost:4200',
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization, idempotency-key',
            ]
        );

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:4200');
        $allowedHeaders = strtolower((string) $response->headers->get('Access-Control-Allow-Headers'));
        $this->assertStringContainsString('idempotency-key', $allowedHeaders);
    }

    private function createJpegWithComment(string $comment): UploadedFile
    {
        $jpegBytes = $this->renderTexturedJpegBytes(320, 320, 14, 10);

        $length = strlen($comment) + 2;
        $comSegment = "\xFF\xFE".pack('n', $length).$comment;
        $payload = substr($jpegBytes, 0, 2).$comSegment.substr($jpegBytes, 2);

        return UploadedFile::fake()->createWithContent('seeker_claim.jpg', $payload);
    }

    private function createTexturedJpeg(string $name, int $shiftX, int $shiftY): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->renderTexturedJpegBytes(320, 320, $shiftX, $shiftY));
    }

    private function renderTexturedJpegBytes(int $width, int $height, int $shiftX, int $shiftY): string
    {
        $img = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $sx = $x + $shiftX;
                $sy = $y + $shiftY;
                $dx = $sx - ($width / 2);
                $dy = $sy - ($height / 2);
                $dist = sqrt($dx * $dx + $dy * $dy);
                if ($dist < 50) {
                    $r = 240;
                    $g = 236;
                    $b = 228;
                } elseif ($dist < 110) {
                    $bar = (($sx % 14) < 4) ? 50 : 0;
                    $r = 65 + $bar;
                    $g = 58 + $bar;
                    $b = 52;
                } else {
                    $grain = (($sx * 11 + $sy * 5) % 40);
                    $r = 165 + $grain;
                    $g = 150 + $grain;
                    $b = 128 + $grain;
                }
                imagesetpixel($img, $x, $y, imagecolorallocate($img, $r, $g, $b));
            }
        }
        ob_start();
        imagejpeg($img, null, 88);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }
}
