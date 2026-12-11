export const PlatformRole = {
  Member: 'member',
  Moderator: 'moderator',
  Admin: 'admin',
} as const;

export type PlatformRole = typeof PlatformRole[keyof typeof PlatformRole];

export const AccountStatus = {
  Active: 'active',
  Paused: 'paused',
  Suspended: 'suspended',
} as const;

export type AccountStatus = typeof AccountStatus[keyof typeof AccountStatus];

export const ModerationStatus = {
  Pending: 'pending',
  Approved: 'approved',
  Rejected: 'rejected',
} as const;

export type ModerationStatus = typeof ModerationStatus[keyof typeof ModerationStatus];
