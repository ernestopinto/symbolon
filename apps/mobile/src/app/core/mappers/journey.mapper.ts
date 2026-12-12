import {
  DtoCreateReciprocalDiscoveryRequest,
  DtoJourney,
  DtoJourneyMessage,
  DtoJourneyRound,
  DtoJourneyRoundDiscovery,
  DtoMeetingInvitation,
  DtoProposeMeetingRequest,
  DtoUnreadSummary,
} from '../models/journey.dto';
import {
  CreateReciprocalDiscoveryInput,
  Journey,
  JourneyMessage,
  JourneyRound,
  JourneyRoundDiscovery,
  MeetingInvitation,
  ProposeMeetingInput,
  UnreadSummary,
} from '../models/journey.entity';
import { mapDtoToInterpretation, mapDtoToSeekerClaim } from './discovery.mapper';
import { mapDtoToPublicProfile } from './user.mapper';

export function mapDtoToJourneyRoundDiscovery(
  dto: DtoJourneyRoundDiscovery
): JourneyRoundDiscovery {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    Mode: dto.mode,
    CoarseRegionCode: dto.coarseRegionCode,
    CoarseRegionLabel: dto.coarseRegionLabel,
    PinnedLat: dto.pinnedLat,
    PinnedLng: dto.pinnedLng,
    ExpiresAt: dto.expiresAt,
    MyPlacementPhotoUrl: dto.myPlacementPhotoUrl ?? null,
    Object: dto.object
      ? {
          Uuid: dto.object.uuid,
          Category: dto.object.category,
          CategoryLabel: dto.object.categoryLabel,
          Title: dto.object.title,
          Hint: dto.object.hint,
        }
      : null,
    Interpretation: dto.interpretation ? mapDtoToInterpretation(dto.interpretation) : null,
    MyClaim: dto.myClaim ? mapDtoToSeekerClaim(dto.myClaim) : null,
  };
}

export function mapDtoToJourneyRound(dto: DtoJourneyRound): JourneyRound {
  return {
    Uuid: dto.uuid,
    CycleNumber: dto.cycleNumber,
    RoundNumber: dto.roundNumber,
    MyRole: dto.myRole,
    IssuerName: dto.issuerName,
    DesignatedSeekerName: dto.designatedSeekerName,
    CompletedAt: dto.completedAt,
    Discovery: dto.discovery ? mapDtoToJourneyRoundDiscovery(dto.discovery) : null,
  };
}

export function mapDtoToMeetingInvitation(dto: DtoMeetingInvitation): MeetingInvitation {
  return {
    Uuid: dto.uuid,
    ProposedByMe: dto.proposedByMe,
    PlaceLabel: dto.placeLabel,
    PublicLat: dto.publicLat,
    PublicLng: dto.publicLng,
    ScheduledFor: dto.scheduledFor,
    Note: dto.note,
    Status: dto.status,
    RespondedAt: dto.respondedAt,
    CreatedAt: dto.createdAt,
  };
}

export function mapDtoToJourney(dto: DtoJourney): Journey {
  return {
    Uuid: dto.uuid,
    Status: dto.status,
    CompletedCyclesCount: dto.completedCyclesCount,
    MyRole: dto.myRole,
    CanProposePostCycle: dto.canProposePostCycle,
    CanStartNextCycle: dto.canStartNextCycle,
    NextCycleProposed: dto.nextCycleProposed,
    CanAcceptNextCycle: dto.canAcceptNextCycle,
    Chat: {
      Proposed: dto.chat.proposed,
      MyConsented: dto.chat.myConsented,
      PartnerConsented: dto.chat.partnerConsented,
      MutualConsent: dto.chat.mutualConsent,
      CanUse: dto.chat.canUse,
      CanConsent: dto.chat.canConsent,
      UnreadCount: dto.chat.unreadCount ?? 0,
    },
    PausedByMe: dto.pausedByMe,
    ClosedByMe: dto.closedByMe,
    CloseReason: dto.closeReason,
    Partner: dto.partner ? mapDtoToPublicProfile(dto.partner) : null,
    Rounds: dto.rounds.map(mapDtoToJourneyRound),
    Meetings: dto.meetings.map(mapDtoToMeetingInvitation),
    CreatedAt: dto.createdAt,
    UpdatedAt: dto.updatedAt,
  };
}

export function mapDtoToUnreadSummary(dto: DtoUnreadSummary): UnreadSummary {
  return {
    UnreadMessagesCount: dto.unreadMessagesCount,
    LatestJourneyUuid: dto.latestJourneyUuid,
    LatestSenderName: dto.latestSenderName,
    PendingMeetingsCount: dto.pendingMeetingsCount,
    LatestMeetingJourneyUuid: dto.latestMeetingJourneyUuid,
    LatestMeetingPlaceLabel: dto.latestMeetingPlaceLabel,
    LatestMeetingProposerName: dto.latestMeetingProposerName,
  };
}

export function mapDtoToJourneyMessage(dto: DtoJourneyMessage): JourneyMessage {
  return {
    Uuid: dto.uuid,
    SenderUuid: dto.senderUuid,
    SenderName: dto.senderName,
    IsMine: dto.isMine,
    Body: dto.body,
    CreatedAt: dto.createdAt,
  };
}

export function mapCreateReciprocalInputToDto(
  input: CreateReciprocalDiscoveryInput
): DtoCreateReciprocalDiscoveryRequest {
  return {
    coarse_region_label: input.CoarseRegionLabel.trim(),
    ...(input.CoarseRegionCode ? { coarse_region_code: input.CoarseRegionCode } : {}),
    category: input.Category,
    title: input.Title.trim(),
    hint: input.Hint && input.Hint.trim().length > 0 ? input.Hint.trim() : null,
    policy_attested: input.PolicyAttested,
    pinned_lat: input.PinnedLat,
    pinned_lng: input.PinnedLng,
  };
}

export function mapProposeMeetingInputToDto(
  input: ProposeMeetingInput
): DtoProposeMeetingRequest {
  return {
    place_label: input.PlaceLabel.trim(),
    public_lat: input.PublicLat,
    public_lng: input.PublicLng,
    scheduled_for: input.ScheduledFor,
    note: input.Note && input.Note.trim().length > 0 ? input.Note.trim() : null,
  };
}
