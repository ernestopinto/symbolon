import {
  DtoAdminClaim,
  DtoAdminDiscovery,
  DtoCaptureSession,
  DtoCreateDiscoveryRequest,
  DtoDiscoverySummary,
  DtoInterpretation,
  DtoIssuerDiscovery,
  DtoObjectCategoryOption,
  DtoPlacementEvidence,
  DtoSeekerClaim,
  DtoSeekerDiscoveryDetail,
  DtoSeekerSearch,
  DtoStateTransition,
  DtoSymbolonObject,
} from '../models/discovery.dto';
import {
  AdminClaim,
  AdminDiscovery,
  CaptureSession,
  CreateDiscoveryInput,
  DiscoverySummary,
  Interpretation,
  IssuerDiscovery,
  ObjectCategoryOption,
  PlacementEvidence,
  SeekerClaim,
  SeekerDiscoveryDetail,
  SeekerSearch,
  StateTransition,
  SymbolonObject,
} from '../models/discovery.entity';
import { mapDtoToPublicProfile } from './user.mapper';

export function mapDtoToCategoryOption(dto: DtoObjectCategoryOption): ObjectCategoryOption {
  return {
    Code: dto.code,
    Label: dto.label,
  };
}

export function mapDtoToSymbolonObject(dto: DtoSymbolonObject): SymbolonObject {
  return {
    Uuid: dto.uuid,
    Category: dto.category,
    CategoryLabel: dto.categoryLabel,
    Title: dto.title,
    Hint: dto.hint,
    RequiresInterpretation: dto.requiresInterpretation,
  };
}

export function mapDtoToStateTransition(dto: DtoStateTransition): StateTransition {
  return {
    Id: dto.id,
    EntityType: dto.entityType,
    EntityUuid: dto.entityUuid,
    FromState: dto.fromState,
    ToState: dto.toState,
    Reason: dto.reason,
    CreatedAt: dto.createdAt,
  };
}

export function mapDtoToPlacementEvidence(dto: DtoPlacementEvidence): PlacementEvidence {
  return {
    Uuid: dto.uuid,
    PhotoUrl: dto.photoUrl,
    CapturedLat: dto.capturedLat ?? null,
    CapturedLng: dto.capturedLng ?? null,
    DistanceToPinMeters: dto.distanceToPinMeters,
    GpsAccuracyMeters: dto.gpsAccuracyMeters,
    CapturedAt: dto.capturedAt,
  };
}

export function mapDtoToDiscoverySummary(dto: DtoDiscoverySummary): DiscoverySummary {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    Mode: dto.mode,
    CoarseRegionCode: dto.coarseRegionCode,
    CoarseRegionLabel: dto.coarseRegionLabel,
    MaxSeekers: dto.maxSeekers,
    EnrolledCount: dto.enrolledCount,
    IsEnrolledByMe: dto.isEnrolledByMe,
    IsIssuedByMe: dto.isIssuedByMe,
    ReleasedAt: dto.releasedAt,
    ExpiresAt: dto.expiresAt,
    Object: dto.object ? mapDtoToSymbolonObject(dto.object) : null,
    Issuer: dto.issuer ? mapDtoToPublicProfile(dto.issuer) : null,
  };
}

export function mapDtoToInterpretation(dto: DtoInterpretation): Interpretation {
  return {
    Uuid: dto.uuid,
    ResponseText: dto.responseText,
    SubmittedAt: dto.submittedAt,
  };
}

export function mapDtoToIssuerDiscovery(dto: DtoIssuerDiscovery): IssuerDiscovery {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    Mode: dto.mode,
    CoarseRegionCode: dto.coarseRegionCode,
    CoarseRegionLabel: dto.coarseRegionLabel,
    PinnedLat: dto.pinnedLat,
    PinnedLng: dto.pinnedLng,
    MaxSeekers: dto.maxSeekers,
    RejectionReason: dto.rejectionReason,
    ReleaseAt: dto.releaseAt,
    ReleasedAt: dto.releasedAt,
    ExpiresAt: dto.expiresAt,
    CreatedAt: dto.createdAt,
    Object: dto.object ? mapDtoToSymbolonObject(dto.object) : null,
    PlacementEvidence: dto.placementEvidence
      ? mapDtoToPlacementEvidence(dto.placementEvidence)
      : null,
    WinningFinder: dto.winningFinder ? mapDtoToPublicProfile(dto.winningFinder) : null,
    Interpretation: dto.interpretation ? mapDtoToInterpretation(dto.interpretation) : null,
    JourneyUuid: dto.journeyUuid ?? null,
    Transitions: dto.transitions.map(mapDtoToStateTransition),
  };
}

