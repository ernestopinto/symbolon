import { AccountStatus, ModerationStatus, PlatformRole } from './enums';

export interface DtoUserProfilePhoto {
  readonly uuid: string;
  readonly position: number;
  readonly url: string;
  readonly moderationStatus: ModerationStatus;
}

export interface DtoUserProfile {
  readonly displayName: string;
  readonly age: number;
  readonly bio: string | null;
  readonly interests: readonly string[];
  readonly coarseRegionCode: string;
  readonly coarseRegionLabel: string;
  readonly moderationStatus: ModerationStatus;
  readonly photos: readonly DtoUserProfilePhoto[];
}

export interface DtoAuthenticatedUser {
  readonly uuid: string;
  readonly email: string;
  readonly platformRole: PlatformRole;
  readonly accountStatus: AccountStatus;
  readonly profile: DtoUserProfile | null;
}

export interface DtoPublicProfile {
  readonly userUuid: string;
  readonly displayName: string;
  readonly age: number;
  readonly bio: string | null;
  readonly interests: readonly string[];
  readonly coarseRegionLabel: string;
  readonly photos: readonly DtoUserProfilePhoto[];
}

export interface DtoCoarseRegionOption {
  readonly code: string;
  readonly label: string;
}

export interface DtoAuthResponse {
  readonly token: string;
  readonly tokenType: string;
  readonly user: DtoAuthenticatedUser;
}

export interface DtoMeResponse {
  readonly user: DtoAuthenticatedUser;
}

export interface DtoPhotoUploadResponse {
  readonly photo: DtoUserProfilePhoto;
}

export interface DtoPublicProfileResponse {
  readonly profile: DtoPublicProfile;
}

export interface DtoRegionsResponse {
  readonly regions: readonly DtoCoarseRegionOption[];
}

export interface DtoRegisterRequest {
  readonly email: string;
  readonly password: string;
  readonly password_confirmation: string;
  readonly display_name: string;
  readonly birth_date: string;
  readonly bio: string | null;
  readonly interests: readonly string[];
  readonly coarse_region_code: string;
  readonly device_name: string;
}

export interface DtoLoginRequest {
  readonly email: string;
  readonly password: string;
  readonly device_name: string;
}

export interface DtoUpdateProfileRequest {
  readonly display_name: string;
  readonly bio: string | null;
  readonly interests: readonly string[];
  readonly coarse_region_code: string;
}
