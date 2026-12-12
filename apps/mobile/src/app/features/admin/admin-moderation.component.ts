import { Component, DestroyRef, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { forkJoin } from 'rxjs';
import { DiscoveryFacadeService } from '../../core/services/discovery-facade.service';

@Component({
  selector: 'app-admin-moderation',
  standalone: true,
  templateUrl: './admin-moderation.component.html',
})
export class AdminModerationComponent implements OnInit {
  private readonly _destroyRef = inject(DestroyRef);
  protected readonly discoveries = inject(DiscoveryFacadeService);

  protected readonly statusBanner = signal<string | null>(null);
  protected readonly rejectReasonByUuid = signal<Readonly<Record<string, string>>>({});

  public ngOnInit(): void {
    this.discoveries.clearError();

    forkJoin({
      placements: this.discoveries.loadPendingModeration(),
      claims: this.discoveries.loadPendingClaims(),
    })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected getReason(uuid: string): string {
    return this.rejectReasonByUuid()[uuid] ?? '';
  }

  protected onReasonInput(uuid: string, event: Event): void {
    const input = event.target as HTMLInputElement | null;
    const value = input?.value ?? '';
    this.rejectReasonByUuid.set({
      ...this.rejectReasonByUuid(),
      [uuid]: value,
    });
  }

  protected onApprove(uuid: string): void {
    this.statusBanner.set(null);

    this.discoveries
      .approveDiscovery(uuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: (updated) => {
          this.statusBanner.set(`Placement approved (${updated.Status}).`);
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onReject(uuid: string): void {
    const reason = this.getReason(uuid).trim();
    if (reason.length < 5) {
      this.statusBanner.set('Please enter a short rejection reason (at least 5 characters).');
      return;
    }

    this.statusBanner.set(null);

    this.discoveries
      .rejectDiscovery(uuid, reason)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Placement rejected.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onApproveClaim(claimUuid: string): void {
    this.statusBanner.set(null);

    this.discoveries
      .approveClaim(claimUuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Claim manually verified and finder committed.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected onRejectClaim(claimUuid: string): void {
    const reason = this.getReason(claimUuid).trim();
    if (reason.length < 5) {
      this.statusBanner.set('Please enter a short rejection reason (at least 5 characters).');
      return;
    }

    this.statusBanner.set(null);

    this.discoveries
      .rejectClaim(claimUuid, reason)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Claim rejected and discovery suspended pending spot check.');
        },
        error: () => {
          // Handled by facade error signal.
        },
      });
  }

  protected getMetric(summary: Readonly<Record<string, unknown>>, key: string): string {
    const val = summary[key];
    return typeof val === 'number' || typeof val === 'string' ? String(val) : '—';
  }
}
