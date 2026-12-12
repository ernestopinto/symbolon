<?php

namespace App\Services;

use App\Domain\StateMachine\InvalidStateTransitionException;
use App\Domain\StateMachine\StateTransitionEngine;
use App\Enums\DiscoveryEntryStatus;
use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use App\Enums\JourneyStatus;
use App\Enums\MeetingStatus;
use App\Enums\ObjectCategory;
use App\Models\Discovery;
use App\Models\DiscoveryClaim;
use App\Models\DiscoveryEntry;
use App\Models\DiscoveryInterpretation;
use App\Models\Journey;
use App\Models\JourneyMessage;
use App\Models\JourneyRound;
use App\Models\MeetingInvitation;
use App\Models\StateTransition;
use App\Models\SymbolonObject;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JourneyService
{
    /**
     * @var list<string>
     */
    public const JOURNEY_RELATIONS = [
        'initiator.profile',
        'initiator.profilePhotos',
        'counterpart.profile',
        'counterpart.profilePhotos',
        'rounds.issuer.profile',
        'rounds.designatedSeeker.profile',
        'rounds.discovery.object',
        'rounds.discovery.evidences',
        'rounds.discovery.interpretation',
        'rounds.discovery.entries',
        'rounds.discovery.claims.evidence',
        'meetings',
    ];

    public function __construct(
        private readonly StateTransitionEngine $stateEngine,
    ) {}

    public function submitInterpretation(User $finder, Discovery $discovery, string $responseText): DiscoveryInterpretation
    {
        $cleanText = trim($responseText);

        /** @var DiscoveryInterpretation $interpretation */
        $interpretation = DB::transaction(function () use ($finder, $discovery, $cleanText): DiscoveryInterpretation {
            /** @var Discovery $locked */
            $locked = Discovery::query()
                ->whereKey($discovery->id)
                ->lockForUpdate()
                ->firstOrFail();

            $winningClaim = DiscoveryClaim::query()
                ->where('discovery_id', $locked->id)
                ->where('is_winner', true)
                ->first();

            if ($winningClaim === null || $winningClaim->seeker_user_id !== $finder->id) {
                throw new AuthorizationException('Only the validated finder may submit an interpretation.');
            }

            if ($locked->status !== DiscoveryStatus::AwaitingInterpretation) {
                throw InvalidStateTransitionException::forStates(
                    'discovery',
                    $locked->status,
                    DiscoveryStatus::AwaitingIssuerDecision,
                    'This discovery is not awaiting an interpretation.'
                );
            }

            $existing = DiscoveryInterpretation::query()
                ->where('discovery_id', $locked->id)
                ->first();

            if ($existing !== null) {
                throw InvalidStateTransitionException::forStates(
                    'discovery',
                    $locked->status,
                    DiscoveryStatus::AwaitingIssuerDecision,
                    'An interpretation has already been submitted for this discovery.'
                );
            }

            $interpretation = new DiscoveryInterpretation;
            $interpretation->discovery_id = $locked->id;
            $interpretation->seeker_user_id = $finder->id;
            $interpretation->response_text = $cleanText;
            $interpretation->submitted_at = now();
            $interpretation->save();

            $this->stateEngine->transition(
                entity: $locked,
                to: DiscoveryStatus::AwaitingIssuerDecision,
                actor: $finder,
                reason: 'Validated finder submitted optional interpretation.',
                metadata: ['interpretation_uuid' => $interpretation->uuid]
            );

            return $interpretation;
        });

        return $interpretation->load(['discovery.object', 'seeker.profile', 'seeker.profilePhotos']);
    }

    /**
     * @return array{discovery: Discovery, journey: Journey|null}
     */
    public function decideDiscovery(User $issuer, Discovery $discovery, string $decision): array
    {
        $maxActiveJourneys = (int) config('symbolon.max_active_journeys_per_user', 3);

        /** @var array{discovery: Discovery, journey: Journey|null} $result */
        $result = DB::transaction(function () use ($issuer, $discovery, $decision, $maxActiveJourneys): array {
            /** @var Discovery $locked */
            $locked = Discovery::query()
                ->whereKey($discovery->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->issuer_user_id !== $issuer->id) {
                throw new AuthorizationException('Only the issuer may accept or dismiss this discovery.');
            }

            if ($locked->mode !== DiscoveryMode::Open) {
                throw ValidationException::withMessages([
                    'discovery' => ['Private reciprocal rounds complete automatically without a separate decision.'],
                ]);
            }

            if ($locked->status !== DiscoveryStatus::AwaitingIssuerDecision) {
                throw InvalidStateTransitionException::forStates(
                    'discovery',
                    $locked->status,
                    $decision === 'accept' ? DiscoveryStatus::Accepted : DiscoveryStatus::Dismissed,
                    'This discovery is not awaiting an issuer decision.'
                );
            }

            if ($decision === 'dismiss') {
                // Physical validation != social acceptance: finder keeps the object, no second winner, no chat.
                $this->stateEngine->transition(
                    entity: $locked,
                    to: DiscoveryStatus::Dismissed,
                    actor: $issuer,
                    reason: 'Issuer chose not to continue into a journey; finder keeps the gift.',
                );

                return [
                    'discovery' => $locked,
                    'journey' => null,
                ];
            }

            /** @var DiscoveryClaim|null $winningClaim */
            $winningClaim = DiscoveryClaim::query()
                ->where('discovery_id', $locked->id)
                ->where('is_winner', true)
                ->first();

            if ($winningClaim === null) {
                throw ValidationException::withMessages([
                    'discovery' => ['Cannot accept a discovery without a validated finder.'],
                ]);
            }

            $finderId = $winningClaim->seeker_user_id;

            $activeStatuses = [
                JourneyStatus::ReciprocalRoundOpen->value,
                JourneyStatus::MinimumCycleComplete->value,
                JourneyStatus::ActiveConnected->value,
                JourneyStatus::Paused->value,
            ];

            $issuerActiveJourneys = Journey::query()
                ->whereIn('status', $activeStatuses)
                ->where(static function ($q) use ($issuer): void {
                    $q->where('initiator_user_id', $issuer->id)
                        ->orWhere('counterpart_user_id', $issuer->id);
                })
                ->lockForUpdate()
                ->count();

            if ($issuerActiveJourneys >= $maxActiveJourneys) {
                throw ValidationException::withMessages([
                    'journey' => ["You already have {$issuerActiveJourneys} active journeys (limit: {$maxActiveJourneys}). Close a journey before starting a new one."],
                ]);
            }

            $finderActiveJourneys = Journey::query()
                ->whereIn('status', $activeStatuses)
                ->where(static function ($q) use ($finderId): void {
                    $q->where('initiator_user_id', $finderId)
                        ->orWhere('counterpart_user_id', $finderId);
                })
                ->lockForUpdate()
                ->count();

            if ($finderActiveJourneys >= $maxActiveJourneys) {
                throw ValidationException::withMessages([
                    'journey' => ['The finder has reached their active journeys limit right now.'],
                ]);
            }

            $this->stateEngine->transition(
                entity: $locked,
                to: DiscoveryStatus::Accepted,
                actor: $issuer,
                reason: 'Issuer accepted discovery and started a private reciprocal journey.',
            );

            $journey = new Journey;
            $journey->initiator_user_id = $issuer->id;
            $journey->counterpart_user_id = $finderId;
            $journey->origin_discovery_id = $locked->id;
            $journey->status = JourneyStatus::ReciprocalRoundOpen;
            $journey->completed_cycles_count = 0;
            $journey->save();

            $audit = new StateTransition;
            $audit->entity_type = 'journey';
            $audit->entity_id = $journey->id;
            $audit->entity_uuid = $journey->uuid;
            $audit->from_state = 'none';
            $audit->to_state = JourneyStatus::ReciprocalRoundOpen->value;
            $audit->actor_user_id = $issuer->id;
            $audit->reason = 'Journey created with reversed reciprocal round open.';
            $audit->metadata = ['origin_discovery_uuid' => $locked->uuid];
            $audit->save();

            // Cycle 1, Round 1 — already completed by the accepted open discovery.
            $roundOne = new JourneyRound;
            $roundOne->journey_id = $journey->id;
            $roundOne->cycle_number = 1;
            $roundOne->round_number = 1;
            $roundOne->issuer_user_id = $issuer->id;
            $roundOne->designated_seeker_user_id = $finderId;
            $roundOne->discovery_id = $locked->id;
            $roundOne->completed_at = now();
            $roundOne->save();

            // Cycle 1, Round 2 — reversed roles: finder becomes Issuer, original issuer becomes designated Seeker.
            $roundTwo = new JourneyRound;
            $roundTwo->journey_id = $journey->id;
            $roundTwo->cycle_number = 1;
            $roundTwo->round_number = 2;
            $roundTwo->issuer_user_id = $finderId;
            $roundTwo->designated_seeker_user_id = $issuer->id;
            $roundTwo->discovery_id = null;
            $roundTwo->completed_at = null;
            $roundTwo->save();

            return [
                'discovery' => $locked,
                'journey' => $journey,
            ];
        });

        $discoveryFresh = $result['discovery']->fresh([
            'object',
            'evidences',
            'transitions',
            'interpretation.seeker.profile',
            'interpretation.seeker.profilePhotos',
            'claims.seeker.profile',
            'claims.seeker.profilePhotos',
            'journeyRound.journey',
        ]);

        $journeyFresh = $result['journey']?->fresh(self::JOURNEY_RELATIONS);

        return [
            'discovery' => $discoveryFresh,
            'journey' => $journeyFresh,
        ];
    }

    /**
     * @param  array{
     *     coarse_region_label: string,
     *     coarse_region_code?: string|null,
     *     category: string,
     *     title: string,
     *     hint?: string|null,
     *     pinned_lat: float|string,
     *     pinned_lng: float|string
     * }  $validated
     * @return array{journey: Journey, discovery: Discovery}
     */
    public function createReciprocalDiscovery(User $issuer, Journey $journey, array $validated): array
    {
        $pinnedLat = (float) $validated['pinned_lat'];
        $pinnedLng = (float) $validated['pinned_lng'];
        $regionLabel = trim($validated['coarse_region_label']);
        $regionCode = isset($validated['coarse_region_code']) && trim($validated['coarse_region_code']) !== ''
            ? strtoupper(trim($validated['coarse_region_code']))
            : strtoupper(Str::slug($regionLabel, '-'));
        $regionCode = substr($regionCode, 0, 32);

        /** @var array{journey: Journey, discovery: Discovery} $created */
        $created = DB::transaction(function () use (
            $issuer,
            $journey,
            $validated,
            $pinnedLat,
            $pinnedLng,
            $regionCode,
            $regionLabel
        ): array {
            /** @var Journey $lockedJourney */
            $lockedJourney = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedJourney->status !== JourneyStatus::ReciprocalRoundOpen) {
                throw InvalidStateTransitionException::forStates(
                    'journey',
                    $lockedJourney->status,
                    JourneyStatus::ReciprocalRoundOpen,
                    'This journey does not have an open reciprocal round right now.'
                );
            }

            /** @var JourneyRound|null $openRound */
            $openRound = JourneyRound::query()
                ->where('journey_id', $lockedJourney->id)
                ->whereNull('completed_at')
                ->orderBy('cycle_number')
                ->orderBy('round_number')
                ->lockForUpdate()
                ->first();

            if ($openRound === null) {
                throw ValidationException::withMessages([
                    'round' => ['No open reciprocal round found for this journey.'],
                ]);
            }

            if ($openRound->issuer_user_id !== $issuer->id) {
                throw new AuthorizationException('It is your partner\'s turn to place the object for this round.');
            }

            if ($openRound->discovery_id !== null) {
                throw ValidationException::withMessages([
                    'round' => ['A reciprocal object has already been registered for this round.'],
                ]);
            }

            // DEC-012: Private reciprocal rounds skip optional interpretation (direct PoD completion).
            $object = new SymbolonObject([
                'category' => ObjectCategory::from($validated['category']),
                'title' => trim($validated['title']),
                'hint' => isset($validated['hint']) && trim($validated['hint']) !== '' ? trim($validated['hint']) : null,
                'requires_interpretation' => false,
                'policy_attested_at' => now(),
            ]);
            $object->issuer_user_id = $issuer->id;
            $object->save();

            $discovery = new Discovery([
                'coarse_region_code' => $regionCode,
                'coarse_region_label' => $regionLabel,
                'pinned_lat' => $pinnedLat,
                'pinned_lng' => $pinnedLng,
                'max_seekers' => 1,
            ]);
            $discovery->object_id = $object->id;
            $discovery->issuer_user_id = $issuer->id;
            $discovery->collection_point_id = null;
            $discovery->mode = DiscoveryMode::Reciprocal;
            $discovery->status = DiscoveryStatus::Draft;
            $discovery->save();

            $audit = new StateTransition;
            $audit->entity_type = 'discovery';
            $audit->entity_id = $discovery->id;
            $audit->entity_uuid = $discovery->uuid;
            $audit->from_state = 'none';
            $audit->to_state = DiscoveryStatus::Draft->value;
            $audit->actor_user_id = $issuer->id;
            $audit->reason = "Private reciprocal object registered for Cycle {$openRound->cycle_number}, Round {$openRound->round_number}.";
            $audit->metadata = ['journey_uuid' => $lockedJourney->uuid];
            $audit->save();

            $openRound->discovery_id = $discovery->id;
            $openRound->save();

            return [
                'journey' => $lockedJourney,
                'discovery' => $discovery,
            ];
        });

        return [
            'journey' => $created['journey']->fresh(self::JOURNEY_RELATIONS),
            'discovery' => $created['discovery']->fresh(['object', 'evidences', 'transitions']),
        ];
    }

    /**
     * Called inside SeekerDiscoveryService::commitValidatedWinner's DB transaction
     * whenever a private reciprocal discovery receives a validated PoD winner.
     */
    public function handleReciprocalDiscoveryValidated(Discovery $lockedDiscovery, ?User $actor): void
    {
        /** @var JourneyRound|null $round */
        $round = JourneyRound::query()
            ->where('discovery_id', $lockedDiscovery->id)
            ->lockForUpdate()
            ->first();

        if ($round === null || $round->completed_at !== null) {
            return;
        }

        $round->completed_at = now();
        $round->save();

        /** @var Journey $journey */
        $journey = Journey::query()
            ->whereKey($round->journey_id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($round->round_number === 1) {
            // Round 1 of Cycle 2+ completed: open Round 2 with reversed roles.
            $roundTwo = new JourneyRound;
            $roundTwo->journey_id = $journey->id;
            $roundTwo->cycle_number = $round->cycle_number;
            $roundTwo->round_number = 2;
            $roundTwo->issuer_user_id = $round->designated_seeker_user_id;
            $roundTwo->designated_seeker_user_id = $round->issuer_user_id;
            $roundTwo->discovery_id = null;
            $roundTwo->completed_at = null;
            $roundTwo->save();

            return;
        }

        // Round 2 completed => full reciprocal cycle completed!
        $journey->completed_cycles_count = $journey->completed_cycles_count + 1;
        $journey->save();

        if ($journey->status === JourneyStatus::ReciprocalRoundOpen) {
            $this->stateEngine->transition(
                entity: $journey,
                to: JourneyStatus::MinimumCycleComplete,
                actor: $actor,
                reason: "Reciprocal cycle #{$journey->completed_cycles_count} completed.",
                metadata: ['completed_cycles_count' => $journey->completed_cycles_count]
            );

            // DEC-012: If chat was already mutually consented in a prior cycle, restore ActiveConnected immediately.
            if ($journey->hasMutualChatConsent()) {
                $this->stateEngine->transition(
                    entity: $journey,
                    to: JourneyStatus::ActiveConnected,
                    actor: null,
                    reason: 'Restored active connected state with existing mutual chat consent.',
                );
            }
        }
    }

    public function consentToChat(User $actor, Journey $journey): Journey
    {
        DB::transaction(function () use ($actor, $journey): void {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->canProposePostCycleOptions()) {
                throw new AuthorizationException('Chat cannot be unlocked until at least one complete reciprocal cycle is finished.');
            }

            if ($locked->isInitiator($actor)) {
                if ($locked->chat_proposed_by_user_id === null) {
                    $locked->chat_proposed_by_user_id = $actor->id;
                }
                if ($locked->chat_initiator_consented_at === null) {
                    $locked->chat_initiator_consented_at = now();
                }
                $locked->save();
            } else {
                // Original issuer leads the post-cycle proposal; counterpart confirms mutual consent.
                if ($locked->chat_proposed_by_user_id === null) {
                    throw new AuthorizationException('Waiting for the original issuer to open the chat invitation first.');
                }
                if ($locked->chat_counterpart_consented_at === null) {
                    $locked->chat_counterpart_consented_at = now();
                    $locked->save();
                }
            }

            if ($locked->hasMutualChatConsent() && $locked->status === JourneyStatus::MinimumCycleComplete) {
                $this->stateEngine->transition(
                    entity: $locked,
                    to: JourneyStatus::ActiveConnected,
                    actor: $actor,
                    reason: 'Mutual opt-in chat consent recorded.',
                );
            }
        });

        return $journey->fresh(self::JOURNEY_RELATIONS);
    }

    public function sendMessage(User $sender, Journey $journey, string $body): JourneyMessage
    {
        $cleanBody = trim($body);

        if ($cleanBody === '') {
            throw ValidationException::withMessages([
                'body' => ['Message cannot be empty.'],
            ]);
        }

        /** @var JourneyMessage $message */
        $message = DB::transaction(function () use ($sender, $journey, $cleanBody): JourneyMessage {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->canUseChat()) {
                throw new AuthorizationException('Chat requires a completed reciprocal cycle and mutual opt-in consent.');
            }

            $message = new JourneyMessage;
            $message->journey_id = $locked->id;
            $message->sender_user_id = $sender->id;
            $message->body = $cleanBody;
            $message->created_at = now();
            $message->save();

            $this->touchLastReadAt($locked, $sender);

            return $message;
        });

        return $message->load('sender.profile');
    }

    public function markMessagesRead(User $viewer, Journey $journey): void
    {
        $this->touchLastReadAt($journey, $viewer);
    }

    /**
     * @return array{
     *     unreadMessagesCount: int,
     *     latestJourneyUuid: string|null,
     *     latestSenderName: string|null,
     *     pendingMeetingsCount: int,
     *     latestMeetingJourneyUuid: string|null,
     *     latestMeetingPlaceLabel: string|null,
     *     latestMeetingProposerName: string|null
     * }
     */
    public function getUnreadSummary(User $user): array
    {
        $activeJourneys = Journey::query()
            ->where('completed_cycles_count', '>=', 1)
            ->whereNotIn('status', [JourneyStatus::Paused->value, JourneyStatus::Closed->value])
            ->where(static function ($q) use ($user): void {
                $q->where('initiator_user_id', $user->id)
                    ->orWhere('counterpart_user_id', $user->id);
            })
            ->get();

        $totalUnread = 0;
        $latestMessage = null;
        $latestJourneyUuid = null;

        foreach ($activeJourneys as $journey) {
            if (! $journey->canUseChat()) {
                continue;
            }

            $lastReadAt = $journey->lastReadAtFor($user);

            $unreadQuery = JourneyMessage::query()
                ->where('journey_id', $journey->id)
                ->where('sender_user_id', '!=', $user->id);

            if ($lastReadAt !== null) {
                $unreadQuery->where('created_at', '>', $lastReadAt);
            }

            $count = (clone $unreadQuery)->count();
            if ($count === 0) {
                continue;
            }

            $totalUnread += $count;

            /** @var JourneyMessage|null $candidate */
            $candidate = (clone $unreadQuery)
                ->with('sender.profile')
                ->latest('id')
                ->first();

            if (
                $candidate !== null
                && ($latestMessage === null || $candidate->id > $latestMessage->id)
            ) {
                $latestMessage = $candidate;
                $latestJourneyUuid = $journey->uuid;
            }
        }

        // Incoming pending Find Me proposals on active journeys (not proposed by the current user).
        $activeJourneyIds = $activeJourneys->pluck('id');
        $pendingMeetingsCount = 0;
        $latestMeeting = null;

        if ($activeJourneyIds->isNotEmpty()) {
            $meetingQuery = MeetingInvitation::query()
                ->whereIn('journey_id', $activeJourneyIds)
                ->where('status', MeetingStatus::Proposed->value)
                ->where('proposed_by_user_id', '!=', $user->id);

            $pendingMeetingsCount = (clone $meetingQuery)->count();
            if ($pendingMeetingsCount > 0) {
                /** @var MeetingInvitation|null $latestMeeting */
                $latestMeeting = (clone $meetingQuery)
                    ->with(['journey', 'proposedBy.profile'])
                    ->latest('id')
                    ->first();
            }
        }

        return [
            'unreadMessagesCount' => $totalUnread,
            'latestJourneyUuid' => $latestJourneyUuid,
            'latestSenderName' => $latestMessage?->sender?->profile?->display_name
                ?? $latestMessage?->sender?->username,
            'pendingMeetingsCount' => $pendingMeetingsCount,
            'latestMeetingJourneyUuid' => $latestMeeting?->journey?->uuid,
            'latestMeetingPlaceLabel' => $latestMeeting?->place_label,
            'latestMeetingProposerName' => $latestMeeting?->proposedBy?->profile?->display_name
                ?? $latestMeeting?->proposedBy?->username,
        ];
    }

    public function countUnreadMessagesFor(User $user, Journey $journey): int
    {
        if (! $journey->canUseChat()) {
            return 0;
        }

        $lastReadAt = $journey->lastReadAtFor($user);
        $query = JourneyMessage::query()
            ->where('journey_id', $journey->id)
            ->where('sender_user_id', '!=', $user->id);

        if ($lastReadAt !== null) {
            $query->where('created_at', '>', $lastReadAt);
        }

        return $query->count();
    }

    private function touchLastReadAt(Journey $journey, User $user): void
    {
        if ($journey->isInitiator($user)) {
            $journey->initiator_last_read_at = now();
        } elseif ($journey->counterpart_user_id === $user->id) {
            $journey->counterpart_last_read_at = now();
        } else {
            return;
        }

        $journey->save();
    }

    public function proposeNextCycle(User $initiator, Journey $journey): Journey
    {
        DB::transaction(function () use ($initiator, $journey): void {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isInitiator($initiator) || ! $locked->canProposePostCycleOptions()) {
                throw new AuthorizationException('Only the original issuer can propose another discovery cycle after Cycle 1 completes.');
            }

            $hasOpenRound = JourneyRound::query()
                ->where('journey_id', $locked->id)
                ->whereNull('completed_at')
                ->exists();

            if ($hasOpenRound) {
                throw ValidationException::withMessages([
                    'cycle' => ['Finish the current reciprocal round before starting another cycle.'],
                ]);
            }

            $locked->next_cycle_proposed_by_user_id = $initiator->id;
            $locked->save();
        });

        return $journey->fresh(self::JOURNEY_RELATIONS);
    }

    public function acceptNextCycle(User $counterpart, Journey $journey): Journey
    {
        DB::transaction(function () use ($counterpart, $journey): void {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isInitiator($counterpart)) {
                throw new AuthorizationException('Waiting for your partner to accept the next discovery cycle.');
            }

            if (! $locked->canProposePostCycleOptions() || $locked->next_cycle_proposed_by_user_id === null) {
                throw ValidationException::withMessages([
                    'cycle' => ['No pending discovery cycle proposal to accept.'],
                ]);
            }

            $hasOpenRound = JourneyRound::query()
                ->where('journey_id', $locked->id)
                ->whereNull('completed_at')
                ->exists();

            if ($hasOpenRound) {
                throw ValidationException::withMessages([
                    'cycle' => ['A reciprocal round is already open.'],
                ]);
            }

            $nextCycleNumber = $locked->completed_cycles_count + 1;
            $locked->next_cycle_proposed_by_user_id = null;
            $locked->save();

            $this->stateEngine->transition(
                entity: $locked,
                to: JourneyStatus::ReciprocalRoundOpen,
                actor: $counterpart,
                reason: "Mutually agreed to start reciprocal cycle #{$nextCycleNumber}.",
                metadata: ['cycle_number' => $nextCycleNumber]
            );

            $roundOne = new JourneyRound;
            $roundOne->journey_id = $locked->id;
            $roundOne->cycle_number = $nextCycleNumber;
            $roundOne->round_number = 1;
            $roundOne->issuer_user_id = $locked->initiator_user_id;
            $roundOne->designated_seeker_user_id = $locked->counterpart_user_id;
            $roundOne->discovery_id = null;
            $roundOne->completed_at = null;
            $roundOne->save();
        });

        return $journey->fresh(self::JOURNEY_RELATIONS);
    }

    /**
     * @param  array{
     *     place_label: string,
     *     public_lat: float|string,
     *     public_lng: float|string,
     *     scheduled_for: string,
     *     note?: string|null
     * }  $validated
     */
    public function proposeMeeting(User $initiator, Journey $journey, array $validated): MeetingInvitation
    {
        /** @var MeetingInvitation $invitation */
        $invitation = DB::transaction(function () use ($initiator, $journey, $validated): MeetingInvitation {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isInitiator($initiator) || ! $locked->canProposePostCycleOptions()) {
                throw new AuthorizationException('Only the original issuer may propose a Find Me meeting after completing a reciprocal cycle.');
            }

            $hasPending = MeetingInvitation::query()
                ->where('journey_id', $locked->id)
                ->where('status', MeetingStatus::Proposed->value)
                ->exists();

            if ($hasPending) {
                throw ValidationException::withMessages([
                    'meeting' => ['A Find Me invitation is already pending a response.'],
                ]);
            }

            $invitation = new MeetingInvitation;
            $invitation->journey_id = $locked->id;
            $invitation->proposed_by_user_id = $initiator->id;
            $invitation->place_label = trim($validated['place_label']);
            $invitation->public_lat = (float) $validated['public_lat'];
            $invitation->public_lng = (float) $validated['public_lng'];
            $invitation->scheduled_for = Carbon::parse($validated['scheduled_for']);
            $invitation->note = isset($validated['note']) && trim($validated['note']) !== '' ? trim($validated['note']) : null;
            $invitation->status = MeetingStatus::Proposed;
            $invitation->save();

            return $invitation;
        });

        return $invitation;
    }

    public function respondToMeeting(User $actor, Journey $journey, MeetingInvitation $invitation, string $decision): MeetingInvitation
    {
        /** @var MeetingInvitation $updated */
        $updated = DB::transaction(function () use ($actor, $journey, $invitation, $decision): MeetingInvitation {
            /** @var Journey $lockedJourney */
            $lockedJourney = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedJourney->isTerminatedOrPaused()) {
                throw new AuthorizationException('Cannot respond to a meeting while the journey is paused or closed.');
            }

            /** @var MeetingInvitation $lockedInvitation */
            $lockedInvitation = MeetingInvitation::query()
                ->whereKey($invitation->id)
                ->where('journey_id', $lockedJourney->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvitation->status !== MeetingStatus::Proposed) {
                throw ValidationException::withMessages([
                    'meeting' => ['This Find Me invitation has already been resolved.'],
                ]);
            }

            $isProposer = $lockedInvitation->proposed_by_user_id === $actor->id;

            if ($decision === 'cancel') {
                if (! $isProposer) {
                    throw new AuthorizationException('Only the proposer can cancel a pending Find Me invitation.');
                }
                $lockedInvitation->status = MeetingStatus::Cancelled;
            } else {
                if ($isProposer) {
                    throw new AuthorizationException('Only the invited partner can accept or decline this Find Me invitation.');
                }
                $lockedInvitation->status = $decision === 'accept'
                    ? MeetingStatus::Accepted
                    : MeetingStatus::Declined;
            }

            $lockedInvitation->responded_at = now();
            $lockedInvitation->save();

            return $lockedInvitation;
        });

        return $updated;
    }

    public function pause(User $actor, Journey $journey): Journey
    {
        DB::transaction(function () use ($actor, $journey): void {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->stateEngine->transition(
                entity: $locked,
                to: JourneyStatus::Paused,
                actor: $actor,
                reason: 'Journey paused by participant.',
            );

            $locked->paused_by_user_id = $actor->id;
            $locked->save();
        });

        return $journey->fresh(self::JOURNEY_RELATIONS);
    }

    public function resume(User $actor, Journey $journey): Journey
    {
        DB::transaction(function () use ($actor, $journey): void {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasOpenRound = JourneyRound::query()
                ->where('journey_id', $locked->id)
                ->whereNull('completed_at')
                ->exists();

            $targetStatus = match (true) {
                $hasOpenRound => JourneyStatus::ReciprocalRoundOpen,
                $locked->hasMutualChatConsent() => JourneyStatus::ActiveConnected,
                default => JourneyStatus::MinimumCycleComplete,
            };

            $this->stateEngine->transition(
                entity: $locked,
                to: $targetStatus,
                actor: $actor,
                reason: 'Journey resumed by participant.',
            );

            $locked->paused_by_user_id = null;
            $locked->save();
        });

        return $journey->fresh(self::JOURNEY_RELATIONS);
    }

    public function close(User $actor, Journey $journey, ?string $reason = null): Journey
    {
        $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        DB::transaction(function () use ($actor, $journey, $cleanReason): void {
            /** @var Journey $locked */
            $locked = Journey::query()
                ->whereKey($journey->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->stateEngine->transition(
                entity: $locked,
                to: JourneyStatus::Closed,
                actor: $actor,
                reason: $cleanReason ?? 'Journey closed by participant.',
            );

            $locked->closed_by_user_id = $actor->id;
            $locked->close_reason = $cleanReason;
            $locked->next_cycle_proposed_by_user_id = null;
            $locked->save();

            // Cancel any pending Find Me proposals cleanly.
            MeetingInvitation::query()
                ->where('journey_id', $locked->id)
                ->where('status', MeetingStatus::Proposed->value)
                ->update([
                    'status' => MeetingStatus::Cancelled->value,
                    'responded_at' => now(),
                    'updated_at' => now(),
                ]);

            // Revoke active reciprocal coordinates by withdrawing open entries and cancelling unfinished reciprocal discoveries.
            $roundDiscoveryIds = JourneyRound::query()
                ->where('journey_id', $locked->id)
                ->whereNull('completed_at')
                ->whereNotNull('discovery_id')
                ->pluck('discovery_id');

            if ($roundDiscoveryIds->isNotEmpty()) {
                DiscoveryEntry::query()
                    ->whereIn('discovery_id', $roundDiscoveryIds)
                    ->where('status', DiscoveryEntryStatus::Enrolled->value)
                    ->update([
                        'status' => DiscoveryEntryStatus::Withdrawn->value,
                        'closed_at' => now(),
                        'updated_at' => now(),
                    ]);

                $openDiscoveries = Discovery::query()
                    ->whereIn('id', $roundDiscoveryIds)
                    ->whereIn('status', [
                        DiscoveryStatus::Draft->value,
                        DiscoveryStatus::PendingValidation->value,
                        DiscoveryStatus::ApprovedWaitingRelease->value,
                        DiscoveryStatus::OpenForDiscovery->value,
                    ])
                    ->get();

                foreach ($openDiscoveries as $openDiscovery) {
                    $this->stateEngine->transition(
                        entity: $openDiscovery,
                        to: DiscoveryStatus::Cancelled,
                        actor: $actor,
                        reason: 'Reciprocal discovery cancelled because the journey was closed.',
                    );
                }
            }
        });

        return $journey->fresh(self::JOURNEY_RELATIONS);
    }
}
