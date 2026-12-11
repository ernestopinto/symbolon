import { AccountStatus, ModerationStatus, PlatformRole } from './enums';

export interface UserProfilePhoto {
  readonly Uuid: string;
  readonly Position: number;
  readonly Url: string;
  readonly ModerationStatus: ModerationStatus;
}

export interface UserProfile {
  readonly DisplayName: string;
  readonly Age: number;
  readonly Bio: string | null;
  readonly Interests: readonly string[];
  readonly CoarseRegionCode: string;
  readonly CoarseRegionLabel: string;
  readonly ModerationStatus: ModerationStatus;
  readonly Photos: readonly UserProfilePhoto[];
}

export interface AuthenticatedUser {
  readonly Uuid: string;
  readonly Email: string;
  readonly PlatformRole: PlatformRole;
  readonly AccountStatus: AccountStatus;
  readonly Profile: UserProfile | null;
}

export interface PublicProfile {
  readonly UserUuid: string;
  readonly DisplayName: string;
  readonly Age: number;
  readonly Bio: string | null;
  readonly Interests: readonly string[];
  readonly CoarseRegionLabel: string;
  readonly Photos: readonly UserProfilePhoto[];
}

export interface CoarseRegionOption {
  readonly Code: string;
  readonly Label: string;
}

export interface RegisterInput {
  readonly Email: string;
  readonly Password: string;
  readonly PasswordConfirmation: string;
  readonly DisplayName: string;
  readonly BirthDate: string;
  readonly Bio: string | null;
  readonly Interests: readonly string[];
  readonly CoarseRegionCode: string;
}

export interface LoginInput {
  readonly Email: string;
  readonly Password: string;
}

export interface UpdateProfileInput {
  readonly DisplayName: string;
  readonly Bio: string | null;
  readonly Interests: readonly string[];
  readonly CoarseRegionCode: string;
}
