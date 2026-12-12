import {
  DiscoveryMode,
  DiscoveryStatus,
  JourneyStatus,
  MeetingStatus,
  ObjectCategory,
} from './discovery.enums';
import { Interpretation, SeekerClaim } from './discovery.entity';
import { PublicProfile } from './user.entity';

export interface JourneyRoundObject {
  readonly Uuid: string;
  readonly Category: ObjectCategory;
  readonly CategoryLabel: string;
  readonly Title: string;
  readonly Hint: string | null;
}

export interface JourneyRoundDiscovery {
  readonly Uuid: string;
  readonly Status: DiscoveryStatus;
  readonly Mode: DiscoveryMode;
  readonly CoarseRegionCode: string | null;
  readonly CoarseRegionLabel: string | null;
  readonly PinnedLat: number | null;
  readonly PinnedLng: number | null;
  readonly ExpiresAt: string | null;
  readonly MyPlacementPhotoUrl: string | null;
  readonly Object: JourneyRoundObject | null;
  readonly Interpretation: Interpretation | null;
  readonly MyClaim: SeekerClaim | null;
}

export interface JourneyRound {
  readonly Uuid: string;
  readonly CycleNumber: number;
  readonly RoundNumber: number;
  readonly MyRole: 'issuer' | 'seeker' | 'none';
  readonly IssuerName: string | null;
  readonly DesignatedSeekerName: string | null;
  readonly CompletedAt: string | null;
  readonly Discovery: JourneyRoundDiscovery | null;
}

export interface JourneyChatState {
  readonly Proposed: boolean;
  readonly MyConsented: boolean;
  readonly PartnerConsented: boolean;
  readonly MutualConsent: boolean;
  readonly CanUse: boolean;
  readonly CanConsent: boolean;
  readonly UnreadCount: number;
}

export interface UnreadSummary {
  readonly UnreadMessagesCount: number;
  readonly LatestJourneyUuid: string | null;
  readonly LatestSenderName: string | null;
  readonly PendingMeetingsCount: number;
  readonly LatestMeetingJourneyUuid: string | null;
  readonly LatestMeetingPlaceLabel: string | null;
  readonly LatestMeetingProposerName: string | null;
}

export interface MeetingInvitation {
  readonly Uuid: string;
  readonly ProposedByMe: boolean;
  readonly PlaceLabel: string;
  readonly PublicLat: number;
  readonly PublicLng: number;
  readonly ScheduledFor: string | null;
  readonly Note: string | null;
  readonly Status: MeetingStatus;
  readonly RespondedAt: string | null;
  readonly CreatedAt: string | null;
}

export interface Journey {
  readonly Uuid: string;
  readonly Status: JourneyStatus;
  readonly CompletedCyclesCount: number;
  readonly MyRole: 'initiator' | 'counterpart';
  readonly CanProposePostCycle: boolean;
  readonly CanStartNextCycle: boolean;
  readonly NextCycleProposed: boolean;
  readonly CanAcceptNextCycle: boolean;
  readonly Chat: JourneyChatState;
  readonly PausedByMe: boolean;
  readonly ClosedByMe: boolean;
  readonly CloseReason: string | null;
  readonly Partner: PublicProfile | null;
  readonly Rounds: readonly JourneyRound[];
  readonly Meetings: readonly MeetingInvitation[];
  readonly CreatedAt: string | null;
  readonly UpdatedAt: string | null;
}

export interface JourneyMessage {
  readonly Uuid: string;
  readonly SenderUuid: string | null;
  readonly SenderName: string | null;
  readonly IsMine: boolean;
  readonly Body: string;
  readonly CreatedAt: string | null;
}

export interface CreateReciprocalDiscoveryInput {
  readonly JourneyUuid: string;
  readonly CoarseRegionLabel: string;
  readonly CoarseRegionCode: string | null;
  readonly Category: ObjectCategory;
  readonly Title: string;
  readonly Hint: string | null;
  readonly PolicyAttested: boolean;
  readonly PinnedLat: number;
  readonly PinnedLng: number;
}

export interface ProposeMeetingInput {
  readonly JourneyUuid: string;
  readonly PlaceLabel: string;
  readonly PublicLat: number;
  readonly PublicLng: number;
  readonly ScheduledFor: string;
  readonly Note: string | null;
}
