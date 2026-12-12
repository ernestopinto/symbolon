export const DiscoveryStatus = {
  Draft: 'draft',
  PendingValidation: 'pending_validation',
  Rejected: 'rejected',
  ApprovedWaitingRelease: 'approved_waiting_release',
  OpenForDiscovery: 'open_for_discovery',
  ClaimPending: 'claim_pending',
  AwaitingInterpretation: 'awaiting_interpretation',
  AwaitingIssuerDecision: 'awaiting_issuer_decision',
  Accepted: 'accepted',
  Dismissed: 'dismissed',
  Suspended: 'suspended',
  Expired: 'expired',
  Cancelled: 'cancelled',
} as const;

export type DiscoveryStatus = typeof DiscoveryStatus[keyof typeof DiscoveryStatus];

export const ClaimStatus = {
  PendingVerification: 'pending_verification',
  NeedsRetry: 'needs_retry',
  ManualReview: 'manual_review',
  Validated: 'validated',
  Rejected: 'rejected',
  Expired: 'expired',
} as const;

export type ClaimStatus = typeof ClaimStatus[keyof typeof ClaimStatus];

export const JourneyStatus = {
  ReciprocalRoundOpen: 'reciprocal_round_open',
  MinimumCycleComplete: 'minimum_cycle_complete',
  ActiveConnected: 'active_connected',
  Paused: 'paused',
  Closed: 'closed',
} as const;

export type JourneyStatus = typeof JourneyStatus[keyof typeof JourneyStatus];

export const ObjectCategory = {
  CeramicCraft: 'ceramic_craft',
  WoodenMiniature: 'wooden_miniature',
  NaturalObject: 'natural_object',
  HobbyTrinket: 'hobby_trinket',
  HandmadeArt: 'handmade_art',
  Memorabilia: 'memorabilia',
} as const;

export type ObjectCategory = typeof ObjectCategory[keyof typeof ObjectCategory];

export const DiscoveryMode = {
  Open: 'open',
  Reciprocal: 'reciprocal',
} as const;

export type DiscoveryMode = typeof DiscoveryMode[keyof typeof DiscoveryMode];

export const DiscoveryEntryStatus = {
  Enrolled: 'enrolled',
  Withdrawn: 'withdrawn',
  ClosedWinner: 'closed_winner',
  ClosedOtherClaimed: 'closed_other_claimed',
} as const;

export type DiscoveryEntryStatus =
  typeof DiscoveryEntryStatus[keyof typeof DiscoveryEntryStatus];

export const MeetingStatus = {
  Proposed: 'proposed',
  Accepted: 'accepted',
  Declined: 'declined',
  Cancelled: 'cancelled',
} as const;

export type MeetingStatus = typeof MeetingStatus[keyof typeof MeetingStatus];
