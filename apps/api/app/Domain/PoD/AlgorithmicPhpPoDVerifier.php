<?php

namespace App\Domain\PoD;

use App\Enums\EvidenceRole;
use App\Models\Discovery;
use App\Models\DiscoveryEvidence;
use App\Services\ImageSanitizerService;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Two-level Proof-of-Discovery evaluator (Level 1: GPS interval + Level 2: multi-signal image evaluation).
 *
 * Runs natively on PHP GD with zero external runtime dependencies for the POC, while keeping
 * ProofOfDiscoveryVerifierInterface swappable for a Python/OpenCV/ONNX service on DigitalOcean later.
 */
class AlgorithmicPhpPoDVerifier implements ProofOfDiscoveryVerifierInterface
{
    private const GRID_SIZE = 96;

    public function __construct(
        private readonly ImageSanitizerService $imageSanitizer,
    ) {}

    public function verify(Discovery $discovery, DiscoveryEvidence $seekerEvidence): PoDDecision
    {
        $issuerEvidence = DiscoveryEvidence::query()
            ->where('discovery_id', $discovery->id)
            ->where('role', EvidenceRole::IssuerPlacement->value)
            ->latest('id')
            ->first();

        if ($issuerEvidence === null) {
            return new PoDDecision(
                outcome: PoDOutcome::ManualReview,
                reason: 'Reference placement photograph is unavailable; queued for manual review.',
                metadata: ['verifier' => 'algorithmic_php', 'gate' => 'missing_reference']
            );
        }

        // Level 1 — Geospatial interval gate.
        $maxDistance = (float) config('symbolon.gps_tolerance_meters', 75);
        $maxAccuracy = (float) config('symbolon.max_gps_accuracy_meters', 150);

        if ($seekerEvidence->gps_accuracy_meters > $maxAccuracy) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: "GPS signal was too imprecise (±{$seekerEvidence->gps_accuracy_meters}m). Step into clearer sky view and try again.",
                metadata: [
                    'verifier' => 'algorithmic_php',
                    'gate' => 'gps_accuracy',
                    'gps_accuracy_meters' => $seekerEvidence->gps_accuracy_meters,
                ]
            );
        }

        if ($seekerEvidence->distance_to_spot_meters > $maxDistance) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: "Capture location ({$seekerEvidence->distance_to_spot_meters}m from pickup pin) is outside the {$maxDistance}m zone.",
                metadata: [
                    'verifier' => 'algorithmic_php',
                    'gate' => 'gps_distance',
                    'distance_to_pin_meters' => $seekerEvidence->distance_to_spot_meters,
                ]
            );
        }

        // Gate 2 — Anti-replay hash & perceptual hash check.
        $dhashDistance = ($issuerEvidence->perceptual_hash && $seekerEvidence->perceptual_hash)
            ? $this->imageSanitizer->hammingDistance($issuerEvidence->perceptual_hash, $seekerEvidence->perceptual_hash)
            : null;

        if ((bool) config('symbolon.pod_reject_exact_replay', true)) {
            $isExactHashReplay = $issuerEvidence->sha256_hash !== null
                && $seekerEvidence->sha256_hash !== null
                && hash_equals($issuerEvidence->sha256_hash, $seekerEvidence->sha256_hash);

            $isPriorClaimReplay = $seekerEvidence->sha256_hash !== null
                && DiscoveryEvidence::query()
                    ->where('discovery_id', $discovery->id)
                    ->where('id', '!=', $seekerEvidence->id)
                    ->where('sha256_hash', $seekerEvidence->sha256_hash)
                    ->exists();

            $isNearIdenticalCopy = $dhashDistance !== null && $dhashDistance <= 2;

            if ($isExactHashReplay || $isPriorClaimReplay || $isNearIdenticalCopy) {
                return new PoDDecision(
                    outcome: PoDOutcome::Reject,
                    reason: 'This photograph appears to be an exact or near-identical copy of an existing image. Please capture a fresh photo at the spot.',
                    metadata: [
                        'verifier' => 'algorithmic_php',
                        'gate' => 'anti_replay',
                        'dhash_distance' => $dhashDistance,
                    ]
                );
            }
        }

        $issuerImage = $this->loadGdImage($issuerEvidence);
        $seekerImage = $this->loadGdImage($seekerEvidence);

        if (! $issuerImage instanceof GdImage || ! $seekerImage instanceof GdImage) {
            if ($issuerImage instanceof GdImage) {
                imagedestroy($issuerImage);
            }
            if ($seekerImage instanceof GdImage) {
                imagedestroy($seekerImage);
            }

            return new PoDDecision(
                outcome: PoDOutcome::ManualReview,
                reason: 'Unable to decode photographs for automated comparison; queued for manual review.',
                metadata: ['verifier' => 'algorithmic_php', 'gate' => 'decode_failed']
            );
        }

        try {
            return $this->evaluateImages($issuerImage, $seekerImage, $seekerEvidence, $dhashDistance);
        } finally {
            imagedestroy($issuerImage);
            imagedestroy($seekerImage);
        }
    }

    private function evaluateImages(
        GdImage $issuerImage,
        GdImage $seekerImage,
        DiscoveryEvidence $seekerEvidence,
        ?int $dhashDistance,
    ): PoDDecision {
        // Gate 3 — Image quality (resolution, exposure, contrast, blur).
        $minDim = (int) config('symbolon.pod_min_image_dimension', 240);
        if (min(imagesx($seekerImage), imagesy($seekerImage)) < $minDim) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: 'The photo resolution is too small to verify. Please capture a full-size photo.',
                metadata: ['verifier' => 'algorithmic_php', 'gate' => 'resolution']
            );
        }

        $seekerGrid = $this->sampleRgbGrid($seekerImage, self::GRID_SIZE);
        $quality = $this->measureQuality($seekerGrid);

        if ($quality['mean_luminance'] < 20.0 || $quality['mean_luminance'] > 242.0 || $quality['std_luminance'] < 7.5) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: 'The photo is too dark, washed out, or lacks detail. Please retake in clearer light.',
                metadata: [
                    'verifier' => 'algorithmic_php',
                    'gate' => 'exposure',
                    'mean_luminance' => round($quality['mean_luminance'], 1),
                    'std_luminance' => round($quality['std_luminance'], 1),
                ]
            );
        }

        $minBlur = (float) config('symbolon.pod_min_blur_variance', 18.0);
        if ($quality['blur_variance'] < $minBlur) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: 'The photo appears blurry. Hold steady, focus on the object, and capture again.',
                metadata: [
                    'verifier' => 'algorithmic_php',
                    'gate' => 'blur',
                    'blur_variance' => round($quality['blur_variance'], 1),
                ]
            );
        }

        $issuerGrid = $this->sampleRgbGrid($issuerImage, self::GRID_SIZE);

        // Signal A — Center-weighted object appearance similarity (45% weight).
        $margin = (int) round(self::GRID_SIZE * 0.18);
        $centerSize = self::GRID_SIZE - (2 * $margin);

        $centerColorSim = $this->hsvHistogramIntersection($issuerGrid, $seekerGrid, $margin, $margin, $centerSize, $centerSize);
        $centerHogSim = $this->edgeOrientationSimilarity($issuerGrid, $seekerGrid, $margin, $margin, $centerSize, $centerSize);
        $objectScore = round((0.55 * $centerColorSim + 0.45 * $centerHogSim) * 100.0, 2);

        // Signal B — Scene / surroundings consistency (20% weight).
        $fullColorSim = $this->hsvHistogramIntersection($issuerGrid, $seekerGrid, 0, 0, self::GRID_SIZE, self::GRID_SIZE);
        $spatialSim = $this->coarseSpatialSimilarity($issuerGrid, $seekerGrid);
        $sceneScore = round((0.60 * $fullColorSim + 0.40 * $spatialSim) * 100.0, 2);

        // Signal C — Geospatial score (20% weight).
        $maxDistance = max(1.0, (float) config('symbolon.gps_tolerance_meters', 75));
        $maxAccuracy = max(1.0, (float) config('symbolon.max_gps_accuracy_meters', 150));
        $distRatio = max(0.0, 1.0 - ($seekerEvidence->distance_to_spot_meters / $maxDistance));
        $accRatio = max(0.0, 1.0 - ($seekerEvidence->gps_accuracy_meters / $maxAccuracy));
        $gpsScore = round((65.0 + 35.0 * (0.7 * $distRatio + 0.3 * $accRatio)), 2);

        // Signal D — Capture integrity & quality score (15% weight).
        $sharpnessBonus = min(1.0, $quality['blur_variance'] / 120.0);
        $nonceScore = $seekerEvidence->capture_session_id !== null ? 75.0 : 0.0;
        $integrityScore = round($nonceScore + 25.0 * $sharpnessBonus, 2);

        $totalScore = round(
            0.45 * $objectScore +
            0.20 * $sceneScore +
            0.20 * $gpsScore +
            0.15 * $integrityScore,
            2
        );

        $approveThreshold = (float) config('symbolon.pod_approve_threshold', 72.0);
        $retryThreshold = (float) config('symbolon.pod_retry_threshold', 50.0);

        $metadata = [
            'verifier' => 'algorithmic_php',
            'total_score' => $totalScore,
            'object_score' => $objectScore,
            'scene_score' => $sceneScore,
            'gps_score' => $gpsScore,
            'integrity_score' => $integrityScore,
            'center_color_similarity' => round($centerColorSim * 100.0, 1),
            'center_edge_similarity' => round($centerHogSim * 100.0, 1),
            'blur_variance' => round($quality['blur_variance'], 1),
            'dhash_distance' => $dhashDistance,
            'distance_to_pin_meters' => $seekerEvidence->distance_to_spot_meters,
            'gps_accuracy_meters' => $seekerEvidence->gps_accuracy_meters,
        ];

        // Visual floor ensures high GPS/integrity alone can never approve an unrelated image.
        if ($totalScore >= $approveThreshold && $objectScore >= 52.0 && $sceneScore >= 45.0) {
            return new PoDDecision(
                outcome: PoDOutcome::Approve,
                reason: 'Location and visual discovery checks passed.',
                metadata: $metadata
            );
        }

        if ($totalScore >= $retryThreshold && $objectScore >= 38.0) {
            return new PoDDecision(
                outcome: PoDOutcome::NeedsRetry,
                reason: 'We could not clearly confirm the object from this photo. Try moving closer, centering the object, and capturing from a clear angle.',
                metadata: $metadata
            );
        }

        return new PoDDecision(
            outcome: PoDOutcome::ManualReview,
            reason: 'Visual match was uncertain; your proof has been queued for quick manual review.',
            metadata: $metadata
        );
    }

    private function loadGdImage(DiscoveryEvidence $evidence): GdImage|false
    {
        $disk = Storage::disk($evidence->storage_disk);
        if (! $disk->exists($evidence->storage_path)) {
            return false;
        }

        $bytes = $disk->get($evidence->storage_path);
        if (! is_string($bytes) || $bytes === '') {
            return false;
        }

        return @imagecreatefromstring($bytes);
    }

    /**
     * @return list<list<array{r: int, g: int, b: int, lum: float}>>
     */
    private function sampleRgbGrid(GdImage $source, int $size): array
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $size, $size, imagesx($source), imagesy($source));

        $grid = [];
        for ($y = 0; $y < $size; $y++) {
            $row = [];
            for ($x = 0; $x < $size; $x++) {
                $rgb = imagecolorat($canvas, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $row[] = [
                    'r' => $r,
                    'g' => $g,
                    'b' => $b,
                    'lum' => 0.299 * $r + 0.587 * $g + 0.114 * $b,
                ];
            }
            $grid[] = $row;
        }
        imagedestroy($canvas);

        return $grid;
    }

    /**
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $grid
     * @return array{mean_luminance: float, std_luminance: float, blur_variance: float}
     */
    private function measureQuality(array $grid): array
    {
        $size = count($grid);
        $lumSum = 0.0;
        $lumSqSum = 0.0;
        $count = $size * $size;

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $l = $grid[$y][$x]['lum'];
                $lumSum += $l;
                $lumSqSum += $l * $l;
            }
        }

        $meanLum = $lumSum / max(1, $count);
        $stdLum = sqrt(max(0.0, ($lumSqSum / max(1, $count)) - ($meanLum * $meanLum)));

        // Discrete 2D Laplacian variance across interior pixels.
        $lapSum = 0.0;
        $lapSqSum = 0.0;
        $lapCount = 0;

        for ($y = 1; $y < $size - 1; $y++) {
            for ($x = 1; $x < $size - 1; $x++) {
                $lap = 4.0 * $grid[$y][$x]['lum']
                    - $grid[$y - 1][$x]['lum']
                    - $grid[$y + 1][$x]['lum']
                    - $grid[$y][$x - 1]['lum']
                    - $grid[$y][$x + 1]['lum'];
                $lapSum += $lap;
                $lapSqSum += $lap * $lap;
                $lapCount++;
            }
        }

        $lapMean = $lapSum / max(1, $lapCount);
        $blurVariance = max(0.0, ($lapSqSum / max(1, $lapCount)) - ($lapMean * $lapMean));

        return [
            'mean_luminance' => $meanLum,
            'std_luminance' => $stdLum,
            'blur_variance' => $blurVariance,
        ];
    }

    /**
     * HSV + achromatic histogram intersection (handles white/black/gray objects cleanly).
     *
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $gridA
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $gridB
     */
    private function hsvHistogramIntersection(
        array $gridA,
        array $gridB,
        int $startX,
        int $startY,
        int $width,
        int $height,
    ): float {
        $histA = $this->buildColorHistogram($gridA, $startX, $startY, $width, $height);
        $histB = $this->buildColorHistogram($gridB, $startX, $startY, $width, $height);

        $intersection = 0.0;
        $bins = count($histA);
        for ($i = 0; $i < $bins; $i++) {
            $intersection += min($histA[$i], $histB[$i]);
        }

        return min(1.0, max(0.0, $intersection));
    }

    /**
     * 56-bin normalized histogram: 48 chromatic (12 hue × 2 sat × 2 val) + 8 achromatic luminance bins.
     *
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $grid
     * @return list<float>
     */
    private function buildColorHistogram(array $grid, int $startX, int $startY, int $width, int $height): array
    {
        $hist = array_fill(0, 56, 0.0);
        $total = 0;

        for ($y = $startY; $y < $startY + $height; $y++) {
            for ($x = $startX; $x < $startX + $width; $x++) {
                $px = $grid[$y][$x];
                $r = $px['r'] / 255.0;
                $g = $px['g'] / 255.0;
                $b = $px['b'] / 255.0;

                $max = max($r, $g, $b);
                $min = min($r, $g, $b);
                $delta = $max - $min;
                $sat = $max > 0.0 ? $delta / $max : 0.0;

                if ($sat < 0.14 || $max < 0.12) {
                    $grayBin = min(7, (int) floor(($px['lum'] / 256.0) * 8));
                    $hist[48 + $grayBin] += 1.0;
                } else {
                    if ($delta === 0.0) {
                        $hue = 0.0;
                    } elseif ($max === $r) {
                        $hue = fmod((($g - $b) / $delta) + 6.0, 6.0) * 60.0;
                    } elseif ($max === $g) {
                        $hue = ((($b - $r) / $delta) + 2.0) * 60.0;
                    } else {
                        $hue = ((($r - $g) / $delta) + 4.0) * 60.0;
                    }

                    $hBin = min(11, (int) floor($hue / 30.0));
                    $sBin = $sat >= 0.45 ? 1 : 0;
                    $vBin = $max >= 0.55 ? 1 : 0;
                    $hist[$hBin * 4 + $sBin * 2 + $vBin] += 1.0;
                }

                $total++;
            }
        }

        if ($total > 0) {
            for ($i = 0; $i < 56; $i++) {
                $hist[$i] /= $total;
            }
        }

        return $hist;
    }

    /**
     * 8-bin Sobel edge-orientation histogram cosine similarity (invariant to mild lighting/shifts).
     *
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $gridA
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $gridB
     */
    private function edgeOrientationSimilarity(
        array $gridA,
        array $gridB,
        int $startX,
        int $startY,
        int $width,
        int $height,
    ): float {
        $hogA = $this->buildHogDescriptor($gridA, $startX, $startY, $width, $height);
        $hogB = $this->buildHogDescriptor($gridB, $startX, $startY, $width, $height);

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $count = count($hogA);

        for ($i = 0; $i < $count; $i++) {
            $dot += $hogA[$i] * $hogB[$i];
            $normA += $hogA[$i] * $hogA[$i];
            $normB += $hogB[$i] * $hogB[$i];
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return min(1.0, max(0.0, $dot / (sqrt($normA) * sqrt($normB))));
    }

    /**
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $grid
     * @return list<float>
     */
    private function buildHogDescriptor(array $grid, int $startX, int $startY, int $width, int $height): array
    {
        // 2x2 spatial cells × 8 orientation bins = 32-dim shape/texture vector.
        $descriptor = array_fill(0, 32, 0.0);
        $maxY = min(count($grid) - 2, $startY + $height - 1);
        $maxX = min(count($grid[0]) - 2, $startX + $width - 1);
        $minY = max(1, $startY);
        $minX = max(1, $startX);
        $midY = $startY + (int) ($height / 2);
        $midX = $startX + (int) ($width / 2);

        for ($y = $minY; $y <= $maxY; $y++) {
            for ($x = $minX; $x <= $maxX; $x++) {
                $gx =
                    -$grid[$y - 1][$x - 1]['lum'] + $grid[$y - 1][$x + 1]['lum']
                    - 2.0 * $grid[$y][$x - 1]['lum'] + 2.0 * $grid[$y][$x + 1]['lum']
                    - $grid[$y + 1][$x - 1]['lum'] + $grid[$y + 1][$x + 1]['lum'];

                $gy =
                    -$grid[$y - 1][$x - 1]['lum'] - 2.0 * $grid[$y - 1][$x]['lum'] - $grid[$y - 1][$x + 1]['lum']
                    + $grid[$y + 1][$x - 1]['lum'] + 2.0 * $grid[$y + 1][$x]['lum'] + $grid[$y + 1][$x + 1]['lum'];

                $mag = sqrt($gx * $gx + $gy * $gy);
                if ($mag < 12.0) {
                    continue;
                }

                $angle = rad2deg(atan2($gy, $gx));
                if ($angle < 0.0) {
                    $angle += 180.0;
                }
                if ($angle >= 180.0) {
                    $angle -= 180.0;
                }

                $bin = min(7, (int) floor($angle / 22.5));
                $cell = ($y >= $midY ? 2 : 0) + ($x >= $midX ? 1 : 0);
                $descriptor[$cell * 8 + $bin] += $mag;
            }
        }

        return $descriptor;
    }

    /**
     * Coarse 4x4 cell RGB/luminance layout cosine similarity (tolerant to minor shifts).
     *
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $gridA
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $gridB
     */
    private function coarseSpatialSimilarity(array $gridA, array $gridB): float
    {
        $vecA = $this->coarseCellVector($gridA);
        $vecB = $this->coarseCellVector($gridB);

        $diffSum = 0.0;
        $count = count($vecA);
        for ($i = 0; $i < $count; $i++) {
            $diffSum += abs($vecA[$i] - $vecB[$i]);
        }

        // Mean absolute channel difference normalized to [0, 1].
        $meanDiff = ($diffSum / max(1, $count)) / 255.0;

        return min(1.0, max(0.0, 1.0 - ($meanDiff * 2.2)));
    }

    /**
     * @param  list<list<array{r: int, g: int, b: int, lum: float}>>  $grid
     * @return list<float>
     */
    private function coarseCellVector(array $grid): array
    {
        $size = count($grid);
        $step = (int) ($size / 4);
        $vector = [];

        for ($cy = 0; $cy < 4; $cy++) {
            for ($cx = 0; $cx < 4; $cx++) {
                $rSum = 0.0;
                $gSum = 0.0;
                $bSum = 0.0;
                $n = 0;
                for ($y = $cy * $step; $y < ($cy + 1) * $step; $y++) {
                    for ($x = $cx * $step; $x < ($cx + 1) * $step; $x++) {
                        $rSum += $grid[$y][$x]['r'];
                        $gSum += $grid[$y][$x]['g'];
                        $bSum += $grid[$y][$x]['b'];
                        $n++;
                    }
                }
                $vector[] = $rSum / max(1, $n);
                $vector[] = $gSum / max(1, $n);
                $vector[] = $bSum / max(1, $n);
            }
        }

        return $vector;
    }
}
