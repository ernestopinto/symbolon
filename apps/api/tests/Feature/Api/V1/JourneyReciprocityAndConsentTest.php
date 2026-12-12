<?php

namespace Tests\Feature\Api\V1;

use App\Enums\CoarseRegion;
use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use App\Enums\JourneyStatus;
use App\Enums\MeetingStatus;
use App\Enums\ObjectCategory;
use App\Models\Journey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JourneyReciprocityAndConsentTest extends TestCase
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

        $user = User::query()->where('email', $email)->firstOrFail();

        return ['user' => $user, 'token' => (string) $res->json('token')];
    }

    /**
     * @return array{uuid: string, lat: float, lng: float}
     */
    private function createValidatedPublicFind(string $issuerToken, string $seekerToken, bool $requiresInterpretation = true): array
    {
        $lat = 41.14961;
        $lng = -8.61099;
        $refBytes = $this->renderSceneBytes(360, 360, shiftX: 0, shiftY: 0, warmPalette: true);
        $findBytes = $this->renderSceneBytes(360, 360, shiftX: 16, shiftY: 12, warmPalette: true, brightnessDelta: 14);

        $this->app['auth']->forgetGuards();
        $draft = $this->withToken($issuerToken)->postJson('/api/v1/discoveries', [
            'coarse_region_label' => 'Porto region',
            'coarse_region_code' => CoarseRegion::Porto->value,
            'category' => ObjectCategory::CeramicCraft->value,
            'title' => 'White ceramic swan',
            'hint' => 'On the low stone ledge',
            'requires_interpretation' => $requiresInterpretation,
            'policy_attested' => true,
            'pinned_lat' => $lat,
            'pinned_lng' => $lng,
        ])->assertCreated();

        $uuid = (string) $draft->json('discovery.uuid');

        $issuerNonce = (string) $this->withToken($issuerToken)
            ->postJson("/api/v1/discoveries/{$uuid}/capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($issuerToken)->post(
            "/api/v1/discoveries/{$uuid}/placement",
            [
                'capture_nonce' => $issuerNonce,
                'pinned_lat' => $lat,
                'pinned_lng' => $lng,
                'captured_lat' => $lat,
                'captured_lng' => $lng,
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('issuer.jpg', $refBytes),
            ],
            ['Accept' => 'application/json']
        )->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($seekerToken)->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertCreated();

        $seekerNonce = (string) $this->withToken($seekerToken)
            ->postJson("/api/v1/discoveries/{$uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($seekerToken)->post(
            "/api/v1/discoveries/{$uuid}/claims",
            [
                'capture_nonce' => $seekerNonce,
                'captured_lat' => $lat + 0.00004,
                'captured_lng' => $lng - 0.00003,
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('seeker.jpg', $findBytes),
            ],
            [
                'Accept' => 'application/json',
                'Idempotency-Key' => 'claim-'.bin2hex(random_bytes(8)),
            ]
        )->assertOk()->assertJsonPath('search.myClaim.isWinner', true);

        return ['uuid' => $uuid, 'lat' => $lat, 'lng' => $lng];
    }

    public function test_interpretation_blocks_contact_info_and_dismiss_closes_without_journey(): void
    {
        Storage::fake('local');

        $pedro = $this->createUser('pedro.j1@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.j1@symbolon.test', 'Clara');
        $ana = $this->createUser('ana.j1@symbolon.test', 'Ana');

        $found = $this->createValidatedPublicFind($pedro['token'], $clara['token'], requiresInterpretation: true);
        $uuid = $found['uuid'];

        // Non-winner cannot submit interpretation.
        $this->app['auth']->forgetGuards();
        $this->withToken($ana['token'])->postJson("/api/v1/discoveries/{$uuid}/interpretation", [
            'response_text' => 'Stillness before dawn.',
        ])->assertForbidden();

        // Payloads containing only unwanted contact info or markup filter down to empty and return 422.
        $this->app['auth']->forgetGuards();
        foreach ([
            'https://example.com',
            'clara@example.org',
            '@clara_porto',
            '+351 912 345 678',
            '<script>alert(1)</script>',
        ] as $blocked) {
            $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/interpretation", [
                'response_text' => $blocked,
            ])->assertUnprocessable();
        }

        // Mixed reflection + unwanted contact info is automatically regex-filtered server-side (FR-10).
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/interpretation", [
            'response_text' => 'A quiet patience, like waiting by the river before morning. https://example.com @clara_porto +351 912 345 678',
        ])->assertCreated()
            ->assertJsonPath('interpretation.responseText', 'A quiet patience, like waiting by the river before morning.');

        // Duplicate interpretation is blocked cleanly (409).
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$uuid}/interpretation", [
            'response_text' => 'Second attempt.',
        ])->assertConflict();

        // Pedro sees Clara's interpretation & profile in /me/discoveries.
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->getJson('/api/v1/me/discoveries')
            ->assertOk()
            ->assertJsonPath('discoveries.0.status', DiscoveryStatus::AwaitingIssuerDecision->value)
            ->assertJsonPath('discoveries.0.winningFinder.displayName', 'Clara')
            ->assertJsonPath('discoveries.0.interpretation.responseText', 'A quiet patience, like waiting by the river before morning.');

        // Pedro dismisses -> discovery dismissed, no journey created, no second-place winner.
        $this->withToken($pedro['token'])->postJson("/api/v1/discoveries/{$uuid}/decision", [
            'decision' => 'dismiss',
        ])->assertOk()
            ->assertJsonPath('discovery.status', DiscoveryStatus::Dismissed->value)
            ->assertJsonPath('journey', null);

        $this->assertSame(0, Journey::query()->count());

        // Third party cannot enroll in a dismissed discovery.
        $this->app['auth']->forgetGuards();
        $this->withToken($ana['token'])->postJson("/api/v1/discoveries/{$uuid}/enroll")->assertConflict();

        // Clara still keeps the gift (entry remains closed_winner).
        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->getJson('/api/v1/seek')
            ->assertOk()
            ->assertJsonPath('searches.0.entryStatus', 'closed_winner')
            ->assertJsonPath('searches.0.discovery.status', DiscoveryStatus::Dismissed->value);
    }

    public function test_full_reciprocal_cycle_mutual_chat_find_me_extra_cycle_and_bola(): void
    {
        Storage::fake('local');

        $pedro = $this->createUser('pedro.j2@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.j2@symbolon.test', 'Clara');
        $ana = $this->createUser('ana.j2@symbolon.test', 'Ana');

        $found = $this->createValidatedPublicFind($pedro['token'], $clara['token'], requiresInterpretation: true);
        $originUuid = $found['uuid'];

        // Clara submits interpretation.
        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/discoveries/{$originUuid}/interpretation", [
            'response_text' => 'Freedom held lightly in open hands.',
        ])->assertCreated();

        // Pedro accepts -> Journey created with reversed Round 2 open.
        $this->app['auth']->forgetGuards();
        $accepted = $this->withToken($pedro['token'])->postJson("/api/v1/discoveries/{$originUuid}/decision", [
            'decision' => 'accept',
        ])->assertOk()
            ->assertJsonPath('discovery.status', DiscoveryStatus::Accepted->value)
            ->assertJsonPath('journey.status', JourneyStatus::ReciprocalRoundOpen->value)
            ->assertJsonPath('journey.completedCyclesCount', 0);

        $journeyUuid = (string) $accepted->json('journey.uuid');

        // Before Cycle 1 completes: chat, Find Me, and next-cycle are strictly forbidden (403).
        $this->withToken($pedro['token'])->getJson("/api/v1/journeys/{$journeyUuid}/messages")->assertForbidden();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/messages", ['body' => 'Hi'])->assertForbidden();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/chat/consent")->assertForbidden();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/next-cycle/propose")->assertForbidden();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/meetings", [
            'place_label' => 'Ribeira square',
            'public_lat' => 41.1408,
            'public_lng' => -8.6130,
            'scheduled_for' => now()->addDays(2)->toIso8601String(),
        ])->assertForbidden();

        // BOLA: Third party Ana gets 403 on Journey endpoints.
        $this->app['auth']->forgetGuards();
        $this->withToken($ana['token'])->getJson("/api/v1/journeys/{$journeyUuid}")->assertForbidden();
        $this->withToken($ana['token'])->postJson("/api/v1/journeys/{$journeyUuid}/pause")->assertForbidden();
        $this->withToken($ana['token'])->postJson("/api/v1/journeys/{$journeyUuid}/close")->assertForbidden();

        // Pedro cannot place Round 2 (it is Clara's reversed issuer turn).
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/reciprocal-discoveries", [
            'coarse_region_label' => 'Porto region',
            'category' => ObjectCategory::HandmadeArt->value,
            'title' => 'Small pocket poem',
            'policy_attested' => true,
            'pinned_lat' => 41.1480,
            'pinned_lng' => -8.6250,
        ])->assertForbidden();

        // Clara creates & places private reciprocal Round 2 object.
        $r2Lat = 41.14820;
        $r2Lng = -8.62590;
        $r2RefBytes = $this->renderSceneBytes(360, 360, shiftX: -6, shiftY: 4, warmPalette: true, brightnessDelta: -8);
        $r2FindBytes = $this->renderSceneBytes(360, 360, shiftX: 14, shiftY: 18, warmPalette: true, brightnessDelta: 10);

        $this->app['auth']->forgetGuards();
        $r2Draft = $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/reciprocal-discoveries", [
            'coarse_region_label' => 'Porto region',
            'coarse_region_code' => CoarseRegion::Porto->value,
            'category' => ObjectCategory::HandmadeArt->value,
            'title' => 'Folded poem in linen',
            'hint' => 'Under the garden pergola bench',
            'policy_attested' => true,
            'pinned_lat' => $r2Lat,
            'pinned_lng' => $r2Lng,
        ])->assertCreated()
            ->assertJsonPath('discovery.mode', DiscoveryMode::Reciprocal->value);

        $r2Uuid = (string) $r2Draft->json('discovery.uuid');

        $r2IssuerNonce = (string) $this->withToken($clara['token'])
            ->postJson("/api/v1/discoveries/{$r2Uuid}/capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($clara['token'])->post(
            "/api/v1/discoveries/{$r2Uuid}/placement",
            [
                'capture_nonce' => $r2IssuerNonce,
                'pinned_lat' => $r2Lat,
                'pinned_lng' => $r2Lng,
                'captured_lat' => $r2Lat,
                'captured_lng' => $r2Lng,
                'gps_accuracy_meters' => 12,
                'photo' => UploadedFile::fake()->createWithContent('clara_r2.jpg', $r2RefBytes),
            ],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('discovery.status', DiscoveryStatus::OpenForDiscovery->value);

        // Private reciprocal discovery is NEVER visible on public Discover feed, and Ana cannot enroll or claim.
        $this->app['auth']->forgetGuards();
        $publicDiscover = $this->withToken($ana['token'])->getJson('/api/v1/discoveries')->assertOk();
        $this->assertSame([], $publicDiscover->json('discoveries'));
        $this->withToken($ana['token'])->postJson("/api/v1/discoveries/{$r2Uuid}/enroll")->assertForbidden();
        $this->withToken($ana['token'])->postJson("/api/v1/discoveries/{$r2Uuid}/seeker-capture-session")->assertForbidden();

        // Pedro is auto-enrolled and sees Round 2 exact pin inside the Journey,
        // while Clara's private placement photo remains strictly hidden from Pedro (NFR-02).
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->getJson("/api/v1/journeys/{$journeyUuid}")
            ->assertOk()
            ->assertJsonPath('journey.rounds.1.myRole', 'seeker')
            ->assertJsonPath('journey.rounds.1.discovery.uuid', $r2Uuid)
            ->assertJsonPath('journey.rounds.1.discovery.pinnedLat', $r2Lat)
            ->assertJsonPath('journey.rounds.1.discovery.myPlacementPhotoUrl', null);

        // Clara (issuer of Round 2) sees her own private placement photo thumbnail in the in-progress Journey card.
        $this->app['auth']->forgetGuards();
        $claraJourney = $this->withToken($clara['token'])->getJson("/api/v1/journeys/{$journeyUuid}")->assertOk();
        $this->assertNotEmpty($claraJourney->json('journey.rounds.1.discovery.myPlacementPhotoUrl'));

        $this->app['auth']->forgetGuards();

        // Pedro captures & submits PoD for Round 2 -> completes Cycle 1 directly (DEC-012).
        $r2SeekerNonce = (string) $this->withToken($pedro['token'])
            ->postJson("/api/v1/discoveries/{$r2Uuid}/seeker-capture-session")
            ->assertCreated()
            ->json('captureSession.nonce');

        $this->withToken($pedro['token'])->post(
            "/api/v1/discoveries/{$r2Uuid}/claims",
            [
                'capture_nonce' => $r2SeekerNonce,
                'captured_lat' => $r2Lat + 0.00003,
                'captured_lng' => $r2Lng + 0.00002,
                'gps_accuracy_meters' => 10,
                'photo' => UploadedFile::fake()->createWithContent('pedro_r2_find.jpg', $r2FindBytes),
            ],
            [
                'Accept' => 'application/json',
                'Idempotency-Key' => 'r2-claim-'.bin2hex(random_bytes(8)),
            ]
        )->assertOk()->assertJsonPath('search.discovery.status', DiscoveryStatus::Accepted->value);

        $this->withToken($pedro['token'])->getJson("/api/v1/journeys/{$journeyUuid}")
            ->assertOk()
            ->assertJsonPath('journey.status', JourneyStatus::MinimumCycleComplete->value)
            ->assertJsonPath('journey.completedCyclesCount', 1);

        // Post-Cycle 1: Clara cannot initiate chat or Find Me before Pedro (original issuer) proposes.
        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/chat/consent")->assertForbidden();
        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/meetings", [
            'place_label' => 'Bookshop cafe',
            'public_lat' => 41.1465,
            'public_lng' => -8.6148,
            'scheduled_for' => now()->addDays(2)->toIso8601String(),
        ])->assertForbidden();

        // Pedro proposes chat (1-sided consent -> chat still locked).
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/chat/consent")
            ->assertOk()
            ->assertJsonPath('journey.chat.proposed', true)
            ->assertJsonPath('journey.chat.mutualConsent', false);
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/messages", ['body' => 'Too early'])->assertForbidden();

        // Clara confirms mutual chat consent -> Journey becomes active_connected & chat unlocks!
        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/chat/consent")
            ->assertOk()
            ->assertJsonPath('journey.status', JourneyStatus::ActiveConnected->value)
            ->assertJsonPath('journey.chat.mutualConsent', true)
            ->assertJsonPath('journey.chat.canUse', true);

        // Phone numbers, addresses, postal codes, links, emails, handles, and markup are forbidden in chat (422).
        foreach ([
            '<script>alert(1)</script>',
            'why not, here is my number: 917796159, call me please',
            'Come visit me at Rua das Flores 42',
            'Meet me at 221 Baker Street',
            'My postal code is 4050-253',
            'Write me at clara@example.org',
            'Check https://spam.example.com',
            'DM me @clara_porto',
        ] as $forbiddenChat) {
            $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/messages", [
                'body' => $forbiddenChat,
            ])->assertUnprocessable();
        }

        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/messages", [
            'body' => 'Glad you found the poem under the pergola.',
        ])->assertCreated()
            ->assertJsonPath('message.body', 'Glad you found the poem under the pergola.');

        // Pedro sees unread notification immediately upon login / landing page, then clears after reading.
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->getJson('/api/v1/journeys/unread-summary')
            ->assertOk()
            ->assertJsonPath('unreadMessagesCount', 1)
            ->assertJsonPath('latestJourneyUuid', $journeyUuid)
            ->assertJsonPath('latestSenderName', 'Clara')
            ->assertJsonPath('pendingMeetingsCount', 0);

        $this->withToken($pedro['token'])->getJson("/api/v1/journeys/{$journeyUuid}/messages")
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'Glad you found the poem under the pergola.');

        $this->withToken($pedro['token'])->getJson('/api/v1/journeys/unread-summary')
            ->assertOk()
            ->assertJsonPath('unreadMessagesCount', 0);

        // Find Me: Pedro proposes public meeting pin; Clara sees it highlighted immediately on unread-summary, then accepts.
        $meeting = $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/meetings", [
            'place_label' => 'Jardins do Palácio de Cristal — main fountain',
            'public_lat' => 41.1482,
            'public_lng' => -8.6259,
            'scheduled_for' => now()->addDays(3)->toIso8601String(),
            'note' => 'Afternoon tea in the public garden.',
        ])->assertCreated()
            ->assertJsonPath('meeting.status', MeetingStatus::Proposed->value);

        $meetingUuid = (string) $meeting->json('meeting.uuid');

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->getJson('/api/v1/journeys/unread-summary')
            ->assertOk()
            ->assertJsonPath('pendingMeetingsCount', 1)
            ->assertJsonPath('latestMeetingJourneyUuid', $journeyUuid)
            ->assertJsonPath('latestMeetingProposerName', 'Pedro')
            ->assertJsonPath('latestMeetingPlaceLabel', 'Jardins do Palácio de Cristal — main fountain');

        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/meetings/{$meetingUuid}/respond", [
            'decision' => 'accept',
        ])->assertOk()->assertJsonPath('meeting.status', MeetingStatus::Accepted->value);

        $this->withToken($clara['token'])->getJson('/api/v1/journeys/unread-summary')
            ->assertOk()
            ->assertJsonPath('pendingMeetingsCount', 0);

        // Discover more (Cycle 2): Pedro proposes, Clara accepts -> Journey opens Cycle 2 Round 1 AND chat stays open (DEC-012).
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/next-cycle/propose")
            ->assertOk()
            ->assertJsonPath('journey.nextCycleProposed', true);

        $this->app['auth']->forgetGuards();
        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/next-cycle/accept")
            ->assertOk()
            ->assertJsonPath('journey.status', JourneyStatus::ReciprocalRoundOpen->value)
            ->assertJsonPath('journey.chat.canUse', true)
            ->assertJsonPath('journey.rounds.2.cycleNumber', 2)
            ->assertJsonPath('journey.rounds.2.roundNumber', 1);

        // Chat remains open during Cycle 2 (DEC-012).
        $this->withToken($clara['token'])->postJson("/api/v1/journeys/{$journeyUuid}/messages", [
            'body' => 'Looking forward to Cycle 2.',
        ])->assertCreated();
    }

    public function test_pause_resume_close_and_configurable_active_journey_cap(): void
    {
        Storage::fake('local');
        config()->set('symbolon.max_active_journeys_per_user', 1);

        $pedro = $this->createUser('pedro.j3@symbolon.test', 'Pedro');
        $clara = $this->createUser('clara.j3@symbolon.test', 'Clara');
        $ana = $this->createUser('ana.j3@symbolon.test', 'Ana');

        $found1 = $this->createValidatedPublicFind($pedro['token'], $clara['token'], requiresInterpretation: false);

        $this->app['auth']->forgetGuards();
        $j1 = $this->withToken($pedro['token'])->postJson("/api/v1/discoveries/{$found1['uuid']}/decision", [
            'decision' => 'accept',
        ])->assertOk();
        $journeyUuid = (string) $j1->json('journey.uuid');

        // Active Journey cap = 1 blocks accepting a 2nd concurrent Journey for Pedro.
        $found2 = $this->createValidatedPublicFind($pedro['token'], $ana['token'], requiresInterpretation: false);
        $this->app['auth']->forgetGuards();
        $this->withToken($pedro['token'])->postJson("/api/v1/discoveries/{$found2['uuid']}/decision", [
            'decision' => 'accept',
        ])->assertUnprocessable();

        // Pause -> resumes back to reciprocal_round_open cleanly.
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/pause")
            ->assertOk()
            ->assertJsonPath('journey.status', JourneyStatus::Paused->value);

        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/resume")
            ->assertOk()
            ->assertJsonPath('journey.status', JourneyStatus::ReciprocalRoundOpen->value);

        // Close -> permanently closed, freeing Pedro's active Journey slot so 2nd discovery can now be accepted.
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/close", [
            'reason' => 'Thank you for the discovery.',
        ])->assertOk()
            ->assertJsonPath('journey.status', JourneyStatus::Closed->value);

        // Cannot resume a closed journey (409).
        $this->withToken($pedro['token'])->postJson("/api/v1/journeys/{$journeyUuid}/resume")->assertConflict();

        // Now Pedro's active Journey slot is free -> accepting found2 succeeds!
        $this->withToken($pedro['token'])->postJson("/api/v1/discoveries/{$found2['uuid']}/decision", [
            'decision' => 'accept',
        ])->assertOk()->assertJsonPath('journey.status', JourneyStatus::ReciprocalRoundOpen->value);
    }

    private function renderSceneBytes(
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
                    if ($dist < 52) {
                        $r = 45;
                        $g = 95;
                        $b = 145;
                    } elseif ($dist < 120) {
                        $grid = (($sx % 14) < 3 || ($sy % 14) < 3) ? 40 : 0;
                        $r = 140 + $grid;
                        $g = 165 + $grid;
                        $b = 130;
                    } else {
                        $speck = (($sx * 11 + $sy * 17) % 40);
                        $r = 195 + $speck;
                        $g = 188 + $speck;
                        $b = 170 + (int) ($speck * 0.7);
                    }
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
}
