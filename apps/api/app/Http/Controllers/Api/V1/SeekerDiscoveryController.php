<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DiscoveryMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SubmitClaimRequest;
use App\Http\Resources\Api\V1\SeekerDiscoveryResource;
use App\Models\Discovery;
use App\Models\DiscoveryEntry;
use App\Models\User;
use App\Services\SeekerDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class SeekerDiscoveryController extends Controller
{
    public function __construct(
        private readonly SeekerDiscoveryService $seekerService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $entries = DiscoveryEntry::query()
            ->where('seeker_user_id', $user->id)
            ->whereHas('discovery', static fn ($q) => $q->where('mode', DiscoveryMode::Open->value))
            ->with([
                'discovery.object',
                'discovery.issuer.profile',
                'discovery.issuer.profilePhotos',
                'discovery.interpretation',
                'discovery.journeyRound.journey',
                'claims.evidence',
            ])
            ->latest('enrolled_at')
            ->limit(25)
            ->get();

        return response()->json([
            'searches' => SeekerDiscoveryResource::collection($entries)->resolve($request),
        ]);
    }

    public function enroll(Request $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if ($discovery->mode === DiscoveryMode::Reciprocal) {
            return response()->json(
                ['message' => 'Private reciprocal discoveries cannot be joined publicly.'],
                Response::HTTP_FORBIDDEN
            );
        }

        if (! Gate::forUser($user)->allows('enrollAsSeeker', $discovery)) {
            return response()->json(
                ['message' => 'You cannot join the search for your own object.'],
                Response::HTTP_FORBIDDEN
            );
        }

        $entry = $this->seekerService->enroll($user, $discovery);

        return response()->json([
            'search' => (new SeekerDiscoveryResource($entry))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function withdraw(Request $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();
        $entry = $this->seekerService->withdraw($user, $discovery);

        return response()->json([
            'search' => (new SeekerDiscoveryResource($entry))->resolve($request),
        ]);
    }

    public function createCaptureSession(Request $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('enrollAsSeeker', $discovery)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $session = $this->seekerService->createSeekerCaptureSession($user, $discovery);

        return response()->json([
            'captureSession' => [
                'uuid' => $session->uuid,
                'nonce' => $session->nonce,
                'expiresAt' => $session->expires_at->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }

    public function submitClaim(SubmitClaimRequest $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('enrollAsSeeker', $discovery)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $entry = $this->seekerService->submitClaim(
            $user,
            $discovery,
            $request->validated(),
            $request->file('photo')
        );

        return response()->json([
            'search' => (new SeekerDiscoveryResource($entry))->resolve($request),
        ]);
    }

    private function findDiscoveryOrNull(string $uuid): ?Discovery
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return Discovery::query()->where('uuid', $uuid)->first();
    }
}
