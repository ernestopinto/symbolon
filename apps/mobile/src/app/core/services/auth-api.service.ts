import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { DtoAuthResponse, DtoLoginRequest, DtoRegisterRequest } from '../models/user.dto';

@Injectable({ providedIn: 'root' })
export class AuthApiService {
  private readonly _http = inject(HttpClient);
  private readonly _baseUrl = environment.apiBaseUrl;

  public register(payload: DtoRegisterRequest): Observable<DtoAuthResponse> {
    return this._http.post<DtoAuthResponse>(`${this._baseUrl}/auth/register`, payload);
  }

  public login(payload: DtoLoginRequest): Observable<DtoAuthResponse> {
    return this._http.post<DtoAuthResponse>(`${this._baseUrl}/auth/login`, payload);
  }

  public logout(): Observable<{ readonly message: string }> {
    return this._http.post<{ readonly message: string }>(`${this._baseUrl}/auth/logout`, {});
  }
}
