<?php

namespace App\Services;

class GeoService
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    /**
     * Haversine great-circle distance in meters between two WGS-84 coordinates.
     */
    public function distanceMeters(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $latFrom = deg2rad($latA);
        $lngFrom = deg2rad($lngA);
        $latTo = deg2rad($latB);
        $lngTo = deg2rad($lngB);

        $latDelta = $latTo - $latFrom;
        $lngDelta = $lngTo - $lngFrom;

        $angle = 2 * asin(sqrt(
            (sin($latDelta / 2) ** 2) +
            cos($latFrom) * cos($latTo) * (sin($lngDelta / 2) ** 2)
        ));

        return round($angle * self::EARTH_RADIUS_METERS, 2);
    }

    public function isWithinRadius(
        float $latA,
        float $lngA,
        float $latB,
        float $lngB,
        float $maxDistanceMeters,
    ): bool {
        return $this->distanceMeters($latA, $lngA, $latB, $lngB) <= $maxDistanceMeters;
    }
}
