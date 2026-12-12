import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  DtoCaptureSessionResponse,
  DtoSeekerSearchesResponse,
  DtoSingleSeekerSearchResponse,
} from '../models/discovery.dto';

@Injectable({ providedIn: 'root' })
export class SeekerApiService {
  private readonly _http = inject(HttpClient);
  private readonly _baseUrl = environment.apiBaseUrl;

  public getMySearches(): Observable<DtoSeekerSearchesResponse> {
    return this._http.get<DtoSeekerSearchesResponse>(`${this._baseUrl}/seek`);
  }

  public enroll(discoveryUuid: string): Observable<DtoSingleSeekerSearchResponse> {
    return this._http.post<DtoSingleSeekerSearchResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/enroll`,
      {}
    );
  }

  public withdraw(discoveryUuid: string): Observable<DtoSingleSeekerSearchResponse> {
    return this._http.post<DtoSingleSeekerSearchResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/withdraw`,
      {}
    );
  }

  public createSeekerCaptureSession(discoveryUuid: string): Observable<DtoCaptureSessionResponse> {
    return this._http.post<DtoCaptureSessionResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/seeker-capture-session`,
      {}
    );
  }

  public submitClaim(
    discoveryUuid: string,
    idempotencyKey: string,
    formData: FormData
  ): Observable<DtoSingleSeekerSearchResponse> {
    const headers = new HttpHeaders({
      'Idempotency-Key': idempotencyKey,
    });

    return this._http.post<DtoSingleSeekerSearchResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/claims`,
      formData,
      { headers }
    );
  }
}
