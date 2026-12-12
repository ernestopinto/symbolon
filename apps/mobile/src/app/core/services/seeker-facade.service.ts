import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, finalize, map, switchMap, tap, throwError } from 'rxjs';
import { mapDtoToCaptureSession, mapDtoToSeekerSearch } from '../mappers/discovery.mapper';
import { DiscoveryEntryStatus } from '../models/discovery.enums';
import { SeekerSearch, SubmitClaimInput } from '../models/discovery.entity';
import { SeekerApiService } from './seeker-api.service';

@Injectable({ providedIn: 'root' })
export class SeekerFacadeService {
  private readonly _api = inject(SeekerApiService);

  private readonly _searches = signal<readonly SeekerSearch[]>([]);
  private readonly _isLoading = signal<boolean>(false);
  private readonly _errorMessage = signal<string | null>(null);

  public readonly searches = this._searches.asReadonly();
  public readonly activeSearches = computed<readonly SeekerSearch[]>(() =>
    this._searches().filter((item) => item.EntryStatus === DiscoveryEntryStatus.Enrolled)
  );
  public readonly pastSearches = computed<readonly SeekerSearch[]>(() =>
    this._searches().filter((item) => item.EntryStatus !== DiscoveryEntryStatus.Enrolled)
  );
  public readonly isLoading = this._isLoading.asReadonly();
  public readonly errorMessage = this._errorMessage.asReadonly();

  public loadSearches(): Observable<readonly SeekerSearch[]> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getMySearches().pipe(
      map((res) => res.searches.map(mapDtoToSeekerSearch)),
      tap((items) => this._searches.set(items)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public enroll(discoveryUuid: string): Observable<SeekerSearch> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.enroll(discoveryUuid).pipe(
      map((res) => mapDtoToSeekerSearch(res.search)),
      tap((search) => this.upsertSearch(search)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public withdraw(discoveryUuid: string): Observable<SeekerSearch> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.withdraw(discoveryUuid).pipe(
      map((res) => mapDtoToSeekerSearch(res.search)),
      tap((updated) => this.upsertSearch(updated)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public submitClaimWithNonce(input: SubmitClaimInput): Observable<SeekerSearch> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    const idempotencyKey = this.generateIdempotencyKey();

    return this._api.createSeekerCaptureSession(input.DiscoveryUuid).pipe(
      map((res) => mapDtoToCaptureSession(res.captureSession)),
      switchMap((session) => {
        const formData = new FormData();
        formData.append('idempotency_key', idempotencyKey);
        formData.append('capture_nonce', session.Nonce);
        formData.append('captured_lat', String(input.CapturedLat));
        formData.append('captured_lng', String(input.CapturedLng));
        formData.append('gps_accuracy_meters', String(input.GpsAccuracyMeters));
        formData.append('photo', input.Photo, input.Photo.name);

        return this._api.submitClaim(input.DiscoveryUuid, idempotencyKey, formData);
      }),
      map((res) => mapDtoToSeekerSearch(res.search)),
      tap((updated) => this.upsertSearch(updated)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public clearError(): void {
    this._errorMessage.set(null);
  }

  private upsertSearch(updated: SeekerSearch): void {
    const existing = this._searches();
    const replaced = existing.some((item) => item.EntryUuid === updated.EntryUuid)
      ? existing.map((item) => (item.EntryUuid === updated.EntryUuid ? updated : item))
      : [updated, ...existing];
    this._searches.set(replaced);
  }

  private generateIdempotencyKey(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
      return crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  }

  private handleError(err: unknown): Observable<never> {
    const message = this.extractSafeErrorMessage(err);
    this._errorMessage.set(message);

    return throwError(() => new Error(message));
  }

  private extractSafeErrorMessage(err: unknown): string {
    if (err instanceof HttpErrorResponse) {
      const payload = err.error as
        | { readonly message?: string; readonly errors?: Readonly<Record<string, readonly string[]>> }
        | null;

      if (payload?.errors) {
        const first = Object.values(payload.errors)[0];
        if (first && first.length > 0) {
          return first[0];
        }
      }

      if (typeof payload?.message === 'string' && payload.message.trim().length > 0) {
        return payload.message;
      }
    }

    return 'Unable to complete the request. Please try again.';
  }
}
