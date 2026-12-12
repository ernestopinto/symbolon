<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DiscoveryEvidence;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceStreamController extends Controller
{
    public function show(string $evidenceUuid): StreamedResponse|Response
    {
        if (! Str::isUuid($evidenceUuid)) {
            return response()->json(['message' => 'Evidence not found.'], Response::HTTP_NOT_FOUND);
        }

        $evidence = DiscoveryEvidence::query()->where('uuid', $evidenceUuid)->first();

        if ($evidence === null) {
            return response()->json(['message' => 'Evidence not found.'], Response::HTTP_NOT_FOUND);
        }

        $disk = Storage::disk($evidence->storage_disk);

        if (! $disk->exists($evidence->storage_path)) {
            return response()->json(['message' => 'Evidence not found.'], Response::HTTP_NOT_FOUND);
        }

        return $disk->response($evidence->storage_path, null, [
            'Content-Type' => $evidence->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
