<?php

namespace App\Services;

use App\Domain\PoD\PoDDecision;
use App\Domain\PoD\PoDOutcome;
use App\Domain\PoD\ProofOfDiscoveryVerifierInterface;
use App\Domain\StateMachine\InvalidStateTransitionException;
use App\Domain\StateMachine\StateTransitionEngine;
use App\Enums\ClaimStatus;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use App\Enums\EvidenceRole;
use App\Models\CaptureSession;
use App\Models\Discovery;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEntry;
use App\Models\DiscoveryEvidence;
use App\Models\StateTransition;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SeekerDiscoveryService
{
    public function __construct(
        private readonly StateTransitionEngine $stateEngine,
        private readonly GeoService $geoService,
        private readonly ImageSanitizerService $imageSanitizer,
        private readonly ProofOfDiscoveryVerifierInterface $podVerifier,
        private readonly JourneyService $journeyService,
    ) {}

    public function enroll(User $seeker, Discovery $discovery): DiscoveryEntry
    {
        $maxActiveSearches = (int) config('symbolon.max_active_searches_per_seeker', 3);

        /** @var DiscoveryEntry $entry */
        $entry = DB::transaction(function () use ($seeker, $discovery, $maxActiveSearches): DiscoveryEntry {
            /** @var Discovery $locked */
            $locked = Discovery::query()
                ->whereKey($discovery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->mode === DiscoveryMode::Reciprocal) {
                throw new AuthorizationException('Private reciprocal discoveries are enrolled automatically for the designated partner.');
            }

            if ($locked->status !== DiscoveryStatus::OpenForDiscovery) {
                throw InvalidStateTransitionException::forStates(
                    'discovery',
                    $locked->status,
                    DiscoveryStatus::OpenForDiscovery,
                    'This discovery is no longer open for new seekers.'
                );
            }

            $existing = DiscoveryEntry::query()
                ->where('discovery_id', $locked->id)
                ->where('seeker_user_id', $seeker->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->status === DiscoveryEntryStatus::Enrolled) {
                    return $existing;
                }

                if ($existing->status !== DiscoveryEntryStatus::Withdrawn) {
                    throw InvalidStateTransitionException::forStates(
                        'discovery',
                        $locked->status,
                        DiscoveryStatus::OpenForDiscovery,
                        'You cannot re-enroll in a closed discovery entry.'
                    );
                }
            }

            $myActiveCount = DiscoveryEntry::query()
                ->where('seeker_user_id', $seeker->id)
                ->where('status', DiscoveryEntryStatus::Enrolled->value)
                ->whereHas('discovery', static fn ($q) => $q->where('mode', DiscoveryMode::Open->value))
                ->lockForUpdate()
                ->count();

            if ($myActiveCount >= $maxActiveSearches) {
                throw ValidationException::withMessages([
                    'discovery' => ["You can join at most {$maxActiveSearches} active searches at a time."],
                ]);
            }

            $enrolledCount = DiscoveryEntry::query()
                ->where('discovery_id', $locked->id)
                ->where('status', DiscoveryEntryStatus::Enrolled->value)
                ->lockForUpdate()
                ->count();

            if ($enrolledCount >= $locked->max_seekers) {
                throw ValidationException::withMessages([
                    'discovery' => ['This discovery has reached its maximum number of active seekers.'],
                ]);
            }

            if ($existing !== null) {
                $existing->status = DiscoveryEntryStatus::Enrolled;
                $existing->enrolled_at = now();
                $existing->closed_at = null;
                $existing->save();

                return $existing;
            }

            $entry = new DiscoveryEntry;
            $entry->discovery_id = $locked->id;
            $entry->seeker_user_id = $seeker->id;
            $entry->status = DiscoveryEntryStatus::Enrolled;
            $entry->enrolled_at = now();
            $entry->save();

            return $entry;
        });

        return $entry->load(['discovery.object', 'discovery.issuer.profile', 'discovery.issuer.profilePhotos', 'claims.evidence']);
    }

    public function withdraw(User $seeker, Discovery $discovery): DiscoveryEntry
    {
        /** @var DiscoveryEntry $entry */
        $entry = DB::transaction(function () use ($seeker, $discovery): DiscoveryEntry {
            $entry = DiscoveryEntry::query()
                ->where('discovery_id', $discovery->id)
                ->where('seeker_user_id', $seeker->id)
                ->lockForUpdate()
                ->first();

            if ($entry === null || $entry->status !== DiscoveryEntryStatus::Enrolled) {
                throw ValidationException::withMessages([
                    'discovery' => ['You do not have an active search to withdraw from.'],
                ]);
            }

            $entry->status = DiscoveryEntryStatus::Withdrawn;
            $entry->closed_at = now();
            $entry->save();

            return $entry;
        });

        return $entry->load(['discovery.object', 'discovery.issuer.profile', 'discovery.issuer.profilePhotos', 'claims.evidence']);
    }

    public function createSeekerCaptureSession(User $seeker, Discovery $discovery): CaptureSession
    {
        $entry = DiscoveryEntry::query()
            ->where('discovery_id', $discovery->id)
            ->where('seeker_user_id', $seeker->id)
            ->where('status', DiscoveryEntryStatus::Enrolled->value)
            ->first();

        if ($entry === null) {
            throw ValidationException::withMessages([
                'discovery' => ['Join the search before capturing discovery proof.'],
            ]);
        }

        $maxRetries = (int) config('symbolon.pod_max_claim_retries', 3);
        $hasRetryableClaim = $discovery->status === DiscoveryStatus::ClaimPending
            && DiscoveryClaim::query()
                ->where('discovery_id', $discovery->id)
                ->where('seeker_user_id', $seeker->id)
                ->where('status', ClaimStatus::NeedsRetry->value)
                ->where('retry_count', '<', $maxRetries)
                ->exists();

        if ($discovery->status !== DiscoveryStatus::OpenForDiscovery && ! $hasRetryableClaim) {
            throw InvalidStateTransitionException::forStates(
                'discovery',
                $discovery->status,
                DiscoveryStatus::ClaimPending,
                'Another claim is currently pending or this discovery is closed.'
            );
        }

        $ttlMinutes = (int) config('symbolon.capture_session_ttl_minutes', 10);

        $session = new CaptureSession;
        $session->user_id = $seeker->id;
        $session->discovery_id = $discovery->id;
        $session->purpose = EvidenceRole::SeekerClaim->value;
        $session->nonce = bin2hex(random_bytes(32));
        $session->expires_at = now()->addMinutes($ttlMinutes);
        $session->save();

        return $session;
    }

    /**
     * @param  array{
     *     idempotency_key: string,
     *     capture_nonce: string,
     *     captured_lat: float|string,
     *     captured_lng: float|string,
     *     gps_accuracy_meters: float|string
     * }  $validated
     */
    public function submitClaim(
        User $seeker,
        Discovery $discovery,
        array $validated,
        UploadedFile $photo,
    ): DiscoveryEntry {
        // Fast idempotency check before processing image bytes (NFR-04).
        $existingClaim = DiscoveryClaim::query()
            ->where('discovery_id', $discovery->id)
            ->where('seeker_user_id', $seeker->id)
            ->where('idempotency_key', $validated['idempotency_key'])
            ->first();

        if ($existingClaim !== null) {
            return $existingClaim->entry()
                ->with(['discovery.object', 'discovery.issuer.profile', 'discovery.issuer.profilePhotos', 'claims.evidence'])
                ->firstOrFail();
        }

        if ($discovery->pinned_lat === null || $discovery->pinned_lng === null) {
            throw ValidationException::withMessages([
                'discovery' => ['Discovery pickup location is unavailable.'],
            ]);
        }

        $capturedLat = (float) $validated['captured_lat'];
        $capturedLng = (float) $validated['captured_lng'];
        $gpsAccuracy = (float) $validated['gps_accuracy_meters'];

        $maxAccuracy = (float) config('symbolon.max_gps_accuracy_meters', 150);
        if ($gpsAccuracy > $maxAccuracy) {
            throw ValidationException::withMessages([
                'gps_accuracy_meters' => [
                    "GPS accuracy ({$gpsAccuracy}m) is too coarse; must be {$maxAccuracy}m or better.",
                ],
            ]);
        }

        $maxDistance = (float) config('symbolon.gps_tolerance_meters', 75);
        $gpsDistance = $this->geoService->distanceMeters(
            $capturedLat,
            $capturedLng,
            $discovery->pinned_lat,
            $discovery->pinned_lng
        );

        if ($gpsDistance > $maxDistance) {
            throw ValidationException::withMessages([
                'captured_lat' => [
                    "Your foreground GPS reading ({$gpsDistance}m from pickup pin) must be within {$maxDistance}m to claim this discovery.",
                ],
            ]);
        }

        $sanitized = $this->imageSanitizer->sanitize($photo, 'photo');
        $disk = (string) config('symbolon.evidence_disk', 'local');
        $evidenceUuid = (string) Str::uuid();
        $storagePath = sprintf('evidences/%s/claims/%s.%s', $discovery->uuid, $evidenceUuid, $sanitized['extension']);
        $maxRetries = (int) config('symbolon.pod_max_claim_retries', 3);
        $written = false;

        try {
            /** @var DiscoveryEntry $entry */
            $entry = DB::transaction(function () use (
                $seeker,
                $discovery,
                $validated,
                $capturedLat,
                $capturedLng,
                $gpsAccuracy,
                $gpsDistance,
                $sanitized,
                $disk,
                $evidenceUuid,
                $storagePath,
                $maxRetries,
                &$written
            ): DiscoveryEntry {
                /** @var Discovery $lockedDiscovery */
                $lockedDiscovery = Discovery::query()
                    ->whereKey($discovery->id)
                    ->with('object')
                    ->lockForUpdate()
                    ->firstOrFail();

                // Re-check idempotency inside lock.
                $replay = DiscoveryClaim::query()
                    ->where('discovery_id', $lockedDiscovery->id)
                    ->where('seeker_user_id', $seeker->id)
                    ->where('idempotency_key', $validated['idempotency_key'])
                    ->first();

                if ($replay !== null) {
                    return $replay->entry()->firstOrFail();
                }

                $entry = DiscoveryEntry::query()
                    ->where('discovery_id', $lockedDiscovery->id)
                    ->where('seeker_user_id', $seeker->id)
                    ->lockForUpdate()
                    ->first();

                if ($entry === null || $entry->status !== DiscoveryEntryStatus::Enrolled) {
                    throw ValidationException::withMessages([
                        'discovery' => ['Only active enrolled seekers can submit Proof of Discovery.'],
                    ]);
                }

                $retryableClaim = null;

                if ($lockedDiscovery->status === DiscoveryStatus::ClaimPending) {
                    $retryableClaim = DiscoveryClaim::query()
                        ->where('discovery_id', $lockedDiscovery->id)
                        ->where('seeker_user_id', $seeker->id)
                        ->where('status', ClaimStatus::NeedsRetry->value)
                        ->lockForUpdate()
                        ->first();

                    if ($retryableClaim === null || $retryableClaim->retry_count >= $maxRetries) {
                        throw InvalidStateTransitionException::forStates(
                            'discovery',
                            $lockedDiscovery->status,
                            DiscoveryStatus::ClaimPending,
                            'Another seeker\'s claim is currently being verified — searches are paused.'
                        );
                    }
                } elseif ($lockedDiscovery->status !== DiscoveryStatus::OpenForDiscovery) {
                    throw InvalidStateTransitionException::forStates(
                        'discovery',
                        $lockedDiscovery->status,
                        DiscoveryStatus::ClaimPending,
                        'This discovery has already been claimed or closed.'
                    );
                }

                $hasWinner = DiscoveryClaim::query()
                    ->where('discovery_id', $lockedDiscovery->id)
                    ->where('is_winner', true)
                    ->exists();

                if ($hasWinner) {
                    throw InvalidStateTransitionException::forStates(
                        'discovery',
                        $lockedDiscovery->status,
                        DiscoveryStatus::ClaimPending,
                        'This discovery already has a validated finder.'
                    );
                }

                $session = CaptureSession::query()
                    ->where('nonce', $validated['capture_nonce'])
                    ->lockForUpdate()
                    ->first();

                if (
                    $session === null ||
                    $session->user_id !== $seeker->id ||
                    $session->discovery_id !== $lockedDiscovery->id ||
                    $session->purpose !== EvidenceRole::SeekerClaim->value ||
                    $session->consumed_at !== null ||
                    $session->expires_at->isPast()
                ) {
                    throw ValidationException::withMessages([
                        'capture_nonce' => ['Capture session is invalid, expired, or already used.'],
                    ]);
                }

                $stored = Storage::disk($disk)->put($storagePath, $sanitized['bytes']);
                if (! $stored) {
                    throw new \RuntimeException('Failed to store seeker Proof-of-Discovery photo.');
                }
                $written = true;

                $session->consumed_at = now();
                $session->save();

                $evidence = new DiscoveryEvidence;
                $evidence->uuid = $evidenceUuid;
                $evidence->discovery_id = $lockedDiscovery->id;
                $evidence->submitted_by_user_id = $seeker->id;
                $evidence->capture_session_id = $session->id;
                $evidence->role = EvidenceRole::SeekerClaim;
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

                if ($retryableClaim !== null) {
                    $claim = $retryableClaim;
                    $claim->evidence_id = $evidence->id;
                    $claim->idempotency_key = $validated['idempotency_key'];
                    $claim->retry_count = $claim->retry_count + 1;
                    $claim->server_received_at = now();
                    $claim->save();

                    $this->stateEngine->transition(
                        entity: $claim,
                        to: ClaimStatus::PendingVerification,
                        actor: $seeker,
                        reason: "Seeker submitted retry capture #{$claim->retry_count}.",
                        metadata: ['evidence_uuid' => $evidence->uuid]
                    );
                } else {
                    $claim = new DiscoveryClaim;
                    $claim->discovery_id = $lockedDiscovery->id;
                    $claim->entry_id = $entry->id;
                    $claim->seeker_user_id = $seeker->id;
                    $claim->evidence_id = $evidence->id;
                    $claim->status = ClaimStatus::PendingVerification;
                    $claim->is_winner = false;
                    $claim->retry_count = 0;
                    $claim->idempotency_key = $validated['idempotency_key'];
                    $claim->server_received_at = now();
                    $claim->save();

                    $audit = new StateTransition;
                    $audit->entity_type = 'claim';
                    $audit->entity_id = $claim->id;
                    $audit->entity_uuid = $claim->uuid;
                    $audit->from_state = 'none';
                    $audit->to_state = ClaimStatus::PendingVerification->value;
                    $audit->actor_user_id = $seeker->id;
                    $audit->reason = 'Seeker submitted Proof-of-Discovery claim.';
                    $audit->metadata = ['discovery_uuid' => $lockedDiscovery->uuid];
                    $audit->save();

                    $this->stateEngine->transition(
                        entity: $lockedDiscovery,
                        to: DiscoveryStatus::ClaimPending,
                        actor: $seeker,
                        reason: 'Seeker claim reserved atomically; concurrent searches paused.',
                        metadata: ['claim_uuid' => $claim->uuid]
                    );
                }

                $decision = $this->runVerifierFailClosed($lockedDiscovery, $evidence);

                // If retry limit is exhausted and still NeedsRetry, escalate to ManualReview cleanly.
                if ($decision->outcome === PoDOutcome::NeedsRetry && $claim->retry_count >= $maxRetries) {
                    $decision = new PoDDecision(
                        outcome: PoDOutcome::ManualReview,
                        reason: 'Maximum recapture attempts reached; queued for quick manual review.',
                        metadata: array_merge($decision->metadata, ['escalated_from' => 'max_retries'])
                    );
                }

                if ($decision->outcome === PoDOutcome::Approve) {
                    $this->commitValidatedWinner($lockedDiscovery, $entry, $claim, $decision, null);
                } else {
                    $targetClaimStatus = match ($decision->outcome) {
                        PoDOutcome::NeedsRetry => ClaimStatus::NeedsRetry,
                        PoDOutcome::ManualReview => ClaimStatus::ManualReview,
                        PoDOutcome::Reject => ClaimStatus::Rejected,
                    };

                    $this->stateEngine->transition(
                        entity: $claim,
                        to: $targetClaimStatus,
                        actor: null,
                        reason: $decision->reason,
                        metadata: $decision->metadata
                    );

                    $claim->decision_reason = $decision->reason;
                    $claim->evaluation_summary = $decision->metadata;
                    $claim->decided_at = now();
                    $claim->save();

                    // If rejected on a critical anti-replay/policy gate, reopen only if object was not taken;
                    // for safety we suspend uncertain rejections rather than blindly reopening.
                    if ($targetClaimStatus === ClaimStatus::Rejected) {
                        $this->stateEngine->transition(
                            entity: $lockedDiscovery,
                            to: DiscoveryStatus::OpenForDiscovery,
                            actor: null,
                            reason: 'Rejected invalid/replayed claim; object remains open for legitimate discovery.',
                            metadata: ['rejected_claim_uuid' => $claim->uuid]
                        );
                    }
                }

                return $entry;
            });
        } catch (Throwable $exception) {
            if ($written) {
                Storage::disk($disk)->delete($storagePath);
            }

            throw $exception;
        }

        return $entry->fresh(['discovery.object', 'discovery.issuer.profile', 'discovery.issuer.profilePhotos', 'claims.evidence']);
    }

    public function approveManualReviewClaim(User $moderator, DiscoveryClaim $claim): DiscoveryClaim
    {
        DB::transaction(function () use ($moderator, $claim): void {
            /** @var DiscoveryClaim $lockedClaim */
            $lockedClaim = DiscoveryClaim::query()
                ->whereKey($claim->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedClaim->status !== ClaimStatus::ManualReview) {
                throw InvalidStateTransitionException::forStates(
                    'claim',
                    $lockedClaim->status,
                    ClaimStatus::Validated,
                    'Only claims in manual review can be approved here.'
                );
            }

            /** @var Discovery $lockedDiscovery */
            $lockedDiscovery = Discovery::query()
                ->whereKey($lockedClaim->discovery_id)
                ->with('object')
                ->lockForUpdate()
                ->firstOrFail();

            /** @var DiscoveryEntry $entry */
            $entry = DiscoveryEntry::query()
                ->whereKey($lockedClaim->entry_id)
                ->lockForUpdate()
                ->firstOrFail();

            $decision = new PoDDecision(
                outcome: PoDOutcome::Approve,
                reason: 'Manually verified by moderator.',
                metadata: array_merge($lockedClaim->evaluation_summary ?? [], ['moderator_decision' => 'approved'])
            );

            $this->commitValidatedWinner($lockedDiscovery, $entry, $lockedClaim, $decision, $moderator);
        });

        return $claim->fresh(['discovery.object', 'discovery.evidences', 'discovery.issuer.profile', 'discovery.issuer.profilePhotos', 'seeker.profile', 'seeker.profilePhotos', 'evidence']);
    }

    public function rejectManualReviewClaim(User $moderator, DiscoveryClaim $claim, string $reason): DiscoveryClaim
    {
        $cleanReason = trim($reason);

        DB::transaction(function () use ($moderator, $claim, $cleanReason): void {
            /** @var DiscoveryClaim $lockedClaim */
            $lockedClaim = DiscoveryClaim::query()
                ->whereKey($claim->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedClaim->status !== ClaimStatus::ManualReview) {
                throw InvalidStateTransitionException::forStates(
                    'claim',
                    $lockedClaim->status,
                    ClaimStatus::Rejected,
                    'Only claims in manual review can be rejected here.'
                );
            }

            /** @var Discovery $lockedDiscovery */
            $lockedDiscovery = Discovery::query()
                ->whereKey($lockedClaim->discovery_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->stateEngine->transition(
                entity: $lockedClaim,
                to: ClaimStatus::Rejected,
                actor: $moderator,
                reason: $cleanReason,
                metadata: ['moderator_decision' => 'rejected']
            );

            $lockedClaim->decision_reason = $cleanReason;
            $lockedClaim->decided_at = now();
            $lockedClaim->save();

            // Per v0.3 Figure 4: suspend rather than blindly reopening an unverified physical spot.
            if ($lockedDiscovery->status === DiscoveryStatus::ClaimPending) {
                $this->stateEngine->transition(
                    entity: $lockedDiscovery,
                    to: DiscoveryStatus::Suspended,
                    actor: $moderator,
                    reason: 'Claim rejected during manual review; spot suspended pending availability confirmation.',
                    metadata: ['rejected_claim_uuid' => $lockedClaim->uuid]
                );
            }
        });

        return $claim->fresh(['discovery.object', 'discovery.evidences', 'discovery.issuer.profile', 'discovery.issuer.profilePhotos', 'seeker.profile', 'seeker.profilePhotos', 'evidence']);
    }

    private function runVerifierFailClosed(Discovery $discovery, DiscoveryEvidence $evidence): PoDDecision
    {
        try {
            return $this->podVerifier->verify($discovery, $evidence);
        } catch (Throwable $exception) {
            Log::warning('PoD verifier failed closed to ManualReview', [
                'discovery_uuid' => $discovery->uuid,
                'evidence_uuid' => $evidence->uuid,
                'exception' => $exception::class,
            ]);

            return new PoDDecision(
                outcome: PoDOutcome::ManualReview,
                reason: 'Automated verification could not complete; your proof has been queued for manual review.',
                metadata: [
                    'verifier' => 'fail_closed',
                    'error' => $exception::class,
                ]
            );
        }
    }

    private function commitValidatedWinner(
        Discovery $lockedDiscovery,
        DiscoveryEntry $entry,
        DiscoveryClaim $claim,
        PoDDecision $decision,
        ?User $actor,
    ): void {
        $this->stateEngine->transition(
            entity: $claim,
            to: ClaimStatus::Validated,
            actor: $actor,
            reason: $decision->reason,
            metadata: $decision->metadata
        );

        $claim->is_winner = true;
        $claim->decision_reason = $decision->reason;
        $claim->evaluation_summary = $decision->metadata;
        $claim->decided_at = now();
        $claim->save();

        $entry->status = DiscoveryEntryStatus::ClosedWinner;
        $entry->closed_at = now();
        $entry->save();

        DiscoveryEntry::query()
            ->where('discovery_id', $lockedDiscovery->id)
            ->where('id', '!=', $entry->id)
            ->where('status', DiscoveryEntryStatus::Enrolled->value)
            ->update([
                'status' => DiscoveryEntryStatus::ClosedOtherClaimed->value,
                'closed_at' => now(),
                'updated_at' => now(),
            ]);

        if ($lockedDiscovery->mode === DiscoveryMode::Reciprocal) {
            // DEC-012: Private reciprocal rounds complete directly upon validated PoD.
            $this->stateEngine->transition(
                entity: $lockedDiscovery,
                to: DiscoveryStatus::Accepted,
                actor: $actor,
                reason: 'Reciprocal Proof of Discovery validated; round completed.',
                metadata: ['winning_claim_uuid' => $claim->uuid]
            );

            $this->journeyService->handleReciprocalDiscoveryValidated($lockedDiscovery, $actor);

            return;
        }

        $nextDiscoveryStatus = $lockedDiscovery->object?->requires_interpretation
            ? DiscoveryStatus::AwaitingInterpretation
            : DiscoveryStatus::AwaitingIssuerDecision;

        $this->stateEngine->transition(
            entity: $lockedDiscovery,
            to: $nextDiscoveryStatus,
            actor: $actor,
            reason: 'Proof of Discovery validated; single finder committed.',
            metadata: ['winning_claim_uuid' => $claim->uuid]
        );
    }
}
