<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserProfilePhoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PhotoStreamController extends Controller
{
    public function show(string $photoUuid): StreamedResponse|Response
    {
        if (! Str::isUuid($photoUuid)) {
            return response()->json(['message' => 'Photo not found.'], Response::HTTP_NOT_FOUND);
        }

        $photo = UserProfilePhoto::query()
            ->with('user')
            ->where('uuid', $photoUuid)
            ->first();

        if ($photo === null || $photo->user === null || $photo->user->isSuspended()) {
            return response()->json(['message' => 'Photo not found.'], Response::HTTP_NOT_FOUND);
        }

        $disk = Storage::disk($photo->storage_disk);

        if (! $disk->exists($photo->storage_path)) {
            return response()->json(['message' => 'Photo not found.'], Response::HTTP_NOT_FOUND);
        }

        return $disk->response($photo->storage_path, null, [
            'Content-Type' => $photo->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=1800',
        ]);
    }
}
