import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  DtoMeResponse,
  DtoPhotoUploadResponse,
  DtoPublicProfileResponse,
  DtoRegionsResponse,
  DtoUpdateProfileRequest,
} from '../models/user.dto';

@Injectable({ providedIn: 'root' })
export class ProfileApiService {
  private readonly _http = inject(HttpClient);
  private readonly _baseUrl = environment.apiBaseUrl;

  public getRegions(): Observable<DtoRegionsResponse> {
    return this._http.get<DtoRegionsResponse>(`${this._baseUrl}/regions`);
  }

  public getMe(): Observable<DtoMeResponse> {
    return this._http.get<DtoMeResponse>(`${this._baseUrl}/me`);
  }

  public updateMyProfile(payload: DtoUpdateProfileRequest): Observable<DtoMeResponse> {
    return this._http.put<DtoMeResponse>(`${this._baseUrl}/me/profile`, payload);
  }

  public uploadMyPhoto(file: File): Observable<DtoPhotoUploadResponse> {
    const formData = new FormData();
    formData.append('photo', file, file.name);

    return this._http.post<DtoPhotoUploadResponse>(`${this._baseUrl}/me/photos`, formData);
  }

  public deleteMyPhoto(photoUuid: string): Observable<void> {
    return this._http.delete<void>(`${this._baseUrl}/me/photos/${encodeURIComponent(photoUuid)}`);
  }

  public getPublicProfile(userUuid: string): Observable<DtoPublicProfileResponse> {
    return this._http.get<DtoPublicProfileResponse>(
      `${this._baseUrl}/profiles/${encodeURIComponent(userUuid)}`
    );
  }
}
