import {
  DiscoveryMode,
  DiscoveryStatus,
  JourneyStatus,
  MeetingStatus,
  ObjectCategory,
} from './discovery.enums';
import {
  DtoInterpretation,
  DtoIssuerDiscovery,
  DtoSeekerClaim,
} from './discovery.dto';
import { DtoPublicProfile } from './user.dto';

export interface DtoJourneyRoundObject {
  readonly uuid: string;
  readonly category: ObjectCategory;
  readonly categoryLabel: string;
  readonly title: string;
  readonly hint: string | null;
}

export interface DtoJourneyRoundDiscovery {
  readonly uuid: string;
  readonly status: DiscoveryStatus;
  readonly mode: DiscoveryMode;
  readonly coarseRegionCode: string | null;
  readonly coarseRegionLabel: string | null;
  readonly pinnedLat: number | null;
  readonly pinnedLng: number | null;
  readonly expiresAt: string | null;
  readonly myPlacementPhotoUrl?: string | null;
  readonly object: DtoJourneyRoundObject | null;
  readonly interpretation: DtoInterpretation | null;
  readonly myClaim: DtoSeekerClaim | null;
}

export interface DtoJourneyRound {
  readonly uuid: string;
  readonly cycleNumber: number;
  readonly roundNumber: number;
  readonly myRole: 'issuer' | 'seeker' | 'none';
  readonly issuerName: string | null;
  readonly designatedSeekerName: string | null;
  readonly completedAt: string | null;
  readonly discovery: DtoJourneyRoundDiscovery | null;
}

export interface DtoJourneyChatState {
  readonly proposed: boolean;
  readonly myConsented: boolean;
  readonly partnerConsented: boolean;
  readonly mutualConsent: boolean;
  readonly canUse: boolean;
  readonly canConsent: boolean;
  readonly unreadCount?: number;
}

export interface DtoUnreadSummary {
  readonly unreadMessagesCount: number;
  readonly latestJourneyUuid: string | null;
  readonly latestSenderName: string | null;
  readonly pendingMeetingsCount: number;
  readonly latestMeetingJourneyUuid: string | null;
  readonly latestMeetingPlaceLabel: string | null;
  readonly latestMeetingProposerName: string | null;
}

export interface DtoMeetingInvitation {
  readonly uuid: string;
  readonly proposedByMe: boolean;
  readonly placeLabel: string;
  readonly publicLat: number;
  readonly publicLng: number;
  readonly scheduledFor: string | null;
  readonly note: string | null;
  readonly status: MeetingStatus;
  readonly respondedAt: string | null;
  readonly createdAt: string | null;
}

export interface DtoJourney {
  readonly uuid: string;
  readonly status: JourneyStatus;
  readonly completedCyclesCount: number;
  readonly myRole: 'initiator' | 'counterpart';
  readonly canProposePostCycle: boolean;
  readonly canStartNextCycle: boolean;
  readonly nextCycleProposed: boolean;
  readonly canAcceptNextCycle: boolean;
  readonly chat: DtoJourneyChatState;
  readonly pausedByMe: boolean;
  readonly closedByMe: boolean;
  readonly closeReason: string | null;
  readonly partner: DtoPublicProfile | null;
  readonly rounds: readonly DtoJourneyRound[];
  readonly meetings: readonly DtoMeetingInvitation[];
  readonly createdAt: string | null;
  readonly updatedAt: string | null;
}

export interface DtoJourneyMessage {
  readonly uuid: string;
  readonly senderUuid: string | null;
  readonly senderName: string | null;
  readonly isMine: boolean;
  readonly body: string;
  readonly createdAt: string | null;
}

export interface DtoJourneysResponse {
  readonly journeys: readonly DtoJourney[];
}

export interface DtoSingleJourneyResponse {
  readonly journey: DtoJourney;
}

export interface DtoSubmitInterpretationResponse {
  readonly interpretation: DtoInterpretation;
}

export interface DtoDiscoveryDecisionResponse {
  readonly discovery: DtoIssuerDiscovery;
  readonly journey: DtoJourney | null;
}

export interface DtoCreateReciprocalResponse {
  readonly journey: DtoJourney;
  readonly discovery: DtoIssuerDiscovery;
}

export interface DtoJourneyMessagesResponse {
  readonly messages: readonly DtoJourneyMessage[];
}

export interface DtoSingleJourneyMessageResponse {
  readonly message: DtoJourneyMessage;
}

export interface DtoSingleMeetingResponse {
  readonly meeting: DtoMeetingInvitation;
}

export interface DtoCreateReciprocalDiscoveryRequest {
  readonly coarse_region_label: string;
  readonly coarse_region_code?: string;
  readonly category: ObjectCategory;
  readonly title: string;
  readonly hint: string | null;
  readonly policy_attested: boolean;
  readonly pinned_lat: number;
  readonly pinned_lng: number;
}

export interface DtoProposeMeetingRequest {
  readonly place_label: string;
  readonly public_lat: number;
  readonly public_lng: number;
  readonly scheduled_for: string;
  readonly note: string | null;
}
