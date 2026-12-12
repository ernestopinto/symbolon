import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map } from 'rxjs';
import { PlatformRole } from '../models/enums';
import { AuthFacadeService } from '../services/auth-facade.service';

export const moderatorGuard: CanActivateFn = () => {
  const auth = inject(AuthFacadeService);
  const router = inject(Router);

  const current = auth.currentUser();
  if (current !== null) {
    const allowed =
      current.PlatformRole === PlatformRole.Admin ||
      current.PlatformRole === PlatformRole.Moderator;
    return allowed ? true : router.createUrlTree(['/discover']);
  }

  return auth.loadCurrentUser().pipe(
    map((user) => {
      if (
        user !== null &&
        (user.PlatformRole === PlatformRole.Admin || user.PlatformRole === PlatformRole.Moderator)
      ) {
        return true;
      }

      return router.createUrlTree(['/discover']);
    })
  );
};
