import { Component, DestroyRef, OnInit, inject } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthFacadeService } from '../../../core/services/auth-facade.service';

@Component({
  selector: 'app-register',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink],
  templateUrl: './register.component.html',
})
export class RegisterComponent implements OnInit {
  private readonly _fb = inject(FormBuilder);
  private readonly _router = inject(Router);
  private readonly _destroyRef = inject(DestroyRef);
  protected readonly auth = inject(AuthFacadeService);

  protected readonly form = this._fb.nonNullable.group({
    displayName: ['', [Validators.required, Validators.minLength(2), Validators.maxLength(60)]],
    email: ['', [Validators.required, Validators.email]],
    birthDate: ['', [Validators.required]],
    coarseRegionCode: ['PT-PORTO', [Validators.required]],
    bio: ['', [Validators.maxLength(500)]],
    interestsText: [''],
    password: ['', [Validators.required, Validators.minLength(10)]],
    passwordConfirmation: ['', [Validators.required]],
  });

  public ngOnInit(): void {
    this.auth.clearError();
    this.auth
      .loadRegions()
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        error: () => {
          // Non-blocking: default Porto option remains available.
        },
      });
  }

  protected onSubmit(): void {
    if (this.form.invalid || this.auth.isLoading()) {
      this.form.markAllAsTouched();
      return;
    }

    const raw = this.form.getRawValue();
    const interests = raw.interestsText
      .split(',')
      .map((item) => item.trim())
      .filter((item) => item.length > 0)
      .slice(0, 8);

    this.auth
      .register({
        Email: raw.email,
        Password: raw.password,
        PasswordConfirmation: raw.passwordConfirmation,
        DisplayName: raw.displayName,
        BirthDate: raw.birthDate,
        Bio: raw.bio.trim().length > 0 ? raw.bio.trim() : null,
        Interests: interests,
        CoarseRegionCode: raw.coarseRegionCode,
      })
      .pipe(takeUntilDestroyed(this._destroyRef))
      .subscribe({
        next: () => {
          void this._router.navigate(['/me']);
        },
        error: () => {
          // Handled by AuthFacadeService errorMessage signal.
        },
      });
  }
}
