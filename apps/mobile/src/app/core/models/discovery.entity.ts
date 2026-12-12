import {
  ClaimStatus,
  DiscoveryEntryStatus,
  DiscoveryMode,
  DiscoveryStatus,
  ObjectCategory,
} from './discovery.enums';
import { PublicProfile } from './user.entity';

export interface ObjectCategoryOption {
  readonly Code: ObjectCategory;
  readonly Label: string;
}

export interface SymbolonObject {
  readonly Uuid: string;
  readonly Category: ObjectCategory;
  readonly CategoryLabel: string;
  readonly Title: string;
  readonly Hint: string | null;
  readonly RequiresInterpretation: boolean;
}

export interface StateTransition {
  readonly Id: number;
  readonly EntityType: string;
  readonly EntityUuid: string;
  readonly FromState: string;
  readonly ToState: string;
  readonly Reason: string | null;
  readonly CreatedAt: string | null;
}

export interface PlacementEvidence {
  readonly Uuid: string;
  readonly PhotoUrl: string;
  readonly CapturedLat: number | null;
  readonly CapturedLng: number | null;
  readonly DistanceToPinMeters: number;
  readonly GpsAccuracyMeters: number;
  readonly CapturedAt: string | null;
}

export interface DiscoverySummary {
  readonly Uuid: string;
  readonly Status: DiscoveryStatus;
  readonly Mode: DiscoveryMode;
  readonly CoarseRegionCode: string | null;
  readonly CoarseRegionLabel: string | null;
  readonly MaxSeekers: number;
  readonly EnrolledCount: number;
  readonly IsEnrolledByMe: boolean;
  readonly IsIssuedByMe: boolean;
  readonly ReleasedAt: string | null;
  readonly ExpiresAt: string | null;
  readonly Object: SymbolonObject | null;
  readonly Issuer: PublicProfile | null;
}

export interface Interpretation {
  readonly Uuid: string;
  readonly ResponseText: string;
  readonly SubmittedAt: string | null;
}

export interface IssuerDiscovery {
  readonly Uuid: string;
  readonly Status: DiscoveryStatus;
  readonly Mode: DiscoveryMode;
  readonly CoarseRegionCode: string | null;
  readonly CoarseRegionLabel: string | null;
  readonly PinnedLat: number | null;
  readonly PinnedLng: number | null;
  readonly MaxSeekers: number;
  readonly RejectionReason: string | null;
  readonly ReleaseAt: string | null;
  readonly ReleasedAt: string | null;
  readonly ExpiresAt: string | null;
  readonly CreatedAt: string | null;
  readonly Object: SymbolonObject | null;
  readonly PlacementEvidence: PlacementEvidence | null;
  readonly WinningFinder: PublicProfile | null;
  readonly Interpretation: Interpretation | null;
  readonly JourneyUuid: string | null;
  readonly Transitions: readonly StateTransition[];
}

export interface AdminDiscovery {
  readonly Uuid: string;
  readonly Status: DiscoveryStatus;
  readonly Mode: DiscoveryMode;
  readonly CoarseRegionCode: string | null;
  readonly CoarseRegionLabel: string | null;
  readonly PinnedLat: number | null;
  readonly PinnedLng: number | null;
  readonly RejectionReason: string | null;
  readonly CreatedAt: string | null;
  readonly Object: SymbolonObject | null;
  readonly Issuer: PublicProfile | null;
  readonly PlacementEvidence: PlacementEvidence | null;
  readonly Transitions: readonly StateTransition[];
}

export interface CaptureSession {
  readonly Uuid: string;
  readonly Nonce: string;
  readonly ExpiresAt: string;
}

export interface CreateDiscoveryInput {
  readonly CoarseRegionLabel: string;
  readonly CoarseRegionCode: string | null;
  readonly Category: ObjectCategory;
  readonly Title: string;
  readonly Hint: string | null;
  readonly RequiresInterpretation: boolean;
  readonly PolicyAttested: boolean;
  readonly PinnedLat: number;
  readonly PinnedLng: number;
}

export interface SubmitPlacementInput {
  readonly DiscoveryUuid: string;
  readonly PinnedLat: number;
  readonly PinnedLng: number;
  readonly CapturedLat: number;
  readonly CapturedLng: number;
  readonly GpsAccuracyMeters: number;
  readonly Photo: File;
}

export interface SeekerClaim {
  readonly Uuid: string;
  readonly Status: ClaimStatus;
  readonly IsWinner: boolean;
  readonly RetryCount: number;
  readonly MaxRetries: number;
  readonly CanRetry: boolean;
  readonly DecisionReason: string | null;
  readonly SubmittedAt: string | null;
  readonly DecidedAt: string | null;
  readonly DistanceToPinMeters: number | null;
  readonly PhotoUrl: string | null;
}

export interface SeekerDiscoveryDetail {
  readonly Uuid: string;
  readonly Status: DiscoveryStatus;
  readonly Mode: DiscoveryMode;
  readonly CoarseRegionCode: string | null;
  readonly CoarseRegionLabel: string | null;
  readonly PinnedLat: number | null;
  readonly PinnedLng: number | null;
  readonly ExpiresAt: string | null;
  readonly Object: SymbolonObject | null;
  readonly Issuer: PublicProfile | null;
  readonly Interpretation: Interpretation | null;
  readonly JourneyUuid: string | null;
}

export interface SeekerSearch {
  readonly EntryUuid: string;
  readonly EntryStatus: DiscoveryEntryStatus;
  readonly EnrolledAt: string | null;
  readonly ClosedAt: string | null;
  readonly Discovery: SeekerDiscoveryDetail | null;
  readonly MyClaim: SeekerClaim | null;
}

export interface SubmitClaimInput {
  readonly DiscoveryUuid: string;
  readonly CapturedLat: number;
  readonly CapturedLng: number;
  readonly GpsAccuracyMeters: number;
  readonly Photo: File;
}

export interface AdminClaim {
  readonly ClaimUuid: string;
  readonly Status: ClaimStatus;
  readonly IsWinner: boolean;
  readonly RetryCount: number;
  readonly DecisionReason: string | null;
  readonly EvaluationSummary: Readonly<Record<string, unknown>>;
  readonly SubmittedAt: string | null;
  readonly DiscoveryUuid: string | null;
  readonly ObjectTitle: string | null;
  readonly ObjectCategoryLabel: string | null;
  readonly CoarseRegionLabel: string | null;
  readonly Issuer: PublicProfile | null;
  readonly Seeker: PublicProfile | null;
  readonly IssuerPhotoUrl: string | null;
  readonly SeekerPhotoUrl: string | null;
  readonly DistanceToPinMeters: number | null;
  readonly GpsAccuracyMeters: number | null;
}
