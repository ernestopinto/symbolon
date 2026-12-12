import { DOCUMENT } from '@angular/common';
import { Component, DestroyRef, OnInit, computed, effect, inject } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { EMPTY, catchError, filter, fromEvent, interval, switchMap } from 'rxjs';
import { PlatformRole } from './core/models/enums';
import { AppVersionService } from './core/services/app-version.service';
import { AuthFacadeService } from './core/services/auth-facade.service';
import { JourneyFacadeService } from './core/services/journey-facade.service';

const UNREAD_POLL_MS = 30_000;

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  templateUrl: './app.html',
})
export class App implements OnInit {
  private readonly _destroyRef = inject(DestroyRef);
  private readonly _doc = inject(DOCUMENT);
  private readonly _versionService = inject(AppVersionService);
  protected readonly auth = inject(AuthFacadeService);
  protected readonly journeys = inject(JourneyFacadeService);

  protected readonly isModerator = computed<boolean>(() => {
    const role = this.auth.currentUser()?.PlatformRole;
    return role === PlatformRole.Admin || role === PlatformRole.Moderator;
  });

  protected readonly unreadSummary = this.journeys.unreadSummary;
  protected readonly totalJourneyAlerts = computed<number>(
    () =>
      this.unreadSummary().UnreadMessagesCount + this.unreadSummary().PendingMeetingsCount
  );

  public constructor() {
    // Trigger an immediate unread-messages check the moment a user logs in or opens the app.
    effect(() => {
      if (this.auth.isAuthenticated()) {
        this.refreshUnreadSummary();
      } else {
        this.journeys.clearUnreadSummary();
      }
    });
  }

  public ngOnInit(): void {
    this._versionService.startMonitoring();

    if (this.auth.isAuthenticated() && this.auth.currentUser() === null) {
      this.auth
        .loadCurrentUser()
        .pipe(takeUntilDestroyed(this._destroyRef))
        .subscribe();
    }

    fromEvent(this._doc, 'visibilitychange')
      .pipe(
        filter(() => this._doc.visibilityState === 'visible' && this.auth.isAuthenticated()),
        switchMap(() => this.journeys.loadUnreadSummary().pipe(catchError(() => EMPTY))),
        takeUntilDestroyed(this._destroyRef)
      )
      .subscribe();

    interval(UNREAD_POLL_MS)
      .pipe(
        filter(() => this._doc.visibilityState === 'visible' && this.auth.isAuthenticated()),
        switchMap(() => this.journeys.loadUnreadSummary().pipe(catchError(() => EMPTY))),
        takeUntilDestroyed(this._destroyRef)
      )
      .subscribe();
  }

  private refreshUnreadSummary(): void {
    this.journeys
      .loadUnreadSummary()
      .pipe(
        catchError(() => EMPTY),
        takeUntilDestroyed(this._destroyRef)
      )
      .subscribe();
  }
}
