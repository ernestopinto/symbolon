import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { forkJoin, switchMap } from 'rxjs';
import { DiscoveryStatus, ObjectCategory } from '../../core/models/discovery.enums';
import { IssuerDiscovery } from '../../core/models/discovery.entity';
import { GeoPoint, GeoPosition, haversineDistanceMeters } from '../../core/models/geo.entity';
import { AuthFacadeService } from '../../core/services/auth-facade.service';
import { DiscoveryFacadeService } from '../../core/services/discovery-facade.service';
import { GeolocationService } from '../../core/services/geolocation.service';
import { JourneyFacadeService } from '../../core/services/journey-facade.service';
import { CameraCaptureComponent } from '../../shared/capture/camera-capture.component';
import { SymbolonMapComponent } from '../../shared/maps/symbolon-map.component';

const ACTIVE_STATUSES = new Set<string>([
  DiscoveryStatus.Draft,
  DiscoveryStatus.PendingValidation,
  DiscoveryStatus.ApprovedWaitingRelease,
  DiscoveryStatus.OpenForDiscovery,
  DiscoveryStatus.ClaimPending,
  DiscoveryStatus.AwaitingInterpretation,
  DiscoveryStatus.AwaitingIssuerDecision,
]);

const MAX_GPS_TO_PIN_METERS = 75;

@Component({
  selector: 'app-issue',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, SymbolonMapComponent, CameraCaptureComponent],
  templateUrl: './issue.component.html',
})
export class IssueComponent implements OnInit {
  private readonly _fb = inject(FormBuilder);
  private readonly _destroyRef = inject(DestroyRef);
  private readonly _router = inject(Router);
  protected readonly auth = inject(AuthFacadeService);
  protected readonly discoveries = inject(DiscoveryFacadeService);
  protected readonly journeys = inject(JourneyFacadeService);
  protected readonly geo = inject(GeolocationService);

  protected readonly DiscoveryStatus = DiscoveryStatus;

  protected readonly pinnedPoint = signal<GeoPoint | null>(null);
  protected readonly mapCenter = signal<GeoPoint | null>(null);
  protected readonly userPosition = signal<GeoPosition | null>(null);
  protected readonly selectedPhoto = signal<File | null>(null);
  protected readonly gpsError = signal<string | null>(null);
  protected readonly isLocating = signal<boolean>(false);
  protected readonly statusBanner = signal<string | null>(null);

  protected readonly activeDiscovery = computed<IssuerDiscovery | null>(() => {
    return (
      this.discoveries
        .myDiscoveries()
        .find((item) => ACTIVE_STATUSES.has(item.Status)) ?? null
    );
  });

  protected readonly pastDiscoveries = computed<readonly IssuerDiscovery[]>(() =>
    this.discoveries
      .myDiscoveries()
      .filter((item) => !ACTIVE_STATUSES.has(item.Status))
      .slice(0, 5)
  );

  protected readonly gpsDistanceToPinMeters = computed<number | null>(() => {
    const pin = this.pinnedPoint();
    const pos = this.userPosition();
    if (pin === null || pos === null) {
      return null;
    }

    return haversineDistanceMeters(pin, pos);
  });

  protected readonly isGpsNearPin = computed<boolean>(() => {
    const distance = this.gpsDistanceToPinMeters();
    return distance !== null && distance <= MAX_GPS_TO_PIN_METERS;
  });

