<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Requests\Api\V1\UploadProfilePhotoRequest;
use App\Http\Resources\Api\V1\AuthenticatedUserResource;
use App\Http\Resources\Api\V1\ProfilePhotoResource;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\UserProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class MeProfileController extends Controller
{
    public function __construct(
        private readonly UserProfileService $profileService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['profile', 'profilePhotos']);

        return response()->json([
            'user' => (new AuthenticatedUserResource($user))->resolve($request),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->profile()->firstOrFail();

        Gate::forUser($user)->authorize('update', $profile);

        $this->profileService->updateProfile($user, $request->validated());
        $user->refresh()->load(['profile', 'profilePhotos']);

        return response()->json([
            'user' => (new AuthenticatedUserResource($user))->resolve($request),
        ]);
    }

    public function storePhoto(UploadProfilePhotoRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $photo = $this->profileService->uploadPhoto($user, $request->file('photo'));

        return response()->json([
            'photo' => (new ProfilePhotoResource($photo))->resolve($request),
        ], Response::HTTP_CREATED);
    }

    public function destroyPhoto(Request $request, string $photoUuid): JsonResponse
    {
        if (! Str::isUuid($photoUuid)) {
            return response()->json(['message' => 'Photo not found.'], Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $request->user();
        $photo = UserProfilePhoto::query()->where('uuid', $photoUuid)->first();

        if ($photo === null) {
            return response()->json(['message' => 'Photo not found.'], Response::HTTP_NOT_FOUND);
        }

        if (! Gate::forUser($user)->allows('delete', $photo)) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $this->profileService->deletePhoto($photo);

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
