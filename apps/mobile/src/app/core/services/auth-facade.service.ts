import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, finalize, map, of, tap, throwError } from 'rxjs';
import {
  mapDtoToAuthenticatedUser,
  mapDtoToCoarseRegionOption,
  mapDtoToProfilePhoto,
  mapLoginInputToDto,
  mapRegisterInputToDto,
  mapUpdateProfileInputToDto,
} from '../mappers/user.mapper';
import {
  AuthenticatedUser,
  CoarseRegionOption,
  LoginInput,
  RegisterInput,
  UpdateProfileInput,
  UserProfilePhoto,
} from '../models/user.entity';
import { AuthApiService } from './auth-api.service';
import { ProfileApiService } from './profile-api.service';
import { TokenStorageService } from './token-storage.service';

@Injectable({ providedIn: 'root' })
export class AuthFacadeService {
  private readonly _authApi = inject(AuthApiService);
  private readonly _profileApi = inject(ProfileApiService);
  private readonly _tokenStorage = inject(TokenStorageService);

  private readonly _currentUser = signal<AuthenticatedUser | null>(null);
  private readonly _regions = signal<readonly CoarseRegionOption[]>([]);
  private readonly _isLoading = signal<boolean>(false);
  private readonly _errorMessage = signal<string | null>(null);

  public readonly currentUser = this._currentUser.asReadonly();
  public readonly regions = this._regions.asReadonly();
  public readonly isLoading = this._isLoading.asReadonly();
  public readonly errorMessage = this._errorMessage.asReadonly();
  public readonly isAuthenticated = computed<boolean>(
    () => this._currentUser() !== null || this._tokenStorage.getToken() !== null
  );

  public loadRegions(): Observable<readonly CoarseRegionOption[]> {
    if (this._regions().length > 0) {
      return of(this._regions());
    }

    return this._profileApi.getRegions().pipe(
      map((res) => res.regions.map(mapDtoToCoarseRegionOption)),
      tap((regions) => this._regions.set(regions))
    );
  }

  public register(input: RegisterInput): Observable<AuthenticatedUser> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._authApi.register(mapRegisterInputToDto(input, 'symbolon-web-poc')).pipe(
      tap((res) => this._tokenStorage.setToken(res.token)),
      map((res) => mapDtoToAuthenticatedUser(res.user)),
      tap((user) => this._currentUser.set(user)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public login(input: LoginInput): Observable<AuthenticatedUser> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._authApi.login(mapLoginInputToDto(input, 'symbolon-web-poc')).pipe(
      tap((res) => this._tokenStorage.setToken(res.token)),
      map((res) => mapDtoToAuthenticatedUser(res.user)),
      tap((user) => this._currentUser.set(user)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public loadCurrentUser(): Observable<AuthenticatedUser | null> {
    if (this._tokenStorage.getToken() === null) {
      this._currentUser.set(null);
      return of(null);
    }

    this._isLoading.set(true);

    return this._profileApi.getMe().pipe(
      map((res) => mapDtoToAuthenticatedUser(res.user)),
      tap((user) => this._currentUser.set(user)),
      catchError(() => {
        this.clearSession();
        return of(null);
      }),
      finalize(() => this._isLoading.set(false))
    );
  }

  public updateProfile(input: UpdateProfileInput): Observable<AuthenticatedUser> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._profileApi.updateMyProfile(mapUpdateProfileInputToDto(input)).pipe(
      map((res) => mapDtoToAuthenticatedUser(res.user)),
      tap((user) => this._currentUser.set(user)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public uploadPhoto(file: File): Observable<UserProfilePhoto> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._profileApi.uploadMyPhoto(file).pipe(
      map((res) => mapDtoToProfilePhoto(res.photo)),
      tap((photo) => {
        const current = this._currentUser();
        if (current?.Profile) {
          const updatedPhotos = [...current.Profile.Photos, photo].sort(
            (a, b) => a.Position - b.Position
          );
          this._currentUser.set({
            ...current,
            Profile: {
              ...current.Profile,
              Photos: updatedPhotos,
            },
          });
        }
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public deletePhoto(photoUuid: string): Observable<void> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._profileApi.deleteMyPhoto(photoUuid).pipe(
      tap(() => {
        const current = this._currentUser();
        if (current?.Profile) {
          this._currentUser.set({
            ...current,
            Profile: {
              ...current.Profile,
              Photos: current.Profile.Photos.filter((p) => p.Uuid !== photoUuid),
            },
          });
        }
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public logout(): Observable<void> {
    this._isLoading.set(true);

    return this._authApi.logout().pipe(
      map(() => undefined),
      catchError(() => of(undefined)),
      finalize(() => {
        this.clearSession();
        this._isLoading.set(false);
      })
    );
  }

  public clearSession(): void {
    this._tokenStorage.clearToken();
    this._currentUser.set(null);
  }

  public clearError(): void {
    this._errorMessage.set(null);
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
        const firstField = Object.values(payload.errors)[0];
        if (firstField && firstField.length > 0) {
          return firstField[0];
        }
      }

      if (typeof payload?.message === 'string' && payload.message.trim().length > 0) {
        return payload.message;
      }
    }

    return 'Something went wrong. Please try again.';
  }
}
