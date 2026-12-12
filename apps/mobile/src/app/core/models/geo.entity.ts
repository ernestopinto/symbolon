export interface GeoPoint {
  readonly Latitude: number;
  readonly Longitude: number;
}

export interface GeoPosition extends GeoPoint {
  readonly AccuracyMeters: number;
  readonly CapturedAt: Date;
  readonly IsSimulated: boolean;
}

const EARTH_RADIUS_METERS = 6371000;

export function haversineDistanceMeters(a: GeoPoint, b: GeoPoint): number {
  const toRad = (deg: number): number => (deg * Math.PI) / 180;
  const latFrom = toRad(a.Latitude);
  const latTo = toRad(b.Latitude);
  const dLat = toRad(b.Latitude - a.Latitude);
  const dLng = toRad(b.Longitude - a.Longitude);

  const h =
    Math.sin(dLat / 2) ** 2 +
    Math.cos(latFrom) * Math.cos(latTo) * Math.sin(dLng / 2) ** 2;

  return Math.round(2 * EARTH_RADIUS_METERS * Math.asin(Math.sqrt(h)) * 100) / 100;
}