  protected readonly draftForm = this._fb.nonNullable.group({
    coarseRegionLabel: ['Porto region', [Validators.required, Validators.minLength(2), Validators.maxLength(100)]],
    category: [ObjectCategory.CeramicCraft as ObjectCategory, [Validators.required]],
    title: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(80)]],
    hint: ['', [Validators.maxLength(240)]],
    requiresInterpretation: [true],
    policyAttested: [false, [Validators.requiredTrue]],
  });

  public ngOnInit(): void {
    this.discoveries.clearError();

    const defaultRegion = this.auth.currentUser()?.Profile?.CoarseRegionLabel;
    if (defaultRegion) {
      this.draftForm.patchValue({ coarseRegionLabel: defaultRegion });
    }

    forkJoin({
      categories: this.discoveries.loadCategories(),
      mine: this.discoveries.loadMyDiscoveries(),
    })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          const active = this.activeDiscovery();
          if (active !== null && active.PinnedLat !== null && active.PinnedLng !== null) {
            const existingPin: GeoPoint = {
              Latitude: active.PinnedLat,
              Longitude: active.PinnedLng,
            };
            this.pinnedPoint.set(existingPin);
            this.mapCenter.set(existingPin);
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

  protected onLocateMe(): void {
    this.gpsError.set(null);
    this.isLocating.set(true);

    this.geo
      .captureForegroundPosition()
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (position) => {
          this.userPosition.set(position);
          const point: GeoPoint = { Latitude: position.Latitude, Longitude: position.Longitude };
          this.mapCenter.set(point);
          if (this.pinnedPoint() === null) {
            this.pinnedPoint.set(point);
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
    const pin = this.pinnedPoint();
    if (pin === null || !this.geo.supportsDevSimulation) {
      return;
    }

    this.gpsError.set(null);
    this.userPosition.set(this.geo.createSimulatedPosition(pin.Latitude, pin.Longitude));
  }

  protected onCreateDraft(): void {
    const pin = this.pinnedPoint();
    if (pin === null) {
      this.gpsError.set('Tap anywhere on the map to place your pickup pin first.');
      return;
    }

    if (this.draftForm.invalid || this.discoveries.isLoading()) {
      this.draftForm.markAllAsTouched();
      return;
    }

    this.statusBanner.set(null);
    this.gpsError.set(null);
    const raw = this.draftForm.getRawValue();
    const userRegionCode =
      this.auth.currentUser()?.Profile?.CoarseRegionLabel === raw.coarseRegionLabel.trim()
        ? (this.auth.currentUser()?.Profile?.CoarseRegionCode ?? null)
        : null;

    this.discoveries
      .createDraft({
        CoarseRegionLabel: raw.coarseRegionLabel,
        CoarseRegionCode: userRegionCode,
        Category: raw.category,
        Title: raw.title,
        Hint: raw.hint.trim().length > 0 ? raw.hint.trim() : null,
        RequiresInterpretation: raw.requiresInterpretation,
        PolicyAttested: raw.policyAttested,
        PinnedLat: pin.Latitude,
        PinnedLng: pin.Longitude,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set(
            'Draft saved. Now verify your live GPS at the pin and attach your private placement photo.'
          );
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onPhotoReady(file: File | null): void {
    this.gpsError.set(null);
    this.selectedPhoto.set(file);
  }

  protected onSubmitPlacement(): void {
    const active = this.activeDiscovery();
    const pin = this.pinnedPoint();
    const pos = this.userPosition();
    const photo = this.selectedPhoto();

    if (active === null || pin === null || pos === null || photo === null) {
      this.gpsError.set('Drop a pickup pin, capture foreground GPS, and attach a fresh photo first.');
      return;
    }

    this.statusBanner.set(null);
    this.gpsError.set(null);

    this.discoveries
      .submitPlacementWithNonce({
        DiscoveryUuid: active.Uuid,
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
          this.statusBanner.set(
            'Placement confirmed — your discovery is now Open for Discovery! Raw evidence remains private.'
          );
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected formatStatus(status: DiscoveryStatus): string {
    const labels: Readonly<Record<DiscoveryStatus, string>> = {
      [DiscoveryStatus.Draft]: 'Draft',
      [DiscoveryStatus.PendingValidation]: 'Pending review',
      [DiscoveryStatus.Rejected]: 'Rejected',
      [DiscoveryStatus.ApprovedWaitingRelease]: 'Waiting release',
      [DiscoveryStatus.OpenForDiscovery]: 'Open for discovery',
      [DiscoveryStatus.ClaimPending]: 'Claim pending',
      [DiscoveryStatus.AwaitingInterpretation]: 'Awaiting interpretation',
      [DiscoveryStatus.AwaitingIssuerDecision]: 'Awaiting your decision',
      [DiscoveryStatus.Accepted]: 'Accepted',
      [DiscoveryStatus.Dismissed]: 'Dismissed',
      [DiscoveryStatus.Suspended]: 'Suspended',
      [DiscoveryStatus.Expired]: 'Expired',
      [DiscoveryStatus.Cancelled]: 'Cancelled',
    };

    return labels[status];
  }

  protected getInitial(name: string | undefined): string {
    const clean = (name ?? '').trim();
    return clean.length > 0 ? clean[0].toUpperCase() : 'S';
  }

  protected onDecideDiscovery(discoveryUuid: string, decision: 'accept' | 'dismiss'): void {
    this.statusBanner.set(null);
    this.journeys.clearError();

    this.journeys
      .decideDiscovery(discoveryUuid, decision)
      .pipe(
        switchMap((result) =>
          this.discoveries.loadMyDiscoveries().pipe(
            switchMap(() => (result.Journey ? [result.Journey] : [null]))
          )
        ),
        takeUntilDestroyed(this._destroyRef)
      )
      .subscribe({
        next: (journey) => {
          if (journey !== null) {
            void this._router.navigate(['/journeys']);
            return;
          }

          this.statusBanner.set(
            'Discovery closed. The finder keeps the object and no journey was started.'
          );
        },
        error: () => {
          // Handled by journey facade error signal.
        },
      });
  }

  protected onCancelDiscovery(discoveryUuid: string): void {
    this.statusBanner.set(null);

    this.discoveries
      .cancelDiscovery(discoveryUuid, 'Cancelled by issuer from POC app.')
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.pinnedPoint.set(null);
          this.selectedPhoto.set(null);
          this.statusBanner.set('Discovery cancelled. You can issue a new object whenever ready.');
          this.draftForm.reset({
            coarseRegionLabel: this.auth.currentUser()?.Profile?.CoarseRegionLabel ?? 'Porto region',
            category: ObjectCategory.CeramicCraft,
            title: '',
            hint: '',
            requiresInterpretation: true,
            policyAttested: false,
          });
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }
}
