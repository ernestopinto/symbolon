<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DiscoveryMode;
use App\Enums\DiscoveryStatus;
use App\Enums\ObjectCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CancelDiscoveryRequest;
use App\Http\Requests\Api\V1\CreateDiscoveryRequest;
use App\Http\Requests\Api\V1\SubmitPlacementRequest;
use App\Http\Resources\Api\V1\DiscoverySummaryResource;
use App\Http\Resources\Api\V1\IssuerDiscoveryResource;
use App\Http\Resources\Api\V1\StateTransitionResource;
use App\Models\Discovery;
use App\Models\User;
use App\Services\DiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class DiscoveryController extends Controller
{
    public function __construct(
        private readonly DiscoveryService $discoveryService,
    ) {}

    public function categories(): JsonResponse
    {
        return response()->json([
            'categories' => ObjectCategory::options(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Discovery::query()
            ->where('mode', DiscoveryMode::Open->value)
            ->where('status', DiscoveryStatus::OpenForDiscovery->value)
            ->with(['object', 'entries', 'issuer.profile', 'issuer.profilePhotos'])
            ->latest('released_at')
            ->limit(50);

        $regionFilter = $request->query('coarse_region');

        if (is_string($regionFilter) && trim($regionFilter) !== '') {
            $clean = trim($regionFilter);
            $query->where(static function ($regionQuery) use ($clean): void {
                $regionQuery
                    ->where('coarse_region_code', strtoupper($clean))
                    ->orWhere('coarse_region_label', $clean);
            });
        }

        return response()->json([
            'discoveries' => DiscoverySummaryResource::collection($query->get())->resolve($request),
        ]);
    }

    public function myDiscoveries(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $discoveries = Discovery::query()
            ->where('issuer_user_id', $user->id)
            ->where('mode', DiscoveryMode::Open->value)
            ->with([
                'object',
                'evidences',
                'transitions',
                'interpretation',
                'claims.seeker.profile',
                'claims.seeker.profilePhotos',
                'journeyRound.journey',
            ])
            ->latest('id')
            ->limit(25)
            ->get();

        return response()->json([
            'discoveries' => IssuerDiscoveryResource::collection($discoveries)->resolve($request),
        ]);
    }

    public function store(CreateDiscoveryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $discovery = $this->discoveryService->createDraft($user, $request->validated());

        return response()->json([
            'discovery' => (new IssuerDiscoveryResource($discovery))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function createCaptureSession(Request $request, string $discoveryUuid): JsonResponse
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

        $session = $this->discoveryService->createCaptureSession($user, $discovery);

        return response()->json([
            'captureSession' => [
                'uuid' => $session->uuid,
                'nonce' => $session->nonce,
                'expiresAt' => $session->expires_at->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }

    public function submitPlacement(SubmitPlacementRequest $request, string $discoveryUuid): JsonResponse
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

        $updated = $this->discoveryService->submitPlacement(
            $user,
            $discovery,
            $request->validated(),
            $request->file('photo')
        );

        return response()->json([
            'discovery' => (new IssuerDiscoveryResource($updated))->resolve($request),
        ]);
    }

    public function cancel(CancelDiscoveryRequest $request, string $discoveryUuid): JsonResponse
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
        $updated = $this->discoveryService->cancel($user, $discovery, $validated['reason'] ?? null);

        return response()->json([
            'discovery' => (new IssuerDiscoveryResource($updated))->resolve($request),
        ]);
    }

    public function transitions(Request $request, string $discoveryUuid): JsonResponse
    {
        $discovery = $this->findDiscoveryOrNull($discoveryUuid);

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('viewTransitions', $discovery)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $discovery->load('transitions');

        return response()->json([
            'transitions' => StateTransitionResource::collection($discovery->transitions)->resolve($request),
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
