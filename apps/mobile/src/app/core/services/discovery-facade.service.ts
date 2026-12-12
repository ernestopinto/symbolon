import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, catchError, finalize, map, of, switchMap, tap, throwError } from 'rxjs';
import {
  mapCreateDiscoveryInputToDto,
  mapDtoToAdminClaim,
  mapDtoToAdminDiscovery,
  mapDtoToCaptureSession,
  mapDtoToCategoryOption,
  mapDtoToDiscoverySummary,
  mapDtoToIssuerDiscovery,
} from '../mappers/discovery.mapper';
import {
  AdminClaim,
  AdminDiscovery,
  CreateDiscoveryInput,
  DiscoverySummary,
  IssuerDiscovery,
  ObjectCategoryOption,
  SubmitPlacementInput,
} from '../models/discovery.entity';
import { DiscoveryApiService } from './discovery-api.service';

@Injectable({ providedIn: 'root' })
export class DiscoveryFacadeService {
  private readonly _api = inject(DiscoveryApiService);

  private readonly _categories = signal<readonly ObjectCategoryOption[]>([]);
  private readonly _openDiscoveries = signal<readonly DiscoverySummary[]>([]);
  private readonly _myDiscoveries = signal<readonly IssuerDiscovery[]>([]);
  private readonly _pendingModeration = signal<readonly AdminDiscovery[]>([]);
  private readonly _pendingClaims = signal<readonly AdminClaim[]>([]);
  private readonly _isLoading = signal<boolean>(false);
  private readonly _errorMessage = signal<string | null>(null);

  public readonly categories = this._categories.asReadonly();
  public readonly openDiscoveries = this._openDiscoveries.asReadonly();
  public readonly myDiscoveries = this._myDiscoveries.asReadonly();
  public readonly pendingModeration = this._pendingModeration.asReadonly();
  public readonly pendingClaims = this._pendingClaims.asReadonly();
  public readonly isLoading = this._isLoading.asReadonly();
  public readonly errorMessage = this._errorMessage.asReadonly();

  public loadCategories(): Observable<readonly ObjectCategoryOption[]> {
    if (this._categories().length > 0) {
      return of(this._categories());
    }

    return this._api.getCategories().pipe(
      map((res) => res.categories.map(mapDtoToCategoryOption)),
      tap((categories) => this._categories.set(categories)),
      catchError((err: unknown) => this.handleError(err))
    );
  }

  public loadOpenDiscoveries(coarseRegion?: string): Observable<readonly DiscoverySummary[]> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getOpenDiscoveries(coarseRegion).pipe(
      map((res) => res.discoveries.map(mapDtoToDiscoverySummary)),
      tap((items) => this._openDiscoveries.set(items)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public loadMyDiscoveries(): Observable<readonly IssuerDiscovery[]> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getMyDiscoveries().pipe(
      map((res) => res.discoveries.map(mapDtoToIssuerDiscovery)),
      tap((items) => this._myDiscoveries.set(items)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public createDraft(input: CreateDiscoveryInput): Observable<IssuerDiscovery> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.createDraft(mapCreateDiscoveryInputToDto(input)).pipe(
      map((res) => mapDtoToIssuerDiscovery(res.discovery)),
      tap((created) => this._myDiscoveries.set([created, ...this._myDiscoveries()])),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public submitPlacementWithNonce(input: SubmitPlacementInput): Observable<IssuerDiscovery> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.createCaptureSession(input.DiscoveryUuid).pipe(
      map((res) => mapDtoToCaptureSession(res.captureSession)),
      switchMap((session) => {
        const formData = new FormData();
        formData.append('capture_nonce', session.Nonce);
        formData.append('pinned_lat', String(input.PinnedLat));
        formData.append('pinned_lng', String(input.PinnedLng));
        formData.append('captured_lat', String(input.CapturedLat));
        formData.append('captured_lng', String(input.CapturedLng));
        formData.append('gps_accuracy_meters', String(input.GpsAccuracyMeters));
        formData.append('photo', input.Photo, input.Photo.name);

        return this._api.submitPlacement(input.DiscoveryUuid, formData);
      }),
      map((res) => mapDtoToIssuerDiscovery(res.discovery)),
      tap((updated) => this.replaceMyDiscovery(updated)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public cancelDiscovery(discoveryUuid: string, reason?: string): Observable<IssuerDiscovery> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.cancelDiscovery(discoveryUuid, reason).pipe(
      map((res) => mapDtoToIssuerDiscovery(res.discovery)),
      tap((updated) => this.replaceMyDiscovery(updated)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public loadPendingModeration(): Observable<readonly AdminDiscovery[]> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getPendingForModeration().pipe(
      map((res) => res.discoveries.map(mapDtoToAdminDiscovery)),
      tap((items) => this._pendingModeration.set(items)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public approveDiscovery(discoveryUuid: string): Observable<AdminDiscovery> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.approveDiscovery(discoveryUuid).pipe(
      map((res) => mapDtoToAdminDiscovery(res.discovery)),
      tap(() => {
        this._pendingModeration.set(
          this._pendingModeration().filter((item) => item.Uuid !== discoveryUuid)
        );
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public rejectDiscovery(discoveryUuid: string, reason: string): Observable<AdminDiscovery> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.rejectDiscovery(discoveryUuid, reason).pipe(
      map((res) => mapDtoToAdminDiscovery(res.discovery)),
      tap(() => {
        this._pendingModeration.set(
          this._pendingModeration().filter((item) => item.Uuid !== discoveryUuid)
        );
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public loadPendingClaims(): Observable<readonly AdminClaim[]> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getPendingClaimsForReview().pipe(
      map((res) => res.claims.map(mapDtoToAdminClaim)),
      tap((items) => this._pendingClaims.set(items)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public approveClaim(claimUuid: string): Observable<AdminClaim> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.approveClaim(claimUuid).pipe(
      map((res) => mapDtoToAdminClaim(res.claim)),
      tap(() => {
        this._pendingClaims.set(this._pendingClaims().filter((c) => c.ClaimUuid !== claimUuid));
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public rejectClaim(claimUuid: string, reason: string): Observable<AdminClaim> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.rejectClaim(claimUuid, reason).pipe(
      map((res) => mapDtoToAdminClaim(res.claim)),
      tap(() => {
        this._pendingClaims.set(this._pendingClaims().filter((c) => c.ClaimUuid !== claimUuid));
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public clearError(): void {
    this._errorMessage.set(null);
  }

  private replaceMyDiscovery(updated: IssuerDiscovery): void {
    const existing = this._myDiscoveries();
    const replaced = existing.some((d) => d.Uuid === updated.Uuid)
      ? existing.map((d) => (d.Uuid === updated.Uuid ? updated : d))
      : [updated, ...existing];
    this._myDiscoveries.set(replaced);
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
