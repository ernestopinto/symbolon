import { AccountStatus, ModerationStatus, PlatformRole } from '../models/enums';
import { DtoAuthenticatedUser, DtoPublicProfile } from '../models/user.dto';
import { mapDtoToAuthenticatedUser, mapDtoToPublicProfile } from './user.mapper';

describe('user.mapper', () => {
  it('maps DtoAuthenticatedUser to PascalCase AuthenticatedUser entity', () => {
    const dto: DtoAuthenticatedUser = {
      uuid: '11111111-1111-1111-1111-111111111111',
      email: 'ana@example.test',
      platformRole: PlatformRole.Member,
      accountStatus: AccountStatus.Active,
      profile: {
        displayName: 'Ana',
        age: 30,
        bio: 'Analog photography',
        interests: ['Photography', 'Coffee'],
        coarseRegionCode: 'PT-PORTO',
        coarseRegionLabel: 'Porto region',
        moderationStatus: ModerationStatus.Approved,
        photos: [
          {
            uuid: '22222222-2222-2222-2222-222222222222',
            position: 1,
            url: 'https://api.example.test/api/v1/photos/22222222',
            moderationStatus: ModerationStatus.Approved,
          },
        ],
      },
    };

    const entity = mapDtoToAuthenticatedUser(dto);

    expect(entity.Uuid).toBe(dto.uuid);
    expect(entity.PlatformRole).toBe(PlatformRole.Member);
    expect(entity.Profile?.DisplayName).toBe('Ana');
    expect(entity.Profile?.Age).toBe(30);
    expect(entity.Profile?.Photos.length).toBe(1);
    expect(entity.Profile?.Photos[0].Position).toBe(1);
  });

  it('maps DtoPublicProfile to strictly limited PublicProfile entity', () => {
    const dto: DtoPublicProfile = {
      userUuid: '11111111-1111-1111-1111-111111111111',
      displayName: 'Ana',
      age: 30,
      bio: 'Analog photography',
      interests: ['Photography'],
      coarseRegionLabel: 'Porto region',
      photos: [],
    };

    const entity = mapDtoToPublicProfile(dto);

    expect(entity.UserUuid).toBe(dto.userUuid);
    expect(entity.CoarseRegionLabel).toBe('Porto region');
    expect(entity.Age).toBe(30);
  });
});