export function mapDtoToAdminDiscovery(dto: DtoAdminDiscovery): AdminDiscovery {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    Mode: dto.mode,
    CoarseRegionCode: dto.coarseRegionCode,
    CoarseRegionLabel: dto.coarseRegionLabel,
    PinnedLat: dto.pinnedLat,
    PinnedLng: dto.pinnedLng,
    RejectionReason: dto.rejectionReason,
    CreatedAt: dto.createdAt,
    Object: dto.object ? mapDtoToSymbolonObject(dto.object) : null,
    Issuer: dto.issuer ? mapDtoToPublicProfile(dto.issuer) : null,
    PlacementEvidence: dto.placementEvidence
      ? mapDtoToPlacementEvidence(dto.placementEvidence)
      : null,
    Transitions: dto.transitions.map(mapDtoToStateTransition),
  };
}

export function mapDtoToCaptureSession(dto: DtoCaptureSession): CaptureSession {
  return {
    Uuid: dto.uuid,
    Nonce: dto.nonce,
    ExpiresAt: dto.expiresAt,
  };
}

export function mapDtoToSeekerClaim(dto: DtoSeekerClaim): SeekerClaim {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    IsWinner: dto.isWinner,
    RetryCount: dto.retryCount,
    MaxRetries: dto.maxRetries,
    CanRetry: dto.canRetry,
    DecisionReason: dto.decisionReason,
    SubmittedAt: dto.submittedAt,
    DecidedAt: dto.decidedAt,
    DistanceToPinMeters: dto.distanceToPinMeters,
    PhotoUrl: dto.photoUrl,
  };
}

export function mapDtoToAdminClaim(dto: DtoAdminClaim): AdminClaim {
  return {
    ClaimUuid: dto.claimUuid,
    Status: dto.status,
    IsWinner: dto.isWinner,
    RetryCount: dto.retryCount,
    DecisionReason: dto.decisionReason,
    EvaluationSummary: dto.evaluationSummary,
    SubmittedAt: dto.submittedAt,
    DiscoveryUuid: dto.discovery?.uuid ?? null,
    ObjectTitle: dto.discovery?.objectTitle ?? null,
    ObjectCategoryLabel: dto.discovery?.objectCategoryLabel ?? null,
    CoarseRegionLabel: dto.discovery?.coarseRegionLabel ?? null,
    Issuer: dto.issuer ? mapDtoToPublicProfile(dto.issuer) : null,
    Seeker: dto.seeker ? mapDtoToPublicProfile(dto.seeker) : null,
    IssuerPhotoUrl: dto.issuerPhotoUrl,
    SeekerPhotoUrl: dto.seekerPhotoUrl,
    DistanceToPinMeters: dto.distanceToPinMeters,
    GpsAccuracyMeters: dto.gpsAccuracyMeters,
  };
}

export function mapDtoToSeekerDiscoveryDetail(
  dto: DtoSeekerDiscoveryDetail
): SeekerDiscoveryDetail {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    Mode: dto.mode,
    CoarseRegionCode: dto.coarseRegionCode,
    CoarseRegionLabel: dto.coarseRegionLabel,
    PinnedLat: dto.pinnedLat,
    PinnedLng: dto.pinnedLng,
    ExpiresAt: dto.expiresAt,
    Object: dto.object ? mapDtoToSymbolonObject(dto.object) : null,
    Issuer: dto.issuer ? mapDtoToPublicProfile(dto.issuer) : null,
    Interpretation: dto.interpretation ? mapDtoToInterpretation(dto.interpretation) : null,
    JourneyUuid: dto.journeyUuid ?? null,
  };
}

export function mapDtoToSeekerSearch(dto: DtoSeekerSearch): SeekerSearch {
  return {
    EntryUuid: dto.entryUuid,
    EntryStatus: dto.entryStatus,
    EnrolledAt: dto.enrolledAt,
    ClosedAt: dto.closedAt,
    Discovery: dto.discovery ? mapDtoToSeekerDiscoveryDetail(dto.discovery) : null,
    MyClaim: dto.myClaim ? mapDtoToSeekerClaim(dto.myClaim) : null,
  };
}

export function mapCreateDiscoveryInputToDto(
  input: CreateDiscoveryInput
): DtoCreateDiscoveryRequest {
  return {
    coarse_region_label: input.CoarseRegionLabel.trim(),
    ...(input.CoarseRegionCode ? { coarse_region_code: input.CoarseRegionCode } : {}),
    category: input.Category,
    title: input.Title.trim(),
    hint: input.Hint && input.Hint.trim().length > 0 ? input.Hint.trim() : null,
    requires_interpretation: input.RequiresInterpretation,
    policy_attested: input.PolicyAttested,
    pinned_lat: input.PinnedLat,
    pinned_lng: input.PinnedLng,
  };
}
