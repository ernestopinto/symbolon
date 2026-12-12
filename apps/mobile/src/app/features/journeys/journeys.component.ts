import { DatePipe } from '@angular/common';
import { Component, DestroyRef, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import {
  ClaimStatus,
  DiscoveryStatus,
  JourneyStatus,
  MeetingStatus,
  ObjectCategory,
} from '../../core/models/discovery.enums';
import { detectForbiddenChatContent } from '../../core/helpers/text-filter.helper';
import { GeoPoint, GeoPosition, haversineDistanceMeters } from '../../core/models/geo.entity';
import { Journey, JourneyRound } from '../../core/models/journey.entity';
import { AuthFacadeService } from '../../core/services/auth-facade.service';
import { DiscoveryFacadeService } from '../../core/services/discovery-facade.service';
import { GeolocationService } from '../../core/services/geolocation.service';
import { JourneyFacadeService } from '../../core/services/journey-facade.service';
import { CameraCaptureComponent } from '../../shared/capture/camera-capture.component';
import { SymbolonMapComponent } from '../../shared/maps/symbolon-map.component';

const MAX_GPS_TO_PIN_METERS = 75;

@Component({
  selector: 'app-journeys',
  standalone: true,
  imports: [
    DatePipe,
    FormsModule,
    ReactiveFormsModule,
    RouterLink,
    SymbolonMapComponent,
    CameraCaptureComponent,
  ],
  templateUrl: './journeys.component.html',
})
export class JourneysComponent implements OnInit {
  private readonly _fb = inject(FormBuilder);
  private readonly _route = inject(ActivatedRoute);
  private readonly _destroyRef = inject(DestroyRef);
  private readonly _cameraCapture = viewChild(CameraCaptureComponent);

  protected readonly auth = inject(AuthFacadeService);
  protected readonly discoveries = inject(DiscoveryFacadeService);
  protected readonly journeys = inject(JourneyFacadeService);
  protected readonly geo = inject(GeolocationService);

  protected readonly ClaimStatus = ClaimStatus;
  protected readonly DiscoveryStatus = DiscoveryStatus;
  protected readonly JourneyStatus = JourneyStatus;
  protected readonly MeetingStatus = MeetingStatus;

  protected readonly selectedJourneyUuid = signal<string | null>(null);
  protected readonly statusBanner = signal<string | null>(null);
  protected readonly gpsError = signal<string | null>(null);
  protected readonly isLocating = signal<boolean>(false);

  // Reciprocal placement / claim working state
  protected readonly pinnedPoint = signal<GeoPoint | null>(null);
  protected readonly mapCenter = signal<GeoPoint | null>(null);
  protected readonly userPosition = signal<GeoPosition | null>(null);
  protected readonly selectedPhoto = signal<File | null>(null);
  protected readonly isClaimLocked = signal<boolean>(false);

  // Chat & Find Me state
  protected readonly chatDraft = signal<string>('');
  protected readonly chatPolicyWarning = signal<string | null>(null);
  protected readonly showFindMeComposer = signal<boolean>(false);
  protected readonly meetingPin = signal<GeoPoint | null>(null);

  protected readonly reciprocalForm = this._fb.nonNullable.group({
    coarseRegionLabel: ['Porto region', [Validators.required, Validators.minLength(2), Validators.maxLength(100)]],
    category: [ObjectCategory.CeramicCraft as ObjectCategory, [Validators.required]],
    title: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(80)]],
    hint: ['', [Validators.maxLength(240)]],
    policyAttested: [false, [Validators.requiredTrue]],
  });

  protected readonly meetingForm = this._fb.nonNullable.group({
    placeLabel: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(120)]],
    scheduledFor: ['', [Validators.required]],
    note: ['', [Validators.maxLength(240)]],
  });

  protected readonly activeJourney = computed<Journey | null>(() => {
    const list = this.journeys.journeys();
    if (list.length === 0) {
      return null;
    }

    const chosen = this.selectedJourneyUuid();
    return list.find((item) => item.Uuid === chosen) ?? list[0];
  });

  protected readonly openRound = computed<JourneyRound | null>(() => {
    const journey = this.activeJourney();
    if (!journey) {
      return null;
    }

    return journey.Rounds.find((round) => round.CompletedAt === null) ?? null;
  });

  protected readonly activeRoundPin = computed<GeoPoint | null>(() => {
    const disc = this.openRound()?.Discovery;
    if (disc && disc.PinnedLat !== null && disc.PinnedLng !== null) {
      return { Latitude: disc.PinnedLat, Longitude: disc.PinnedLng };
    }

    return this.pinnedPoint();
  });

  protected readonly distanceToPinMeters = computed<number | null>(() => {
    const pin = this.activeRoundPin();
    const pos = this.userPosition();
    if (pin === null || pos === null) {
      return null;
    }

    return haversineDistanceMeters(pin, pos);
  });

  protected readonly isWithinRange = computed<boolean>(() => {
    const dist = this.distanceToPinMeters();
    return dist !== null && dist <= MAX_GPS_TO_PIN_METERS;
  });

  protected readonly canSubmitReciprocalClaim = computed<boolean>(() => {
    const round = this.openRound();
    const disc = round?.Discovery;
    if (!round || round.MyRole !== 'seeker' || !disc) {
      return false;
    }

    if (disc.MyClaim?.Status === ClaimStatus.ManualReview) {
      return false;
    }

    if (disc.Status === DiscoveryStatus.OpenForDiscovery) {
      return true;
    }

    return disc.Status === DiscoveryStatus.ClaimPending && Boolean(disc.MyClaim?.CanRetry);
  });

  protected readonly hasPendingMeeting = computed<boolean>(() => {
    const journey = this.activeJourney();
    if (!journey) {
      return false;
    }

    return journey.Meetings.some((item) => item.Status === MeetingStatus.Proposed);
  });

  public ngOnInit(): void {
    this.journeys.clearError();
    const defaultRegion = this.auth.currentUser()?.Profile?.CoarseRegionLabel;
    if (defaultRegion) {
      this.reciprocalForm.patchValue({ coarseRegionLabel: defaultRegion });
    }

    forkJoin({
      categories: this.discoveries.loadCategories(),
      journeys: this.journeys.loadJourneys(),
    })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: ({ journeys }) => {
          if (journeys.length > 0) {
            const requestedUuid = this._route.snapshot.queryParamMap.get('journey');
            const target =
              (requestedUuid ? journeys.find((item) => item.Uuid === requestedUuid) : null) ??
              journeys[0];
            this.selectJourney(target);
          }
        },
        error: () => {
          // Handled by facade error signals.
        },
      });
  }

  protected onSelectJourney(journey: Journey): void {
    this.statusBanner.set(null);
    this.selectJourney(journey);
  }

  protected onRefreshJourney(): void {
    const current = this.activeJourney();
    if (!current) {
      return;
    }

    this.journeys
      .reloadJourney(current.Uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (fresh) => {
          if (fresh.Chat.CanUse) {
            this.loadMessagesFor(fresh.Uuid);
          }
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onPinChanged(point: GeoPoint): void {
    this.pinnedPoint.set(point);
    this.gpsError.set(null);
  }

  protected onMeetingPinChanged(point: GeoPoint): void {
    this.meetingPin.set(point);
    this.gpsError.set(null);
  }

  protected onCaptureGps(): void {
    this.gpsError.set(null);
    this.isLocating.set(true);

    this.geo
      .captureForegroundPosition()
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (position) => {
          this.userPosition.set(position);
          const pt: GeoPoint = { Latitude: position.Latitude, Longitude: position.Longitude };
          this.mapCenter.set(pt);
          if (this.pinnedPoint() === null) {
            this.pinnedPoint.set(pt);
          }
          this.isLocating.set(false);
        },
        error: (err: Error) => {
          this.gpsError.set(err.message);
          this.isLocating.set(false);
        },
      });
  }

  protected onSimulateGpsAtPin(): void {
    const pin = this.activeRoundPin();
    if (pin === null || !this.geo.supportsDevSimulation) {
      return;
    }

    this.gpsError.set(null);
    this.userPosition.set(this.geo.createSimulatedPosition(pin.Latitude, pin.Longitude));
  }

  protected onPhotoReady(file: File | null): void {
    this.gpsError.set(null);
    this.selectedPhoto.set(file);
  }

  protected onCreateReciprocalDraft(): void {
    const journey = this.activeJourney();
    const pin = this.pinnedPoint();

    if (!journey || pin === null) {
      this.gpsError.set('Tap anywhere on the map to set your private pickup pin first.');
      return;
    }

    if (this.reciprocalForm.invalid || this.journeys.isLoading()) {
      this.reciprocalForm.markAllAsTouched();
      return;
    }

    this.statusBanner.set(null);
    const raw = this.reciprocalForm.getRawValue();

    this.journeys
      .createReciprocalDraft({
        JourneyUuid: journey.Uuid,
        CoarseRegionLabel: raw.coarseRegionLabel,
        CoarseRegionCode: null,
        Category: raw.category,
        Title: raw.title,
        Hint: raw.hint.trim().length > 0 ? raw.hint.trim() : null,
        PolicyAttested: raw.policyAttested,
        PinnedLat: pin.Latitude,
        PinnedLng: pin.Longitude,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set(
            'Private draft saved. Capture live GPS and your private placement photo to release it to your partner.'
          );
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onSubmitReciprocalPlacement(): void {
    const journey = this.activeJourney();
    const disc = this.openRound()?.Discovery;
    const pin = this.activeRoundPin();
    const pos = this.userPosition();
    const photo = this.selectedPhoto();

    if (!journey || !disc || pin === null || pos === null || photo === null) {
      this.gpsError.set('Capture GPS at the pin and attach a fresh photograph first.');
      return;
    }

    this.statusBanner.set(null);

    this.journeys
      .submitReciprocalPlacement(journey.Uuid, {
        DiscoveryUuid: disc.Uuid,
        PinnedLat: pin.Latitude,
        PinnedLng: pin.Longitude,
        CapturedLat: pos.Latitude,
        CapturedLng: pos.Longitude,
        GpsAccuracyMeters: pos.AccuracyMeters,
        Photo: photo,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.selectedPhoto.set(null);
          this.userPosition.set(null);
          this._cameraCapture()?.reset();
          this.statusBanner.set(
            'Private reciprocal object placed! Only your partner can see the pickup pin.'
          );
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onSubmitReciprocalClaim(): void {
    const journey = this.activeJourney();
    const disc = this.openRound()?.Discovery;
    const pos = this.userPosition();
    const photo = this.selectedPhoto();

    if (!journey || !disc || pos === null || photo === null) {
      this.gpsError.set('Capture GPS at the pickup spot and attach a fresh photograph first.');
      return;
    }

    this.statusBanner.set(null);
    this.isClaimLocked.set(true);

    this.journeys
      .submitReciprocalClaim(journey.Uuid, {
        DiscoveryUuid: disc.Uuid,
        CapturedLat: pos.Latitude,
        CapturedLng: pos.Longitude,
        GpsAccuracyMeters: pos.AccuracyMeters,
        Photo: photo,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (updated) => {
          this.selectedPhoto.set(null);
          this._cameraCapture()?.reset();
          this.isClaimLocked.set(false);

          if (updated.CompletedCyclesCount > journey.CompletedCyclesCount) {
            this.userPosition.set(null);
            this.statusBanner.set(
              `Reciprocal Cycle ${updated.CompletedCyclesCount} complete! Voluntary post-cycle choices are now unlocked.`
            );
            if (updated.Chat.CanUse) {
              this.loadMessagesFor(updated.Uuid);
            }
          } else {
            this.statusBanner.set('Reciprocal proof submitted. Check your round status below.');
          }
        },
        error: () => {
          this.isClaimLocked.set(false);
        },
      });
  }

  protected onConsentChat(): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .consentChat(journey.Uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (updated) => {
          if (updated.Chat.CanUse) {
            this.statusBanner.set('Mutual consent confirmed — plain-text chat is now open.');
            this.loadMessagesFor(updated.Uuid);
          } else {
            this.statusBanner.set('Chat invitation sent. Waiting for your partner to opt in.');
          }
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onChatDraftChange(value: string): void {
    if (value.length > 0 && this.chatPolicyWarning() !== null) {
      this.chatPolicyWarning.set(null);
    }
    this.chatDraft.set(value);
  }

  protected onSendMessage(): void {
    const journey = this.activeJourney();
    const raw = this.chatDraft().trim();

    if (!journey || raw.length === 0 || this.journeys.isSendingMessage()) {
      return;
    }

    const violation = detectForbiddenChatContent(raw);
    if (violation !== null) {
      this.chatDraft.set('');
      this.chatPolicyWarning.set(violation);
      return;
    }

    this.chatPolicyWarning.set(null);

    this.journeys
      .sendMessage(journey.Uuid, raw)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.chatDraft.set('');
        },
        error: (err: Error) => {
          this.chatDraft.set('');
          this.chatPolicyWarning.set(
            `${err.message} Your message was cleared — please try again.`
          );
        },
      });
  }

  protected onProposeNextCycle(): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .proposeNextCycle(journey.Uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Next discovery cycle proposed. Waiting for your partner to accept.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onAcceptNextCycle(): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .acceptNextCycle(journey.Uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('New discovery cycle started! Your partner places the next object.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onProposeMeeting(): void {
    const journey = this.activeJourney();
    const pin = this.meetingPin();

    if (!journey || pin === null) {
      this.gpsError.set('Tap a public meeting location on the map first.');
      return;
    }

    if (this.meetingForm.invalid || this.journeys.isLoading()) {
      this.meetingForm.markAllAsTouched();
      return;
    }

    const raw = this.meetingForm.getRawValue();
    this.statusBanner.set(null);

    this.journeys
      .proposeMeeting({
        JourneyUuid: journey.Uuid,
        PlaceLabel: raw.placeLabel,
        PublicLat: pin.Latitude,
        PublicLng: pin.Longitude,
        ScheduledFor: new Date(raw.scheduledFor).toISOString(),
        Note: raw.note.trim().length > 0 ? raw.note.trim() : null,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.showFindMeComposer.set(false);
          this.meetingPin.set(null);
          this.meetingForm.reset({ placeLabel: '', scheduledFor: '', note: '' });
          this.statusBanner.set('Find Me invitation sent. Waiting for your partner\'s response.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onRespondMeeting(meetingUuid: string, decision: 'accept' | 'decline' | 'cancel'): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .respondMeeting(journey.Uuid, meetingUuid, decision)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          const msg =
            decision === 'accept'
              ? 'Find Me meeting accepted!'
              : decision === 'decline'
                ? 'Find Me invitation declined.'
                : 'Find Me invitation cancelled.';
          this.statusBanner.set(msg);
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onPauseJourney(): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .pauseJourney(journey.Uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.journeys.clearMessages();
          this.statusBanner.set('Journey paused. Chat and new actions are temporarily suspended.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onResumeJourney(): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .resumeJourney(journey.Uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (resumed) => {
          this.statusBanner.set('Journey resumed.');
          if (resumed.Chat.CanUse) {
            this.loadMessagesFor(resumed.Uuid);
          }
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onCloseJourney(): void {
    const journey = this.activeJourney();
    if (!journey) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys
      .closeJourney(journey.Uuid, 'Closed peacefully by participant.')
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.journeys.clearMessages();
          this.statusBanner.set('Journey closed. Any active pickup access has been revoked.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected getInitial(name: string | undefined): string {
    const clean = (name ?? '').trim();
    return clean.length > 0 ? clean[0].toUpperCase() : 'S';
  }

  protected formatJourneyStatus(status: JourneyStatus): string {
    const labels: Readonly<Record<JourneyStatus, string>> = {
      [JourneyStatus.ReciprocalRoundOpen]: 'Reciprocal round active',
      [JourneyStatus.MinimumCycleComplete]: 'Cycle complete',
      [JourneyStatus.ActiveConnected]: 'Connected',
      [JourneyStatus.Paused]: 'Paused',
      [JourneyStatus.Closed]: 'Closed',
    };

    return labels[status];
  }

  protected formatMeetingStatus(status: MeetingStatus): string {
    const labels: Readonly<Record<MeetingStatus, string>> = {
      [MeetingStatus.Proposed]: 'Proposed',
      [MeetingStatus.Accepted]: 'Accepted',
      [MeetingStatus.Declined]: 'Declined',
      [MeetingStatus.Cancelled]: 'Cancelled',
    };

    return labels[status];
  }

  private selectJourney(journey: Journey): void {
    this.selectedJourneyUuid.set(journey.Uuid);
    this.pinnedPoint.set(null);
    this.userPosition.set(null);
    this.selectedPhoto.set(null);
    this.isClaimLocked.set(false);
    this.showFindMeComposer.set(false);
    this.meetingPin.set(null);
    this.gpsError.set(null);
    this._cameraCapture()?.reset();

    if (journey.Chat.CanUse) {
      this.loadMessagesFor(journey.Uuid);
    } else {
      this.journeys.clearMessages();
    }
  }

  private loadMessagesFor(journeyUuid: string): void {
    this.journeys
      .loadMessages(journeyUuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        error: () => {
          // Handled by facade error signal.
        },
      });
  }
}
