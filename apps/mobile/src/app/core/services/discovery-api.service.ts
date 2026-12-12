import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  DtoAdminClaimsResponse,
  DtoAdminDiscoveriesResponse,
  DtoAdminSingleClaimResponse,
  DtoAdminSingleDiscoveryResponse,
  DtoCaptureSessionResponse,
  DtoCreateDiscoveryRequest,
  DtoDiscoveriesResponse,
  DtoMyDiscoveriesResponse,
  DtoObjectCategoriesResponse,
  DtoSingleDiscoveryResponse,
} from '../models/discovery.dto';

@Injectable({ providedIn: 'root' })
export class DiscoveryApiService {
  private readonly _http = inject(HttpClient);
  private readonly _baseUrl = environment.apiBaseUrl;

  public getCategories(): Observable<DtoObjectCategoriesResponse> {
    return this._http.get<DtoObjectCategoriesResponse>(`${this._baseUrl}/object-categories`);
  }

  public getOpenDiscoveries(coarseRegion?: string): Observable<DtoDiscoveriesResponse> {
    const params = coarseRegion
      ? new HttpParams().set('coarse_region', coarseRegion)
      : undefined;

    return this._http.get<DtoDiscoveriesResponse>(`${this._baseUrl}/discoveries`, { params });
  }

  public getMyDiscoveries(): Observable<DtoMyDiscoveriesResponse> {
    return this._http.get<DtoMyDiscoveriesResponse>(`${this._baseUrl}/me/discoveries`);
  }

  public createDraft(payload: DtoCreateDiscoveryRequest): Observable<DtoSingleDiscoveryResponse> {
    return this._http.post<DtoSingleDiscoveryResponse>(`${this._baseUrl}/discoveries`, payload);
  }

  public createCaptureSession(discoveryUuid: string): Observable<DtoCaptureSessionResponse> {
    return this._http.post<DtoCaptureSessionResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/capture-session`,
      {}
    );
  }

  public submitPlacement(
    discoveryUuid: string,
    formData: FormData
  ): Observable<DtoSingleDiscoveryResponse> {
    return this._http.post<DtoSingleDiscoveryResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/placement`,
      formData
    );
  }

  public cancelDiscovery(
    discoveryUuid: string,
    reason?: string
  ): Observable<DtoSingleDiscoveryResponse> {
    return this._http.post<DtoSingleDiscoveryResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/cancel`,
      reason ? { reason } : {}
    );
  }

  public getPendingForModeration(): Observable<DtoAdminDiscoveriesResponse> {
    return this._http.get<DtoAdminDiscoveriesResponse>(
      `${this._baseUrl}/admin/discoveries/pending`
    );
  }

  public approveDiscovery(discoveryUuid: string): Observable<DtoAdminSingleDiscoveryResponse> {
    return this._http.post<DtoAdminSingleDiscoveryResponse>(
      `${this._baseUrl}/admin/discoveries/${encodeURIComponent(discoveryUuid)}/approve`,
      {}
    );
  }

  public rejectDiscovery(
    discoveryUuid: string,
    reason: string
  ): Observable<DtoAdminSingleDiscoveryResponse> {
    return this._http.post<DtoAdminSingleDiscoveryResponse>(
      `${this._baseUrl}/admin/discoveries/${encodeURIComponent(discoveryUuid)}/reject`,
      { reason }
    );
  }

  public getPendingClaimsForReview(): Observable<DtoAdminClaimsResponse> {
    return this._http.get<DtoAdminClaimsResponse>(`${this._baseUrl}/admin/claims/review`);
  }

  public approveClaim(claimUuid: string): Observable<DtoAdminSingleClaimResponse> {
    return this._http.post<DtoAdminSingleClaimResponse>(
      `${this._baseUrl}/admin/claims/${encodeURIComponent(claimUuid)}/approve`,
      {}
    );
  }

  public rejectClaim(claimUuid: string, reason: string): Observable<DtoAdminSingleClaimResponse> {
    return this._http.post<DtoAdminSingleClaimResponse>(
      `${this._baseUrl}/admin/claims/${encodeURIComponent(claimUuid)}/reject`,
      { reason }
    );
  }
}
