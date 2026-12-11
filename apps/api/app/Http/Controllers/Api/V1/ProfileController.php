<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CoarseRegion;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PublicProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    public function regions(): JsonResponse
    {
        return response()->json([
            'regions' => CoarseRegion::options(),
        ]);
    }

    public function show(Request $request, string $userUuid): JsonResponse
    {
        if (! Str::isUuid($userUuid)) {
            return response()->json(['message' => 'Profile not found.'], Response::HTTP_NOT_FOUND);
        }

        $subject = User::query()
            ->where('uuid', $userUuid)
            ->with(['profile', 'profilePhotos'])
            ->first();

        if ($subject === null || $subject->profile === null) {
            return response()->json(['message' => 'Profile not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $viewer */
        $viewer = $request->user();

        if (! Gate::forUser($viewer)->allows('viewPublic', $subject->profile)) {
            return response()->json(['message' => 'Profile not found.'], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'profile' => (new PublicProfileResource($subject))->resolve($request),
        ]);
    }
}
