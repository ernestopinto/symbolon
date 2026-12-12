<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ClaimStatus;
use App\Enums\DiscoveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectDiscoveryRequest;
use App\Http\Resources\Api\V1\AdminClaimResource;
use App\Http\Resources\Api\V1\AdminDiscoveryResource;
use App\Models\Discovery;
use App\Models\DiscoveryClaim;
use App\Models\User;
use App\Services\DiscoveryService;
use App\Services\SeekerDiscoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AdminModerationController extends Controller
{
    public function __construct(
        private readonly DiscoveryService $discoveryService,
        private readonly SeekerDiscoveryService $seekerService,
    ) {}

    public function pending(Request $request): JsonResponse
    {
        $pending = Discovery::query()
            ->where('status', DiscoveryStatus::PendingValidation->value)
            ->with(['object', 'issuer.profile', 'issuer.profilePhotos', 'evidences', 'transitions'])
            ->orderBy('updated_at')
            ->limit(50)
            ->get();

        return response()->json([
            'discoveries' => AdminDiscoveryResource::collection($pending)->resolve($request),
        ]);
    }

    public function approve(Request $request, string $discoveryUuid): JsonResponse
    {
        if (! Str::isUuid($discoveryUuid)) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        $discovery = Discovery::query()->where('uuid', $discoveryUuid)->first();

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $moderator */
        $moderator = $request->user();
        $updated = $this->discoveryService->approve($moderator, $discovery);

        return response()->json([
            'discovery' => (new AdminDiscoveryResource($updated))->resolve($request),
        ]);
    }

    public function reject(RejectDiscoveryRequest $request, string $discoveryUuid): JsonResponse
    {
        if (! Str::isUuid($discoveryUuid)) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        $discovery = Discovery::query()->where('uuid', $discoveryUuid)->first();

        if ($discovery === null) {
            return response()->json(['message' => 'Discovery not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $moderator */
        $moderator = $request->user();
        $validated = $request->validated();
        $updated = $this->discoveryService->reject($moderator, $discovery, $validated['reason']);

        return response()->json([
            'discovery' => (new AdminDiscoveryResource($updated))->resolve($request),
        ]);
    }

    public function pendingClaims(Request $request): JsonResponse
    {
        $claims = DiscoveryClaim::query()
            ->where('status', ClaimStatus::ManualReview->value)
            ->with([
                'discovery.object',
                'discovery.evidences',
                'discovery.issuer.profile',
                'discovery.issuer.profilePhotos',
                'seeker.profile',
                'seeker.profilePhotos',
                'evidence',
            ])
            ->orderBy('server_received_at')
            ->limit(50)
            ->get();

        return response()->json([
            'claims' => AdminClaimResource::collection($claims)->resolve($request),
        ]);
    }

    public function approveClaim(Request $request, string $claimUuid): JsonResponse
    {
        if (! Str::isUuid($claimUuid)) {
            return response()->json(['message' => 'Claim not found.'], Response::HTTP_NOT_FOUND);
        }

        $claim = DiscoveryClaim::query()->where('uuid', $claimUuid)->first();

        if ($claim === null) {
            return response()->json(['message' => 'Claim not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $moderator */
        $moderator = $request->user();
        $updated = $this->seekerService->approveManualReviewClaim($moderator, $claim);

        return response()->json([
            'claim' => (new AdminClaimResource($updated))->resolve($request),
        ]);
    }

    public function rejectClaim(RejectDiscoveryRequest $request, string $claimUuid): JsonResponse
    {
        if (! Str::isUuid($claimUuid)) {
            return response()->json(['message' => 'Claim not found.'], Response::HTTP_NOT_FOUND);
        }

        $claim = DiscoveryClaim::query()->where('uuid', $claimUuid)->first();

        if ($claim === null) {
            return response()->json(['message' => 'Claim not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $moderator */
        $moderator = $request->user();
        $validated = $request->validated();
        $updated = $this->seekerService->rejectManualReviewClaim($moderator, $claim, $validated['reason']);

        return response()->json([
            'claim' => (new AdminClaimResource($updated))->resolve($request),
        ]);
    }
}
