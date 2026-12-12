import { Component, DestroyRef, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router, RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import { AuthFacadeService } from '../../core/services/auth-facade.service';
import { DiscoveryFacadeService } from '../../core/services/discovery-facade.service';
import { SeekerFacadeService } from '../../core/services/seeker-facade.service';

@Component({
  selector: 'app-discover',
  standalone: true,
  imports: [RouterLink],
  templateUrl: './discover.component.html',
})
export class DiscoverComponent implements OnInit {
  private readonly _destroyRef = inject(DestroyRef);
  private readonly _router = inject(Router);
  protected readonly auth = inject(AuthFacadeService);
  protected readonly discoveries = inject(DiscoveryFacadeService);
  protected readonly seeker = inject(SeekerFacadeService);

  protected readonly selectedRegion = signal<string>('');
  protected readonly joiningUuid = signal<string | null>(null);

  public ngOnInit(): void {
    this.discoveries.clearError();
    this.seeker.clearError();

    forkJoin({
      regions: this.auth.loadRegions(),
      items: this.discoveries.loadOpenDiscoveries(),
    })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onRegionChange(event: Event): void {
    const select = event.target as HTMLSelectElement | null;
    const regionCode = select?.value ?? '';
    this.selectedRegion.set(regionCode);

    this.discoveries
      .loadOpenDiscoveries(regionCode || undefined)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onJoinSearch(discoveryUuid: string): void {
    if (this.joiningUuid() !== null) {
      return;
    }

    this.joiningUuid.set(discoveryUuid);
    this.seeker
      .enroll(discoveryUuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.joiningUuid.set(null);
          void this._router.navigate(['/seek']);
        },
        error: () => {
          this.joiningUuid.set(null);
        },
      });
  }

  protected getInitial(name: string | undefined): string {
    const clean = (name ?? '').trim();
    return clean.length > 0 ? clean[0].toUpperCase() : 'S';
  }
}
