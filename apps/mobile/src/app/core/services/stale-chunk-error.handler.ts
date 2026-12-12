import { ErrorHandler, Injectable, inject } from '@angular/core';
import { AppVersionService, isStaleChunkError } from './app-version.service';

@Injectable()
export class StaleChunkErrorHandler extends ErrorHandler {
  private readonly _versionService = inject(AppVersionService);

  public override handleError(error: unknown): void {
    if (isStaleChunkError(error)) {
      this._versionService.reloadOnceForUpdate();
      return;
    }

    super.handleError(error);
  }
}
