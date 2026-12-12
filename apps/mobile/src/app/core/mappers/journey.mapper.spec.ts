import {
  DiscoveryMode,
  DiscoveryStatus,
  JourneyStatus,
  MeetingStatus,
  ObjectCategory,
} from '../models/discovery.enums';
import { DtoJourney } from '../models/journey.dto';
import { mapDtoToJourney, mapProposeMeetingInputToDto } from './journey.mapper';

describe('journey.mapper', () => {
  it('maps DtoJourney to strongly typed Journey Entity', () => {
    const dto: DtoJourney = {
      uuid: 'j-100',
      status: JourneyStatus.MinimumCycleComplete,
      completedCyclesCount: 1,
      myRole: 'initiator',
      canProposePostCycle: true,
      canStartNextCycle: true,
      nextCycleProposed: false,
      canAcceptNextCycle: false,
      chat: {
        proposed: true,
        myConsented: true,
        partnerConsented: false,
        mutualConsent: false,
        canUse: false,
        canConsent: false,
      },
      pausedByMe: false,
      closedByMe: false,
      closeReason: null,
      partner: {
        userUuid: 'u-clara',
        displayName: 'Clara',
        age: 29,
        coarseRegionLabel: 'Braga region',
        bio: 'Quiet walks.',
        interests: ['Reading'],
        photos: [],
      },
      rounds: [
        {
          uuid: 'r-1',
          cycleNumber: 1,
          roundNumber: 1,
          myRole: 'issuer',
          issuerName: 'Pedro',
          designatedSeekerName: 'Clara',
          completedAt: '2026-12-12T10:00:00Z',
          discovery: {
            uuid: 'd-1',
            status: DiscoveryStatus.Accepted,
            mode: DiscoveryMode.Open,
            coarseRegionCode: 'PT-PRT',
            coarseRegionLabel: 'Porto region',
            pinnedLat: null,
            pinnedLng: null,
            expiresAt: null,
            object: {
              uuid: 'o-1',
              category: ObjectCategory.CeramicCraft,
              categoryLabel: 'Ceramic or clay craft',
              title: 'Ceramic swan',
              hint: null,
            },
            interpretation: {
              uuid: 'i-1',
              responseText: 'Stillness by the river.',
              submittedAt: '2026-12-12T09:50:00Z',
            },
            myClaim: null,
          },
        },
      ],
      meetings: [
        {
          uuid: 'm-1',
          proposedByMe: true,
          placeLabel: 'Palácio de Cristal',
          publicLat: 41.1482,
          publicLng: -8.6259,
          scheduledFor: '2026-12-15T16:00:00Z',
          note: 'By the main fountain.',
          status: MeetingStatus.Proposed,
          respondedAt: null,
          createdAt: '2026-12-12T11:00:00Z',
        },
      ],
      createdAt: '2026-12-12T10:00:00Z',
      updatedAt: '2026-12-12T11:00:00Z',
    };

    const entity = mapDtoToJourney(dto);
    expect(entity.Uuid).toBe('j-100');
    expect(entity.CompletedCyclesCount).toBe(1);
    expect(entity.Chat.CanUse).toBeFalse();
    expect(entity.Partner?.DisplayName).toBe('Clara');
    expect(entity.Rounds[0].Discovery?.Interpretation?.ResponseText).toBe('Stillness by the river.');
    expect(entity.Meetings[0].Status).toBe(MeetingStatus.Proposed);
  });

  it('maps ProposeMeetingInput trimming text fields', () => {
    const dto = mapProposeMeetingInputToDto({
      JourneyUuid: 'j-100',
      PlaceLabel: '  Ribeira Square  ',
      PublicLat: 41.1408,
      PublicLng: -8.613,
      ScheduledFor: '2026-12-20T15:00:00Z',
      Note: '   ',
    });

    expect(dto.place_label).toBe('Ribeira Square');
    expect(dto.note).toBeNull();
  });
});
