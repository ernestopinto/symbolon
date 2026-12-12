import { Component, DestroyRef, OnInit, computed, inject, signal, viewChild } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { switchMap } from 'rxjs';
import { ClaimStatus, DiscoveryEntryStatus, DiscoveryStatus } from '../../core/models/discovery.enums';
import { SeekerSearch } from '../../core/models/discovery.entity';
import { filterInterpretationText } from '../../core/helpers/text-filter.helper';
import { GeoPoint, GeoPosition, haversineDistanceMeters } from '../../core/models/geo.entity';
import { GeolocationService } from '../../core/services/geolocation.service';
import { JourneyFacadeService } from '../../core/services/journey-facade.service';
import { SeekerFacadeService } from '../../core/services/seeker-facade.service';
import { CameraCaptureComponent } from '../../shared/capture/camera-capture.component';
import { SymbolonMapComponent } from '../../shared/maps/symbolon-map.component';

const MAX_GPS_TO_PIN_METERS = 75;

@Component({
  selector: 'app-seek',
  standalone: true,
  imports: [FormsModule, RouterLink, SymbolonMapComponent, CameraCaptureComponent],
  templateUrl: './seek.component.html',
})
export class SeekComponent implements OnInit {
  private readonly _destroyRef = inject(DestroyRef);
  private readonly _cameraCapture = viewChild(CameraCaptureComponent);
  protected readonly seeker = inject(SeekerFacadeService);
  protected readonly journeys = inject(JourneyFacadeService);
  protected readonly geo = inject(GeolocationService);

  protected readonly ClaimStatus = ClaimStatus;
  protected readonly DiscoveryEntryStatus = DiscoveryEntryStatus;
  protected readonly DiscoveryStatus = DiscoveryStatus;

  protected readonly selectedEntryUuid = signal<string | null>(null);
  protected readonly userPosition = signal<GeoPosition | null>(null);
  protected readonly selectedPhoto = signal<File | null>(null);
  protected readonly gpsError = signal<string | null>(null);
  protected readonly isLocating = signal<boolean>(false);
  protected readonly isSubmittedLock = signal<boolean>(false);
  protected readonly statusBanner = signal<string | null>(null);
  protected readonly interpretationDrafts = signal<Readonly<Record<string, string>>>({});
  protected readonly interpretationFilterNote = signal<string | null>(null);

  protected readonly focusedSearch = computed<SeekerSearch | null>(() => {
    const active = this.seeker.activeSearches();
    if (active.length === 0) {
      return null;
    }

    const chosen = this.selectedEntryUuid();
    return active.find((item) => item.EntryUuid === chosen) ?? active[0];
  });

  protected readonly focusedPin = computed<GeoPoint | null>(() => {
    const discovery = this.focusedSearch()?.Discovery;
    if (!discovery || discovery.PinnedLat === null || discovery.PinnedLng === null) {
      return null;
    }

    return { Latitude: discovery.PinnedLat, Longitude: discovery.PinnedLng };
  });

  protected readonly distanceToPinMeters = computed<number | null>(() => {
    const pin = this.focusedPin();
    const pos = this.userPosition();
    if (pin === null || pos === null) {
      return null;
    }

    return haversineDistanceMeters(pin, pos);
  });

  protected readonly isWithinClaimRange = computed<boolean>(() => {
    const distance = this.distanceToPinMeters();
    return distance !== null && distance <= MAX_GPS_TO_PIN_METERS;
  });

  protected readonly canSubmitProof = computed<boolean>(() => {
    const active = this.focusedSearch();
    if (!active?.Discovery) {
      return false;
    }

    const claim = active.MyClaim;
    if (claim?.Status === ClaimStatus.ManualReview) {
      return false;
    }

    if (active.Discovery.Status === DiscoveryStatus.OpenForDiscovery) {
      return true;
    }

    return active.Discovery.Status === DiscoveryStatus.ClaimPending && Boolean(claim?.CanRetry);
  });

  protected readonly isControlsDisabled = computed<boolean>(
    () => this.seeker.isLoading() || this.isSubmittedLock()
  );

  protected readonly isSubmitDisabled = computed<boolean>(
    () =>
      this.isControlsDisabled() ||
      this.userPosition() === null ||
      this.selectedPhoto() === null ||
      !this.isWithinClaimRange()
  );

