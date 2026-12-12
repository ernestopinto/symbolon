<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CloseJourneyRequest;
use App\Http\Requests\Api\V1\CreateReciprocalDiscoveryRequest;
use App\Http\Requests\Api\V1\DiscoveryDecisionRequest;
use App\Http\Requests\Api\V1\ProposeMeetingRequest;
use App\Http\Requests\Api\V1\RespondMeetingRequest;
use App\Http\Requests\Api\V1\SendJourneyMessageRequest;
use App\Http\Requests\Api\V1\SubmitInterpretationRequest;
use App\Http\Resources\Api\V1\IssuerDiscoveryResource;
use App\Http\Resources\Api\V1\JourneyMessageResource;
use App\Http\Resources\Api\V1\JourneyResource;
use App\Http\Resources\Api\V1\MeetingInvitationResource;
use App\Models\Discovery;
use App\Models\Journey;
use App\Models\MeetingInvitation;
use App\Models\User;
use App\Services\JourneyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class JourneyController extends Controller
{
    public function __construct(
        private readonly JourneyService $journeyService,
    ) {}

    public function submitInterpretation(SubmitInterpretationRequest $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);
        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $interpretation = $this->journeyService->submitInterpretation($user, $discovery, $validated['response_text']);

        return response()->json([
            'interpretation' => [
                'uuid' => $interpretation->uuid,
                'responseText' => $interpretation->response_text,
                'submittedAt' => $interpretation->submitted_at->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }

    public function decideDiscovery(DiscoveryDecisionRequest $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);
        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('manageAsIssuer', $discovery)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validated();
        $result = $this->journeyService->decideDiscovery($user, $discovery, $validated['decision']);

        return response()->json([
            'discovery' => (new IssuerDiscoveryResource($result['discovery']))->resolve($request),
            'journey' => $result['journey'] !== null
                ? (new JourneyResource($result['journey']))->resolve($request)
                : null,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $journeys = Journey::query()
            ->where(static function ($q) use ($user): void {
                $q->where('initiator_user_id', $user->id)
                    ->orWhere('counterpart_user_id', $user->id);
            })
            ->with(JourneyService::JOURNEY_RELATIONS)
            ->latest('updated_at')
            ->limit(25)
            ->get();

        return response()->json([
            'journeys' => JourneyResource::collection($journeys)->resolve($request),
        ]);
    }

    public function unreadSummary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->journeyService->getUnreadSummary($user)
        );
    }

    public function show(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $journey->load(JourneyService::JOURNEY_RELATIONS);

        return response()->json([
            'journey' => (new JourneyResource($journey))->resolve($request),
        ]);
    }

    public function createReciprocalDiscovery(CreateReciprocalDiscoveryRequest $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $created = $this->journeyService->createReciprocalDiscovery($user, $journey, $request->validated());

        return response()->json([
            'journey' => (new JourneyResource($created['journey']))->resolve($request),
            'discovery' => (new IssuerDiscoveryResource($created['discovery']))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function consentChat(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->journeyService->consentToChat($user, $journey);

        return response()->json([
            'journey' => (new JourneyResource($updated))->resolve($request),
        ]);
    }

    public function messages(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('useChat', $journey)) {
            return response()->json(
                ['message' => 'Chat requires a completed reciprocal cycle and mutual opt-in consent.'],
                Response::HTTP_FORBIDDEN
            );
        }

        $messages = $journey->messages()
            ->with('sender.profile')
            ->limit(100)
            ->get();

        $this->journeyService->markMessagesRead($user, $journey);

        return response()->json([
            'messages' => JourneyMessageResource::collection($messages)->resolve($request),
        ]);
    }

    public function sendMessage(SendJourneyMessageRequest $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('useChat', $journey)) {
            return response()->json(
                ['message' => 'Chat requires a completed reciprocal cycle and mutual opt-in consent.'],
                Response::HTTP_FORBIDDEN
            );
        }

        $validated = $request->validated();
        $message = $this->journeyService->sendMessage($user, $journey, $validated['body']);

        return response()->json([
            'message' => (new JourneyMessageResource($message))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function proposeNextCycle(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('proposePostCycle', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->journeyService->proposeNextCycle($user, $journey);

        return response()->json([
            'journey' => (new JourneyResource($updated))->resolve($request),
        ]);
    }

    public function acceptNextCycle(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->journeyService->acceptNextCycle($user, $journey);

        return response()->json([
            'journey' => (new JourneyResource($updated))->resolve($request),
        ]);
    }

    public function proposeMeeting(ProposeMeetingRequest $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('proposePostCycle', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $invitation = $this->journeyService->proposeMeeting($user, $journey, $request->validated());

        return response()->json([
            'meeting' => (new MeetingInvitationResource($invitation))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function respondMeeting(RespondMeetingRequest $request, string $journeyUuid, string $meetingUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        if (! Str::isUuid($meetingUuid)) {
            return response()->json(['message' => 'Meeting invitation not found.'], Response::HTTP_NOT_FOUND);
        }

        $invitation = MeetingInvitation::query()
            ->where('uuid', $meetingUuid)
            ->where('journey_id', $journey->id)
            ->first();

        if ($invitation === null) {
            return response()->json(['message' => 'Meeting invitation not found.'], Response::HTTP_NOT_FOUND);
        }

        $validated = $request->validated();
        $updated = $this->journeyService->respondToMeeting($user, $journey, $invitation, $validated['decision']);

        return response()->json([
            'meeting' => (new MeetingInvitationResource($updated))->resolve($request),
        ]);
    }

    public function pause(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->journeyService->pause($user, $journey);

        return response()->json([
            'journey' => (new JourneyResource($updated))->resolve($request),
        ]);
    }

    public function resume(Request $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $updated = $this->journeyService->resume($user, $journey);

        return response()->json([
            'journey' => (new JourneyResource($updated))->resolve($request),
        ]);
    }

    public function close(CloseJourneyRequest $request, string $journeyUuid): JsonResponse
    {
        $journey = $this->findJourneyOrNull($journeyUuid);
        if ($journey === null) {
            return response()->json(['message' => 'Journey not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('participate', $journey)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validated();
        $updated = $this->journeyService->close($user, $journey, $validated['reason'] ?? null);

        return response()->json([
            'journey' => (new JourneyResource($updated))->resolve($request),
        ]);
    }

    private function findDiscoveryOrNull(string $uuid): ?Discovery
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return Discovery::query()->where('uuid', $uuid)->first();
    }

    private function findJourneyOrNull(string $uuid): ?Journey
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return Journey::query()->where('uuid', $uuid)->first();
    }
}
