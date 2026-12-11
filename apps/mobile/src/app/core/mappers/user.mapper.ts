import {
  DtoAuthenticatedUser,
  DtoCoarseRegionOption,
  DtoLoginRequest,
  DtoPublicProfile,
  DtoRegisterRequest,
  DtoUpdateProfileRequest,
  DtoUserProfile,
  DtoUserProfilePhoto,
} from '../models/user.dto';
import {
  AuthenticatedUser,
  CoarseRegionOption,
  LoginInput,
  PublicProfile,
  RegisterInput,
  UpdateProfileInput,
  UserProfile,
  UserProfilePhoto,
} from '../models/user.entity';

export function mapDtoToProfilePhoto(dto: DtoUserProfilePhoto): UserProfilePhoto {
  return {
    Uuid: dto.uuid,
    Position: dto.position,
    Url: dto.url,
    ModerationStatus: dto.moderationStatus,
  };
}

export function mapDtoToUserProfile(dto: DtoUserProfile): UserProfile {
  return {
    DisplayName: dto.displayName,
    Age: dto.age,
    Bio: dto.bio,
    Interests: [...dto.interests],
    CoarseRegionCode: dto.coarseRegionCode,
    CoarseRegionLabel: dto.coarseRegionLabel,
    ModerationStatus: dto.moderationStatus,
    Photos: dto.photos.map(mapDtoToProfilePhoto),
  };
}

export function mapDtoToAuthenticatedUser(dto: DtoAuthenticatedUser): AuthenticatedUser {
  return {
    Uuid: dto.uuid,
    Email: dto.email,
    PlatformRole: dto.platformRole,
    AccountStatus: dto.accountStatus,
    Profile: dto.profile ? mapDtoToUserProfile(dto.profile) : null,
  };
}

export function mapDtoToPublicProfile(dto: DtoPublicProfile): PublicProfile {
  return {
    UserUuid: dto.userUuid,
    DisplayName: dto.displayName,
    Age: dto.age,
    Bio: dto.bio,
    Interests: [...dto.interests],
    CoarseRegionLabel: dto.coarseRegionLabel,
    Photos: dto.photos.map(mapDtoToProfilePhoto),
  };
}

export function mapDtoToCoarseRegionOption(dto: DtoCoarseRegionOption): CoarseRegionOption {
  return {
    Code: dto.code,
    Label: dto.label,
  };
}

export function mapRegisterInputToDto(input: RegisterInput, deviceName: string): DtoRegisterRequest {
  return {
    email: input.Email.trim(),
    password: input.Password,
    password_confirmation: input.PasswordConfirmation,
    display_name: input.DisplayName.trim(),
    birth_date: input.BirthDate,
    bio: input.Bio ? input.Bio.trim() : null,
    interests: [...input.Interests],
    coarse_region_code: input.CoarseRegionCode,
    device_name: deviceName,
  };
}

export function mapLoginInputToDto(input: LoginInput, deviceName: string): DtoLoginRequest {
  return {
    email: input.Email.trim(),
    password: input.Password,
    device_name: deviceName,
  };
}

export function mapUpdateProfileInputToDto(input: UpdateProfileInput): DtoUpdateProfileRequest {
  return {
    display_name: input.DisplayName.trim(),
    bio: input.Bio ? input.Bio.trim() : null,
    interests: [...input.Interests],
    coarse_region_code: input.CoarseRegionCode,
  };
}