  public ngOnInit(): void {
    this.seeker.clearError();
    this.seeker
      .loadSearches()
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          const first = this.seeker.activeSearches()[0];
          if (first) {
            this.selectedEntryUuid.set(first.EntryUuid);
          }
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onSelectActiveSearch(entryUuid: string): void {
    this.selectedEntryUuid.set(entryUuid);
    this.selectedPhoto.set(null);
    this.userPosition.set(null);
    this.isSubmittedLock.set(false);
    this._cameraCapture()?.reset();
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
          this.isLocating.set(false);
        },
        error: (err: Error) => {
          this.gpsError.set(err.message);
          this.isLocating.set(false);
        },
      });
  }

  protected onSimulateGpsAtPin(): void {
    const pin = this.focusedPin();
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

  protected onSubmitClaim(): void {
    const search = this.focusedSearch();
    const pos = this.userPosition();
    const photo = this.selectedPhoto();

    if (!search?.Discovery || pos === null || photo === null) {
      this.gpsError.set('Capture your foreground GPS at the spot and attach a fresh photograph first.');
      return;
    }

    this.statusBanner.set(null);
    this.gpsError.set(null);
    this.isSubmittedLock.set(true);

    this.seeker
      .submitClaimWithNonce({
        DiscoveryUuid: search.Discovery.Uuid,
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

          if (updated.MyClaim?.IsWinner) {
            this.userPosition.set(null);
            this.isSubmittedLock.set(false);
            this.statusBanner.set(
              'Successful discovery! Your GPS and photograph checks passed and the object is now yours.'
            );
          } else if (updated.MyClaim?.Status === ClaimStatus.NeedsRetry) {
            this.isSubmittedLock.set(false);
            this.statusBanner.set(
              updated.MyClaim.DecisionReason ??
                'Please capture a clearer photo from a closer angle and try again.'
            );
          } else if (updated.MyClaim?.Status === ClaimStatus.ManualReview) {
            this.statusBanner.set(
              'Your discovery proof has been queued for quick manual review.'
            );
          } else if (updated.MyClaim?.Status === ClaimStatus.Rejected) {
            this.isSubmittedLock.set(false);
            this.statusBanner.set(
              updated.MyClaim.DecisionReason ?? 'This photograph could not be accepted.'
            );
          }
        },
        error: () => {
          this.isSubmittedLock.set(false);
        },
      });
  }

  protected onWithdraw(discoveryUuid: string): void {
    this.statusBanner.set(null);

    this.seeker
      .withdraw(discoveryUuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.selectedPhoto.set(null);
          this.statusBanner.set('You left this search. Exact spot access has been revoked.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected getInterpretationDraft(discoveryUuid: string): string {
    return this.interpretationDrafts()[discoveryUuid] ?? '';
  }

  protected onInterpretationChange(discoveryUuid: string, value: string): void {
    this.interpretationFilterNote.set(null);
    this.interpretationDrafts.set({
      ...this.interpretationDrafts(),
      [discoveryUuid]: value,
    });
  }

  protected onInterpretationBlur(discoveryUuid: string): void {
    const raw = this.getInterpretationDraft(discoveryUuid);
    if (raw.trim().length === 0) {
      return;
    }

    const filtered = filterInterpretationText(raw);
    if (filtered.WasFiltered) {
      this.interpretationDrafts.set({
        ...this.interpretationDrafts(),
        [discoveryUuid]: filtered.CleanText,
      });
      this.interpretationFilterNote.set(
        'Links, emails, handles, phone numbers, or markup were automatically removed.'
      );
    }
  }

  protected onSubmitInterpretation(discoveryUuid: string): void {
    const filtered = filterInterpretationText(this.getInterpretationDraft(discoveryUuid));
    if (filtered.WasFiltered) {
      this.interpretationDrafts.set({
        ...this.interpretationDrafts(),
        [discoveryUuid]: filtered.CleanText,
      });
      this.interpretationFilterNote.set(
        'Links, emails, handles, phone numbers, or markup were automatically removed.'
      );
    }

    if (filtered.CleanText.length < 3 || this.journeys.isLoading()) {
      return;
    }

    this.statusBanner.set(null);
    this.journeys.clearError();

    this.journeys
      .submitInterpretation(discoveryUuid, filtered.CleanText)
      .pipe(
        switchMap(() => this.seeker.loadSearches()),
        takeUntilDestroyed(this._destroyRef)
      )
      .subscribe({
        next: () => {
          const updated = { ...this.interpretationDrafts() };
          delete updated[discoveryUuid];
          this.interpretationDrafts.set(updated);
          this.statusBanner.set(
            'Interpretation sent. Waiting for the issuer to decide whether to begin a journey.'
          );
        },
        error: () => {
          // Handled by journey facade error signal.
        },
      });
  }

  protected getInitial(name: string | undefined): string {
    const clean = (name ?? '').trim();
    return clean.length > 0 ? clean[0].toUpperCase() : 'S';
  }

  protected formatPastStatus(status: DiscoveryEntryStatus): string {
    const map: Readonly<Record<DiscoveryEntryStatus, string>> = {
      [DiscoveryEntryStatus.Enrolled]: 'Searching',
      [DiscoveryEntryStatus.Withdrawn]: 'Withdrawn',
      [DiscoveryEntryStatus.ClosedWinner]: 'Successful discovery',
      [DiscoveryEntryStatus.ClosedOtherClaimed]: 'Found by another seeker',
    };

    return map[status];
  }
}
