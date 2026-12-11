<?php

namespace App\Services;

use App\Enums\CoarseRegion;
use App\Enums\ModerationStatus;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\UserProfilePhoto;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class UserProfileService
{
    /**
     * @var array<string, string>
     */
    private const ALLOWED_MIME_TO_EXTENSION = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param  array{
     *     display_name: string,
     *     bio?: string|null,
     *     interests?: list<string>,
     *     coarse_region_code: string
     * }  $validated
     */
    public function updateProfile(User $user, array $validated): UserProfile
    {
        $region = CoarseRegion::from($validated['coarse_region_code']);
        $displayName = trim($validated['display_name']);

        $interests = array_values(array_unique(array_filter(
            array_map(static fn (string $tag): string => trim($tag), $validated['interests'] ?? []),
            static fn (string $tag): bool => $tag !== ''
        )));

        /** @var UserProfile $profile */
        $profile = DB::transaction(function () use ($user, $displayName, $validated, $interests, $region): UserProfile {
            /** @var UserProfile $profile */
            $profile = $user->profile()->firstOrFail();

            $profile->fill([
                'display_name' => $displayName,
                'bio' => isset($validated['bio']) && trim($validated['bio']) !== '' ? trim($validated['bio']) : null,
                'interests' => $interests,
                'coarse_region_code' => $region->value,
                'coarse_region_label' => $region->label(),
            ]);
            $profile->save();

            $user->name = $displayName;
            $user->save();

            return $profile;
        });

        return $profile->fresh();
    }

    public function uploadPhoto(User $user, UploadedFile $file): UserProfilePhoto
    {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'photo' => ['The uploaded file could not be processed.'],
            ]);
        }

        $detectedMime = $this->detectMagicMime($realPath);

        if (! isset(self::ALLOWED_MIME_TO_EXTENSION[$detectedMime])) {
            throw ValidationException::withMessages([
                'photo' => ['Only valid JPEG, PNG, or WebP images are allowed.'],
            ]);
        }

        $sanitizedBytes = $this->reencodeAndStripMetadata($realPath, $detectedMime);
        $maxBytes = (int) config('symbolon.max_photo_bytes', 5 * 1024 * 1024);

        if (strlen($sanitizedBytes) > $maxBytes) {
            throw ValidationException::withMessages([
                'photo' => ['The processed image exceeds the maximum allowed size.'],
            ]);
        }

        $disk = (string) config('symbolon.profile_photos_disk', 'local');
        $extension = self::ALLOWED_MIME_TO_EXTENSION[$detectedMime];
        $photoUuid = (string) Str::uuid();
        $storagePath = sprintf('profile-photos/%s/%s.%s', $user->uuid, $photoUuid, $extension);
        $maxPhotos = (int) config('symbolon.max_profile_photos', 3);

        $written = false;

        try {
            return DB::transaction(function () use (
                $user,
                $disk,
                $storagePath,
                $photoUuid,
                $detectedMime,
                $sanitizedBytes,
                $maxPhotos,
                &$written
            ): UserProfilePhoto {
                $existingPositions = UserProfilePhoto::query()
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->pluck('position')
                    ->all();

                if (count($existingPositions) >= $maxPhotos) {
                    throw ValidationException::withMessages([
                        'photo' => ["You can upload at most {$maxPhotos} profile photos."],
                    ]);
                }

                $nextPosition = $this->firstAvailablePosition($existingPositions, $maxPhotos);

                $stored = Storage::disk($disk)->put($storagePath, $sanitizedBytes);

                if (! $stored) {
                    throw new \RuntimeException('Failed to store profile photo.');
                }
                $written = true;

                $photo = new UserProfilePhoto([
                    'position' => $nextPosition,
                    'storage_disk' => $disk,
                    'storage_path' => $storagePath,
                    'mime_type' => $detectedMime,
                    'size_bytes' => strlen($sanitizedBytes),
                ]);
                $photo->uuid = $photoUuid;
                $photo->user_id = $user->id;
                $photo->moderation_status = ModerationStatus::Approved;
                $photo->save();

                return $photo;
            });
        } catch (Throwable $exception) {
            if ($written) {
                Storage::disk($disk)->delete($storagePath);
            }

            throw $exception;
        }
    }

    public function deletePhoto(UserProfilePhoto $photo): void
    {
        $disk = $photo->storage_disk;
        $path = $photo->storage_path;

        DB::transaction(static function () use ($photo): void {
            $photo->delete();
        });

        Storage::disk($disk)->delete($path);
    }

    private function detectMagicMime(string $realPath): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($realPath);

        return is_string($mime) ? $mime : '';
    }

    /**
     * Re-encoding via PHP GD verifies raster image integrity and strips all EXIF/GPS metadata.
     */
    private function reencodeAndStripMetadata(string $realPath, string $mime): string
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => @imagecreatefromwebp($realPath),
            default => false,
        };

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages([
                'photo' => ['The uploaded file is not a valid raster image.'],
            ]);
        }

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagepalettetotruecolor($image);
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }

        ob_start();
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => imagepng($image, null, 6),
            'image/webp' => imagewebp($image, null, 85),
            default => false,
        };
        $binary = ob_get_clean();
        imagedestroy($image);

        if (! $ok || ! is_string($binary) || $binary === '') {
            throw ValidationException::withMessages([
                'photo' => ['Unable to sanitize the uploaded image.'],
            ]);
        }

        return $binary;
    }

    /**
     * @param  list<int>  $existingPositions
     */
    private function firstAvailablePosition(array $existingPositions, int $maxPhotos): int
    {
        for ($position = 1; $position <= $maxPhotos; $position++) {
            if (! in_array($position, $existingPositions, true)) {
                return $position;
            }
        }

        throw ValidationException::withMessages([
            'photo' => ["You can upload at most {$maxPhotos} profile photos."],
        ]);
    }
}
