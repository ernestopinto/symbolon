import {
  ClaimStatus,
  DiscoveryEntryStatus,
  DiscoveryMode,
  DiscoveryStatus,
  ObjectCategory,
} from './discovery.enums';
import { DtoPublicProfile } from './user.dto';

export interface DtoObjectCategoryOption {
  readonly code: ObjectCategory;
  readonly label: string;
}

export interface DtoSymbolonObject {
  readonly uuid: string;
  readonly category: ObjectCategory;
  readonly categoryLabel: string;
  readonly title: string;
  readonly hint: string | null;
  readonly requiresInterpretation: boolean;
}

export interface DtoStateTransition {
  readonly id: number;
  readonly entityType: string;
  readonly entityUuid: string;
  readonly fromState: string;
  readonly toState: string;
  readonly reason: string | null;
  readonly metadata: Readonly<Record<string, unknown>>;
  readonly createdAt: string | null;
}

export interface DtoPlacementEvidence {
  readonly uuid: string;
  readonly photoUrl: string;
  readonly capturedLat?: number;
  readonly capturedLng?: number;
  readonly distanceToPinMeters: number;
  readonly gpsAccuracyMeters: number;
  readonly capturedAt: string | null;
}

export interface DtoDiscoverySummary {
  readonly uuid: string;
  readonly status: DiscoveryStatus;
  readonly mode: DiscoveryMode;
  readonly coarseRegionCode: string | null;
  readonly coarseRegionLabel: string | null;
  readonly maxSeekers: number;
  readonly enrolledCount: number;
  readonly isEnrolledByMe: boolean;
  readonly isIssuedByMe: boolean;
  readonly releasedAt: string | null;
  readonly expiresAt: string | null;
  readonly object: DtoSymbolonObject | null;
  readonly issuer: DtoPublicProfile | null;
}

export interface DtoInterpretation {
  readonly uuid: string;
  readonly responseText: string;
  readonly submittedAt: string | null;
}

export interface DtoIssuerDiscovery {
  readonly uuid: string;
  readonly status: DiscoveryStatus;
  readonly mode: DiscoveryMode;
  readonly coarseRegionCode: string | null;
  readonly coarseRegionLabel: string | null;
  readonly pinnedLat: number | null;
  readonly pinnedLng: number | null;
  readonly maxSeekers: number;
  readonly rejectionReason: string | null;
  readonly releaseAt: string | null;
  readonly releasedAt: string | null;
  readonly expiresAt: string | null;
  readonly createdAt: string | null;
  readonly object: DtoSymbolonObject | null;
  readonly placementEvidence: DtoPlacementEvidence | null;
  readonly winningFinder?: DtoPublicProfile | null;
  readonly interpretation?: DtoInterpretation | null;
  readonly journeyUuid?: string | null;
  readonly transitions: readonly DtoStateTransition[];
}

export interface DtoAdminDiscovery extends Omit<DtoIssuerDiscovery, 'maxSeekers'> {
  readonly issuer: DtoPublicProfile | null;
}

export interface DtoCaptureSession {
  readonly uuid: string;
  readonly nonce: string;
  readonly expiresAt: string;
}

export interface DtoObjectCategoriesResponse {
  readonly categories: readonly DtoObjectCategoryOption[];
}

export interface DtoDiscoveriesResponse {
  readonly discoveries: readonly DtoDiscoverySummary[];
}

export interface DtoMyDiscoveriesResponse {
  readonly discoveries: readonly DtoIssuerDiscovery[];
}

export interface DtoSingleDiscoveryResponse {
  readonly discovery: DtoIssuerDiscovery;
}

export interface DtoAdminDiscoveriesResponse {
  readonly discoveries: readonly DtoAdminDiscovery[];
}

export interface DtoAdminSingleDiscoveryResponse {
  readonly discovery: DtoAdminDiscovery;
}

export interface DtoCaptureSessionResponse {
  readonly captureSession: DtoCaptureSession;
}

export interface DtoCreateDiscoveryRequest {
  readonly coarse_region_label: string;
  readonly coarse_region_code?: string;
  readonly category: ObjectCategory;
  readonly title: string;
  readonly hint: string | null;
  readonly requires_interpretation: boolean;
  readonly policy_attested: boolean;
  readonly pinned_lat: number;
  readonly pinned_lng: number;
}

export interface DtoSeekerClaim {
  readonly uuid: string;
  readonly status: ClaimStatus;
  readonly isWinner: boolean;
  readonly retryCount: number;
  readonly maxRetries: number;
  readonly canRetry: boolean;
  readonly decisionReason: string | null;
  readonly submittedAt: string | null;
  readonly decidedAt: string | null;
  readonly distanceToPinMeters: number | null;
  readonly photoUrl: string | null;
}

export interface DtoSeekerDiscoveryDetail {
  readonly uuid: string;
  readonly status: DiscoveryStatus;
  readonly mode: DiscoveryMode;
  readonly coarseRegionCode: string | null;
  readonly coarseRegionLabel: string | null;
  readonly pinnedLat: number | null;
  readonly pinnedLng: number | null;
  readonly expiresAt: string | null;
  readonly object: DtoSymbolonObject | null;
  readonly issuer: DtoPublicProfile | null;
  readonly interpretation?: DtoInterpretation | null;
  readonly journeyUuid?: string | null;
}

export interface DtoSeekerSearch {
  readonly entryUuid: string;
  readonly entryStatus: DiscoveryEntryStatus;
  readonly enrolledAt: string | null;
  readonly closedAt: string | null;
  readonly discovery: DtoSeekerDiscoveryDetail | null;
  readonly myClaim: DtoSeekerClaim | null;
}

export interface DtoSeekerSearchesResponse {
  readonly searches: readonly DtoSeekerSearch[];
}

export interface DtoSingleSeekerSearchResponse {
  readonly search: DtoSeekerSearch;
}

export interface DtoAdminClaim {
  readonly claimUuid: string;
  readonly status: ClaimStatus;
  readonly isWinner: boolean;
  readonly retryCount: number;
  readonly decisionReason: string | null;
  readonly evaluationSummary: Readonly<Record<string, unknown>>;
  readonly submittedAt: string | null;
  readonly discovery: {
    readonly uuid: string;
    readonly status: DiscoveryStatus;
    readonly coarseRegionLabel: string | null;
    readonly objectTitle: string | null;
    readonly objectCategoryLabel: string | null;
  } | null;
  readonly issuer: DtoPublicProfile | null;
  readonly seeker: DtoPublicProfile | null;
  readonly issuerPhotoUrl: string | null;
  readonly seekerPhotoUrl: string | null;
  readonly distanceToPinMeters: number | null;
  readonly gpsAccuracyMeters: number | null;
}

export interface DtoAdminClaimsResponse {
  readonly claims: readonly DtoAdminClaim[];
}

export interface DtoAdminSingleClaimResponse {
  readonly claim: DtoAdminClaim;
}
