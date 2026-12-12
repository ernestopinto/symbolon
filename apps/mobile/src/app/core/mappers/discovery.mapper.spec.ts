import {
  ClaimStatus,
  DiscoveryEntryStatus,
  DiscoveryMode,
  DiscoveryStatus,
  ObjectCategory,
} from '../models/discovery.enums';
import { DtoDiscoverySummary, DtoSeekerSearch } from '../models/discovery.dto';
import { haversineDistanceMeters } from '../models/geo.entity';
import { mapDtoToDiscoverySummary, mapDtoToSeekerSearch } from './discovery.mapper';

describe('discovery.mapper & geo helpers', () => {
  it('maps DtoDiscoverySummary to PascalCase DiscoverySummary entity without coordinates', () => {
    const dto: DtoDiscoverySummary = {
      uuid: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
      status: DiscoveryStatus.OpenForDiscovery,
      mode: DiscoveryMode.Open,
      coarseRegionCode: 'PT-PORTO',
      coarseRegionLabel: 'Porto region',
      maxSeekers: 5,
      enrolledCount: 2,
      isEnrolledByMe: false,
      isIssuedByMe: false,
      releasedAt: '2026-12-11T16:00:00Z',
      expiresAt: '2026-12-18T16:00:00Z',
      object: {
        uuid: 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
        category: ObjectCategory.CeramicCraft,
        categoryLabel: 'Ceramic or clay craft',
        title: 'Small terracotta bird',
        hint: 'Near the stone bench',
        requiresInterpretation: true,
      },
      issuer: {
        userUuid: 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
        displayName: 'Ana',
        age: 38,
        bio: 'Analog photography',
        interests: ['Art', 'Nature'],
        coarseRegionLabel: 'Porto region',
        photos: [],
      },
    };

    const entity = mapDtoToDiscoverySummary(dto);

    expect(entity.Uuid).toBe(dto.uuid);
    expect(entity.Status).toBe(DiscoveryStatus.OpenForDiscovery);
    expect(entity.EnrolledCount).toBe(2);
    expect(entity.IsEnrolledByMe).toBeFalse();
    expect(entity.Object?.Title).toBe('Small terracotta bird');
  });

  it('maps DtoSeekerSearch including unlocked coordinates and winning claim', () => {
    const dto: DtoSeekerSearch = {
      entryUuid: 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
      entryStatus: DiscoveryEntryStatus.ClosedWinner,
      enrolledAt: '2026-12-11T18:00:00Z',
      closedAt: '2026-12-11T18:10:00Z',
      discovery: {
        uuid: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        status: DiscoveryStatus.AwaitingInterpretation,
        mode: DiscoveryMode.Open,
        coarseRegionCode: 'PT-PORTO',
        coarseRegionLabel: 'Porto region',
        pinnedLat: null,
        pinnedLng: null,
        expiresAt: null,
        object: null,
        issuer: null,
      },
      myClaim: {
        uuid: 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
        status: ClaimStatus.Validated,
        isWinner: true,
        retryCount: 0,
        maxRetries: 3,
        canRetry: false,
        decisionReason: 'POC checks passed',
        submittedAt: '2026-12-11T18:09:00Z',
        decidedAt: '2026-12-11T18:10:00Z',
        distanceToPinMeters: 6.4,
        photoUrl: 'https://api.example.test/api/v1/evidences/eeee',
      },
    };

    const entity = mapDtoToSeekerSearch(dto);

    expect(entity.EntryStatus).toBe(DiscoveryEntryStatus.ClosedWinner);
    expect(entity.MyClaim?.IsWinner).toBeTrue();
    expect(entity.MyClaim?.Status).toBe(ClaimStatus.Validated);
  });

  it('computes accurate Haversine distances in meters', () => {
    const zero = haversineDistanceMeters(
      { Latitude: 41.1482, Longitude: -8.6259 },
      { Latitude: 41.1482, Longitude: -8.6259 }
    );
    expect(zero).toBe(0);

    const nearby = haversineDistanceMeters(
      { Latitude: 41.1482, Longitude: -8.6259 },
      { Latitude: 41.1492, Longitude: -8.6259 }
    );
    expect(nearby).toBeGreaterThan(100);
    expect(nearby).toBeLessThan(125);
  });
});
