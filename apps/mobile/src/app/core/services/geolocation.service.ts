import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { GeoPosition } from '../models/geo.entity';

/**
 * Foreground-only GPS provider (NFR-02: never tracks users in the background).
 * Swappable for @capacitor/geolocation in native builds without changing consumers.
 */
@Injectable({ providedIn: 'root' })
export class GeolocationService {
  public readonly supportsDevSimulation = !environment.production;

  public captureForegroundPosition(): Observable<GeoPosition> {
    return new Observable<GeoPosition>((subscriber) => {
      if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
        subscriber.error(new Error('Geolocation is not supported in this browser.'));
        return;
      }

      navigator.geolocation.getCurrentPosition(
        (pos) => {
          subscriber.next({
            Latitude: pos.coords.latitude,
            Longitude: pos.coords.longitude,
            AccuracyMeters: Math.round(pos.coords.accuracy * 10) / 10,
            CapturedAt: new Date(pos.timestamp),
            IsSimulated: false,
          });
          subscriber.complete();
        },
        (err) => {
          const message =
            err.code === err.PERMISSION_DENIED
              ? 'Location permission was denied. Enable foreground location to verify placement.'
              : 'Unable to determine your current GPS position. Please try again outdoors.';
          subscriber.error(new Error(message));
        },
        {
          enableHighAccuracy: true,
          timeout: 12000,
          maximumAge: 0,
        }
      );
    });
  }

  /**
   * Dev-only helper for desktop POC testing inside Porto/Braga geofences.
   * Disabled automatically in production builds.
   */
  public createSimulatedPosition(latitude: number, longitude: number): GeoPosition {
    if (environment.production) {
      throw new Error('Simulated GPS is disabled in production.');
    }

    return {
      Latitude: Math.round(latitude * 1_000_000) / 1_000_000,
      Longitude: Math.round(longitude * 1_000_000) / 1_000_000,
      AccuracyMeters: 8,
      CapturedAt: new Date(),
      IsSimulated: true,
    };
  }
}
