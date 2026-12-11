import { Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { forkJoin } from 'rxjs';
import { AuthFacadeService } from '../../core/services/auth-facade.service';

const ALLOWED_PHOTO_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const MAX_PHOTO_BYTES = 5 * 1024 * 1024;
const MAX_PROFILE_PHOTOS = 3;

@Component({
  selector: 'app-me-profile',
  standalone: true,
  imports: [ReactiveFormsModule],
  templateUrl: './me-profile.component.html',
})
export class MeProfileComponent implements OnInit {
  private readonly _fb = inject(FormBuilder);
  private readonly _router = inject(Router);
  private readonly _destroyRef = inject(DestroyRef);
  protected readonly auth = inject(AuthFacadeService);

  protected readonly statusBanner = signal<string | null>(null);
  protected readonly localPhotoError = signal<string | null>(null);
  protected readonly canUploadMore = computed<boolean>(() => {
    const photosCount = this.auth.currentUser()?.Profile?.Photos.length ?? 0;
    return photosCount < MAX_PROFILE_PHOTOS;
  });

  protected readonly form = this._fb.nonNullable.group({
    displayName: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(60)]],
    coarseRegionCode: ['PT-PORTO', [Validators.required]],
    bio: ['', [Validators.maxLength(500)]],
    interestsText: [''],
  });

  public ngOnInit(): void {
    this.auth.clearError();

    forkJoin({
      regions: this.auth.loadRegions(),
      user: this.auth.loadCurrentUser(),
    })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe(({ user }) => {
        if (user === null) {
          void this._router.navigate(['/login']);
          return;
        }

        if (user.Profile !== null) {
          this.form.patchValue({
            displayName: user.Profile.DisplayName,
            coarseRegionCode: user.Profile.CoarseRegionCode,
            bio: user.Profile.Bio ?? '',
            interestsText: user.Profile.Interests.join(', '),
          });
        }
      });
  }

  protected onSaveProfile(): void {
    if (this.form.invalid || this.auth.isLoading()) {
      this.form.markAllAsTouched();
      return;
    }

    this.statusBanner.set(null);
    const raw = this.form.getRawValue();
    const interests = raw.interestsText
      .split(',')
      .map((item) => item.trim())
      .filter((item) => item.length > 0)
      .slice(0, 8);

    this.auth
      .updateProfile({
        DisplayName: raw.displayName,
        Bio: raw.bio.trim().length > 0 ? raw.bio.trim() : null,
        Interests: interests,
        CoarseRegionCode: raw.coarseRegionCode,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Profile updated.');
        },
        error: () => {
          // Handled by AuthFacadeService errorMessage signal.
        },
      });
  }

  protected onPhotoSelected(event: Event): void {
    this.localPhotoError.set(null);
    this.statusBanner.set(null);

    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0] ?? null;

    if (input !== null) {
      input.value = '';
    }

    if (file === null) {
      return;
    }

    if (!ALLOWED_PHOTO_TYPES.has(file.type)) {
      this.localPhotoError.set('Please select a JPEG, PNG, or WebP image.');
      return;
    }

    if (file.size > MAX_PHOTO_BYTES) {
      this.localPhotoError.set('Photo must be 5 MB or smaller.');
      return;
    }

    this.auth
      .uploadPhoto(file)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Photo added (metadata stripped automatically).');
        },
        error: () => {
          // Handled by AuthFacadeService errorMessage signal.
        },
      });
  }

  protected onDeletePhoto(photoUuid: string): void {
    this.statusBanner.set(null);

    this.auth
      .deletePhoto(photoUuid)
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          this.statusBanner.set('Photo removed.');
        },
        error: () => {
          // Handled by AuthFacadeService errorMessage signal.
        },
      });
  }

  protected onLogout(): void {
    this.auth
      .logout()
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe(() => {
        void this._router.navigate(['/login']);
      });
  }
}
