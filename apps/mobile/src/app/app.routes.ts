import { Routes } from '@angular/router';
import { authGuard } from './core/guards/auth.guard';
import { guestGuard } from './core/guards/guest.guard';
import { moderatorGuard } from './core/guards/moderator.guard';
import { LoginComponent } from './features/auth/login/login.component';
import { RegisterComponent } from './features/auth/register/register.component';
import { DiscoverComponent } from './features/discover/discover.component';
import { MeProfileComponent } from './features/me/me-profile.component';

export const routes: Routes = [
  {
    path: '',
    pathMatch: 'full',
    redirectTo: 'discover',
  },
  {
    path: 'login',
    component: LoginComponent,
    canActivate: [guestGuard],
  },
  {
    path: 'register',
    component: RegisterComponent,
    canActivate: [guestGuard],
  },
  {
    path: 'discover',
    component: DiscoverComponent,
    canActivate: [authGuard],
  },
  {
    path: 'issue',
    loadComponent: () =>
      import('./features/issue/issue.component').then((m) => m.IssueComponent),
    canActivate: [authGuard],
  },
  {
    path: 'seek',
    loadComponent: () =>
      import('./features/seek/seek.component').then((m) => m.SeekComponent),
    canActivate: [authGuard],
  },
  {
    path: 'journeys',
    loadComponent: () =>
      import('./features/journeys/journeys.component').then((m) => m.JourneysComponent),
    canActivate: [authGuard],
  },
  {
    path: 'me',
    component: MeProfileComponent,
    canActivate: [authGuard],
  },
  {
    path: 'admin/moderation',
    loadComponent: () =>
      import('./features/admin/admin-moderation.component').then(
        (m) => m.AdminModerationComponent
      ),
    canActivate: [authGuard, moderatorGuard],
  },
  {
    path: '**',
    redirectTo: 'discover',
  },
];
