<?php

namespace App\Services;

use App\Domain\StateMachine\InvalidStateTransitionException;
use App\Domain\StateMachine\StateTransitionEngine;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use App\Enums\EvidenceRole;
use App\Enums\ObjectCategory;
use App\Models\CaptureSession;
use App\Models\Discovery;
use App\Models\DiscoveryEntry;
use App\Models\DiscoveryEvidence;
use App\Models\StateTransition;
use App\Models\SymbolonObject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class DiscoveryService
{
    public function __construct(
        private readonly StateTransitionEngine $stateEngine,
        private readonly GeoService $geoService,
        private readonly ImageSanitizerService $imageSanitizer,
    ) {}

    /**
     * @param  array{
     *     coarse_region_label: string,
     *     coarse_region_code?: string|null,
     *     category: string,
     *     title: string,
     *     hint?: string|null,
     *     requires_interpretation?: bool,
     *     pinned_lat: float|string,
     *     pinned_lng: float|string
     * }  $validated
     */
    public function createDraft(User $issuer, array $validated): Discovery
    {
        $pinnedLat = (float) $validated['pinned_lat'];
        $pinnedLng = (float) $validated['pinned_lng'];
        $regionLabel = trim($validated['coarse_region_label']);
        $regionCode = isset($validated['coarse_region_code']) && trim($validated['coarse_region_code']) !== ''
            ? strtoupper(trim($validated['coarse_region_code']))
            : strtoupper(Str::slug($regionLabel, '-'));
        $regionCode = substr($regionCode, 0, 32);

        $maxActive = (int) config('symbolon.max_active_open_discoveries_per_issuer', 1);

        /** @var Discovery $discovery */
        $discovery = DB::transaction(function () use (
            $issuer,
            $validated,
            $pinnedLat,
            $pinnedLng,
            $regionCode,
            $regionLabel,
            $maxActive
        ): Discovery {
            $activeCount = Discovery::query()
                ->where('issuer_user_id', $issuer->id)
                ->where('mode', DiscoveryMode::Open->value)
                ->whereIn('status', DiscoveryStatus::activeQuotaValues())
                ->lockForUpdate()
                ->count();

            if ($activeCount >= $maxActive) {
                throw ValidationException::withMessages([
                    'discovery' => ["You already have {$activeCount} active open discovery (limit: {$maxActive})."],
                ]);
            }

            $object = new SymbolonObject([
                'category' => ObjectCategory::from($validated['category']),
                'title' => trim($validated['title']),
                'hint' => isset($validated['hint']) && trim($validated['hint']) !== '' ? trim($validated['hint']) : null,
                'requires_interpretation' => (bool) ($validated['requires_interpretation'] ?? false),
                'policy_attested_at' => now(),
            ]);
            $object->issuer_user_id = $issuer->id;
            $object->save();

            $discovery = new Discovery([
                'coarse_region_code' => $regionCode,
                'coarse_region_label' => $regionLabel,
                'pinned_lat' => $pinnedLat,
                'pinned_lng' => $pinnedLng,
                'max_seekers' => (int) config('symbolon.default_max_seekers', 5),
            ]);
            $discovery->object_id = $object->id;
            $discovery->issuer_user_id = $issuer->id;
            $discovery->collection_point_id = null;
            $discovery->mode = DiscoveryMode::Open;
            $discovery->status = DiscoveryStatus::Draft;
            $discovery->save();

            $audit = new StateTransition;
            $audit->entity_type = 'discovery';
            $audit->entity_id = $discovery->id;
            $audit->entity_uuid = $discovery->uuid;
            $audit->from_state = 'none';
            $audit->to_state = DiscoveryStatus::Draft->value;
            $audit->actor_user_id = $issuer->id;
            $audit->reason = 'Draft object registered by issuer.';
            $audit->metadata = ['coarse_region_label' => $regionLabel];
            $audit->save();

            return $discovery;
        });

        return $discovery->load(['object', 'evidences', 'transitions']);
    }

    public function createCaptureSession(User $issuer, Discovery $discovery): CaptureSession
    {
        if ($discovery->status !== DiscoveryStatus::Draft) {
            throw InvalidStateTransitionException::forStates(
                'discovery',
                $discovery->status,
                DiscoveryStatus::PendingValidation,
                'Capture sessions can only be created while the discovery is in draft status.'
            );
        }

        $ttlMinutes = (int) config('symbolon.capture_session_ttl_minutes', 10);

        $session = new CaptureSession;
        $session->user_id = $issuer->id;
        $session->discovery_id = $discovery->id;
        $session->purpose = EvidenceRole::IssuerPlacement->value;
        $session->nonce = bin2hex(random_bytes(32));
        $session->expires_at = now()->addMinutes($ttlMinutes);
        $session->save();

        return $session;
    }

    /**
     * @param  array{
     *     capture_nonce: string,
     *     pinned_lat: float|string,
     *     pinned_lng: float|string,
     *     captured_lat: float|string,
     *     captured_lng: float|string,
     *     gps_accuracy_meters: float|string
     * }  $validated
     */
    public function submitPlacement(
        User $issuer,
        Discovery $discovery,
        array $validated,
        UploadedFile $photo,
    ): Discovery {
        $pinnedLat = (float) $validated['pinned_lat'];
        $pinnedLng = (float) $validated['pinned_lng'];
        $capturedLat = (float) $validated['captured_lat'];
        $capturedLng = (float) $validated['captured_lng'];
        $gpsAccuracy = (float) $validated['gps_accuracy_meters'];

        $maxGpsAccuracy = (float) config('symbolon.max_gps_accuracy_meters', 150);
        if ($gpsAccuracy > $maxGpsAccuracy) {
            throw ValidationException::withMessages([
                'gps_accuracy_meters' => [
                    "GPS accuracy ({$gpsAccuracy}m) is too coarse; must be {$maxGpsAccuracy}m or better.",
                ],
            ]);
        }

        $maxAllowedGpsDistance = (float) config('symbolon.gps_tolerance_meters', 75);
        $gpsDistance = $this->geoService->distanceMeters($capturedLat, $capturedLng, $pinnedLat, $pinnedLng);

        if ($gpsDistance > $maxAllowedGpsDistance) {
            throw ValidationException::withMessages([
                'captured_lat' => [
                    "Your foreground GPS reading ({$gpsDistance}m from your pinned spot) must be within {$maxAllowedGpsDistance}m of the pickup pin.",
                ],
            ]);
        }

        $sanitized = $this->imageSanitizer->sanitize($photo, 'photo');
        $disk = (string) config('symbolon.evidence_disk', 'local');
        $evidenceUuid = (string) Str::uuid();
        $storagePath = sprintf('evidences/%s/%s.%s', $discovery->uuid, $evidenceUuid, $sanitized['extension']);
        $written = false;

        try {
            DB::transaction(function () use (
                $issuer,
                $discovery,
                $validated,
                $pinnedLat,
                $pinnedLng,
                $capturedLat,
                $capturedLng,
                $gpsAccuracy,
                $gpsDistance,
                $sanitized,
                $disk,
                $evidenceUuid,
                $storagePath,
                &$written
            ): void {
                $session = CaptureSession::query()
                    ->where('nonce', $validated['capture_nonce'])
                    ->lockForUpdate()
                    ->first();

                if (
                    $session === null ||
                    $session->user_id !== $issuer->id ||
                    $session->discovery_id !== $discovery->id ||
                    $session->purpose !== EvidenceRole::IssuerPlacement->value ||
                    $session->consumed_at !== null ||
                    $session->expires_at->isPast()
                ) {
                    throw ValidationException::withMessages([
                        'capture_nonce' => ['Capture session is invalid, expired, or already used.'],
                    ]);
                }

                $stored = Storage::disk($disk)->put($storagePath, $sanitized['bytes']);
                if (! $stored) {
                    throw new \RuntimeException('Failed to persist placement evidence photo.');
                }
                $written = true;

                $session->consumed_at = now();
                $session->save();

                $discovery->pinned_lat = $pinnedLat;
                $discovery->pinned_lng = $pinnedLng;
                $discovery->save();

                $evidence = new DiscoveryEvidence;
                $evidence->uuid = $evidenceUuid;
                $evidence->discovery_id = $discovery->id;
                $evidence->submitted_by_user_id = $issuer->id;
                $evidence->capture_session_id = $session->id;
                $evidence->role = EvidenceRole::IssuerPlacement;
                $evidence->storage_disk = $disk;
                $evidence->storage_path = $storagePath;
                $evidence->mime_type = $sanitized['mime'];
                $evidence->size_bytes = $sanitized['size'];
                $evidence->sha256_hash = $sanitized['sha256'];
                $evidence->perceptual_hash = $sanitized['dhash'];
                $evidence->captured_lat = $capturedLat;
                $evidence->captured_lng = $capturedLng;
                $evidence->gps_accuracy_meters = $gpsAccuracy;
                $evidence->distance_to_spot_meters = $gpsDistance;
                $evidence->captured_at = now();
                $evidence->save();

                $this->stateEngine->transition(
                    entity: $discovery,
                    to: DiscoveryStatus::PendingValidation,
                    actor: $issuer,
                    reason: 'Placement photo and GPS evidence submitted.',
                    metadata: [
                        'evidence_uuid' => $evidence->uuid,
                        'distance_to_pin_meters' => $gpsDistance,
                        'gps_accuracy_meters' => $gpsAccuracy,
                    ]
                );

                // DEC-011: Auto-approve issuer placement once automated checks pass (no human bottleneck).
                $delaySeconds = max(0, (int) config('symbolon.release_delay_seconds', 0));
                $expiryDays = max(1, (int) config('symbolon.discovery_expiry_days', 7));
                $releaseAt = now()->addSeconds($delaySeconds);

                $this->stateEngine->transition(
                    entity: $discovery,
                    to: DiscoveryStatus::ApprovedWaitingRelease,
                    actor: null,
                    reason: 'Automated placement checks passed (nonce, GPS proximity, sanitized photo).',
                    metadata: ['release_delay_seconds' => $delaySeconds],
                );

                $discovery->release_at = $releaseAt;
                $discovery->expires_at = $releaseAt->copy()->addDays($expiryDays);
                $discovery->rejection_reason = null;
                $discovery->save();

                if ($delaySeconds === 0) {
                    $this->stateEngine->transition(
                        entity: $discovery,
                        to: DiscoveryStatus::OpenForDiscovery,
                        actor: null,
                        reason: 'Released to Open for Discovery.',
                    );

                    $discovery->released_at = now();
                    $discovery->save();

                    // Auto-enroll the designated partner for private reciprocal rounds so they immediately see the pickup pin.
                    if ($discovery->mode === DiscoveryMode::Reciprocal) {
                        $round = $discovery->journeyRound()->first();
                        if ($round !== null) {
                            $existingEntry = DiscoveryEntry::query()
                                ->where('discovery_id', $discovery->id)
                                ->where('seeker_user_id', $round->designated_seeker_user_id)
                                ->first();

                            if ($existingEntry === null) {
                                $entry = new DiscoveryEntry;
                                $entry->discovery_id = $discovery->id;
                                $entry->seeker_user_id = $round->designated_seeker_user_id;
                                $entry->status = DiscoveryEntryStatus::Enrolled;
                                $entry->enrolled_at = now();
                                $entry->save();
                            }
                        }
                    }
                }
            });
        } catch (Throwable $exception) {
            if ($written) {
                Storage::disk($disk)->delete($storagePath);
            }

            throw $exception;
        }

        return $discovery->fresh(['object', 'evidences', 'transitions']);
    }

    public function cancel(User $issuer, Discovery $discovery, ?string $reason = null): Discovery
    {
        $this->stateEngine->transition(
            entity: $discovery,
            to: DiscoveryStatus::Cancelled,
            actor: $issuer,
            reason: $reason ?? 'Cancelled by issuer.',
        );

        return $discovery->fresh(['object', 'evidences', 'transitions']);
    }

    public function approve(User $moderator, Discovery $discovery): Discovery
    {
        $delaySeconds = max(0, (int) config('symbolon.release_delay_seconds', 0));
        $expiryDays = max(1, (int) config('symbolon.discovery_expiry_days', 7));

        DB::transaction(function () use ($moderator, $discovery, $delaySeconds, $expiryDays): void {
            $releaseAt = now()->addSeconds($delaySeconds);

            $this->stateEngine->transition(
                entity: $discovery,
                to: DiscoveryStatus::ApprovedWaitingRelease,
                actor: $moderator,
                reason: 'Placement approved by moderation.',
                metadata: ['release_delay_seconds' => $delaySeconds],
            );

            $discovery->release_at = $releaseAt;
            $discovery->expires_at = $releaseAt->copy()->addDays($expiryDays);
            $discovery->rejection_reason = null;
            $discovery->save();

            if ($delaySeconds === 0) {
                $this->stateEngine->transition(
                    entity: $discovery,
                    to: DiscoveryStatus::OpenForDiscovery,
                    actor: $moderator,
                    reason: 'Safety release window satisfied (POC immediate release).',
                );

                $discovery->released_at = now();
                $discovery->save();
            }
        });

        return $discovery->fresh(['object', 'issuer.profile', 'issuer.profilePhotos', 'evidences', 'transitions']);
    }

    public function reject(User $moderator, Discovery $discovery, string $reason): Discovery
    {
        DB::transaction(function () use ($moderator, $discovery, $reason): void {
            $cleanReason = trim($reason);

            $this->stateEngine->transition(
                entity: $discovery,
                to: DiscoveryStatus::Rejected,
                actor: $moderator,
                reason: $cleanReason,
            );

            $discovery->rejection_reason = $cleanReason;
            $discovery->save();
        });

        return $discovery->fresh(['object', 'issuer.profile', 'issuer.profilePhotos', 'evidences', 'transitions']);
    }
}
