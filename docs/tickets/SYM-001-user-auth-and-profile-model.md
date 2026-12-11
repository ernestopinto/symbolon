# SYM-001 — POC User Authentication, Domain Model & Database Schema

| Field | Value |
| :--- | :--- |
| **Ticket ID** | `SYM-001` |
| **Type** | Story |
| **Epic** | POC — Foundation & Identity |
| **Status** | `Done` |
| **Priority** | High |
| **Target Stack** | Laravel API (PostgreSQL) + Angular (TS) + Capacitor-ready |
| **Target Hosting** | DigitalOcean (EU) |
| **Baseline Refs** | `CORE-03`, `FR-01`, `FR-02`, `FR-03`, `NFR-01`, `NFR-02`, `NFR-03`, `DEC-005`–`DEC-008` |

---

## 1. Context & Goal (POC Scope)

Kick off the **Symbolon POC** with the foundational **User & Authentication** vertical slice so every subsequent POC flow (Object Issue, Seeker Enrollment, Proof of Discovery, Interpretation, Reciprocal Journey) has a clean, privacy-safe, strongly typed user identity enforced on the backend.

Key Symbolon invariants enforced from day one:
- **Issuer** and **Seeker** are **discovery-specific roles**, *never* permanent columns on `users` (`CORE-03`).
- Profiles are intentionally minimal: display name, age, short description, interests, coarse region, and up to **3 profile photos** (`FR-01`).
- **No personal precise location**, home address, live coordinates, online status, email, or phone number is ever exposed to other users (`FR-02`, `NFR-02`).
- Auth must work cleanly across both **Angular Web/PWA** and **Capacitor native builds** (`capacitor://localhost`, `https://localhost`) without fragile cross-site cookies.

---

## 2. In Scope

### Backend (`apps/api` — Laravel)
- API versioned endpoints under `/api/v1`:
  - `POST /api/v1/auth/register` — create user + initial profile, enforce 18+ age check, return Sanctum bearer token + authenticated user payload.
  - `POST /api/v1/auth/login` — authenticate with email + password, return Sanctum bearer token + authenticated user payload.
  - `POST /api/v1/auth/logout` — revoke current access token.
  - `GET /api/v1/me` — return authenticated user's own account & profile.
  - `PUT /api/v1/me/profile` — update display name, bio, interests, coarse region.
  - `POST /api/v1/me/photos` & `DELETE /api/v1/me/photos/{photoUuid}` — upload (max 3) and remove profile photos with server-side validation.
  - `GET /api/v1/profiles/{userUuid}` — read-only **limited public profile** for another authenticated user (strictly filtered via `PublicProfileResource`).
- PostgreSQL migrations for `users`, `user_profiles`, `user_profile_photos`, and `personal_access_tokens` (Sanctum).
- Backend PHP classes: Eloquent Models, Backed Enums, Form Requests, Services, Policies, Thin Controllers, and API Resources.
- Automated PHPUnit/Pest feature tests covering auth, validation, privacy leakage prevention, and max-3 photo enforcement.

### Frontend (`apps/mobile` — Angular TS)
- Domain models & data-flow layer strictly following `DTO → Mapper → Entity → Component`:
  - Runtime `as const` enums (`PlatformRole`, `AccountStatus`, `ModerationStatus`).
  - API DTOs (`camelCase`), Domain Entities (`PascalCase`), and pure Mapper functions.
  - `AuthApiService` (HTTP only, `Observable<T>`), `ProfileApiService` (HTTP only), `AuthFacadeService` (Signals for auth state + RxJS flows).
  - `authTokenInterceptor` (attaches `Bearer` token) and `authGuard` (UX route protection only — never security boundary).
- Minimal POC screens (Register, Login, and "Me" profile view/edit) using Symbolon's color palette (`Forest #2D4A3B`, `Paper #F4F0E7`, `Sand #DCC7A0`, `Clay #B67850`, `Ink #25312B`).

---

## 3. Out of Scope (Deferred to Later POC / MVP Tickets)

- Email verification flow, password reset emails, OAuth/social login, MFA, and formal ID/age assurance.
- Automated AI moderation of profile photos/bios (POC keeps `moderation_status` in the schema and defaults/supports manual review).
- User blocking and abuse reporting (`user_blocks`, `reports` — dedicated Safety ticket).
- Discovery feed, objects, approved spots, PostGIS proximity queries, claims, and journeys (next POC tickets).
- Full Capacitor native build setup / App Store packaging (keep code Capacitor-compatible; native wrapping in a dedicated ticket).
- Production DigitalOcean deployment / Cloudflare Turnstile / Access setup.

---

## 4. Database Objects (PostgreSQL)

Additive, reversible migrations (`up()` and `down()` implemented):

### 4.1 `users` (Authentication & Account State)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGSERIAL` | Primary key (internal FK performance) |
| `uuid` | `UUID` | `UNIQUE NOT NULL` — public API identifier (prevents sequential ID enumeration) |
| `email` | `VARCHAR(255)` | `UNIQUE NOT NULL` (stored lowercase; never exposed to other users) |
| `password` | `VARCHAR(255)` | `NOT NULL` (Argon2id/bcrypt via `Hash::make`) |
| `platform_role` | `VARCHAR(32)` | `NOT NULL DEFAULT 'member'` (`member`, `moderator`, `admin`) |
| `account_status` | `VARCHAR(32)` | `NOT NULL DEFAULT 'active'` (`active`, `paused`, `suspended`) |
| `email_verified_at` | `TIMESTAMPTZ` | `NULLABLE` |
| `created_at` / `updated_at` | `TIMESTAMPTZ` | Standard Laravel timestamps |
| `deleted_at` | `TIMESTAMPTZ` | `NULLABLE` (soft deletes for safe audit/recovery) |

### 4.2 `user_profiles` (1:1 Symbolon Public/Editable Profile)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGSERIAL` | Primary key |
| `user_id` | `BIGINT` | `UNIQUE NOT NULL` FK → `users.id` (`ON DELETE RESTRICT`) |
| `display_name` | `VARCHAR(60)` | `NOT NULL` |
| `birth_date` | `DATE` | `NOT NULL` — **private**; never returned to other users; server computes `age` and enforces 18+ |
| `bio` | `VARCHAR(500)` | `NULLABLE` — short description (validated against raw URLs/contact spam later) |
| `interests` | `JSONB` | `NOT NULL DEFAULT '[]'` — array of up to 8 short interest tags (KIS for POC) |
| `coarse_region_code` | `VARCHAR(32)` | `NOT NULL` (e.g., `PT-PORTO`) |
| `coarse_region_label` | `VARCHAR(100)` | `NOT NULL` (e.g., `Porto region`) |
| `moderation_status` | `VARCHAR(32)` | `NOT NULL DEFAULT 'approved'` *(POC default; `pending` in pilot/MVP)* |
| `created_at` / `updated_at` | `TIMESTAMPTZ` | Standard Laravel timestamps |

### 4.3 `user_profile_photos` (1:N, Strictly Max 3 per User)
| Column | Type | Constraints / Notes |
| :--- | :--- | :--- |
| `id` | `BIGSERIAL` | Primary key |
| `uuid` | `UUID` | `UNIQUE NOT NULL` — public photo identifier |
| `user_id` | `BIGINT` | `NOT NULL` FK → `users.id` (`ON DELETE RESTRICT`) |
| `position` | `SMALLINT` | `NOT NULL` (`CHECK (position BETWEEN 1 AND 3)`), `UNIQUE (user_id, position)` |
| `storage_disk` | `VARCHAR(32)` | `NOT NULL` (e.g., `local` / `s3` for DO Spaces/R2) |
| `storage_path` | `VARCHAR(255)` | `NOT NULL` — server-generated UUID path (never user filename) |
| `mime_type` | `VARCHAR(64)` | `NOT NULL` (`image/jpeg`, `image/png`, `image/webp` only) |
| `size_bytes` | `INTEGER` | `NOT NULL` |
| `moderation_status` | `VARCHAR(32)` | `NOT NULL DEFAULT 'approved'` *(POC default)* |
| `created_at` / `updated_at` | `TIMESTAMPTZ` | Standard Laravel timestamps |

### 4.4 `personal_access_tokens`
- Standard Laravel Sanctum table (with configurable token expiration in `config/sanctum.php`).

---

## 5. Class & Object Design

### 5.1 Backend Classes (Laravel — `apps/api/app/...`)

```text
app/
├── Enums/
│   ├── PlatformRole.php            # member | moderator | admin
│   ├── AccountStatus.php           # active | paused | suspended
│   └── ModerationStatus.php        # pending | approved | rejected
├── Models/
│   ├── User.php                    # HasApiTokens, SoftDeletes; hasOne(UserProfile), hasMany(UserProfilePhoto)
│   ├── UserProfile.php             # belongsTo(User); computed age accessor from birth_date
│   └── UserProfilePhoto.php        # belongsTo(User)
├── Http/
│   ├── Controllers/Api/V1/
│   │   ├── AuthController.php      # Thin: register, login, logout
│   │   ├── MeProfileController.php # Thin: show, update, storePhoto, destroyPhoto
│   │   └── ProfileController.php   # Thin: show(string $userUuid)
│   ├── Requests/Api/V1/
│   │   ├── RegisterRequest.php
│   │   ├── LoginRequest.php
│   │   ├── UpdateProfileRequest.php
│   │   └── UploadProfilePhotoRequest.php
│   └── Resources/Api/V1/
│       ├── AuthenticatedUserResource.php  # Self-only (includes email, status, profile, photos)
│       ├── PublicProfileResource.php      # Strictly limited peer view (no email, no birth_date, no role)
│       └── ProfilePhotoResource.php
├── Policies/
│   └── UserProfilePolicy.php       # Enforces active account & owner-only mutation
└── Services/
    ├── AuthService.php             # Transactional user+profile creation, login check, token lifecycle
    └── UserProfileService.php      # Profile update, max-3 photo upload/validation/deletion
```

### 5.2 Frontend Classes & Objects (Angular — `apps/mobile/src/app/features/auth` & `core/models`)

```ts
// Runtime constants + derived types (Rule 13)
export const PlatformRole = {
  Member: 'member',
  Moderator: 'moderator',
  Admin: 'admin',
} as const;
export type PlatformRole = typeof PlatformRole[keyof typeof PlatformRole];

export const AccountStatus = {
  Active: 'active',
  Paused: 'paused',
  Suspended: 'suspended',
} as const;
export type AccountStatus = typeof AccountStatus[keyof typeof AccountStatus];

export const ModerationStatus = {
  Pending: 'pending',
  Approved: 'approved',
  Rejected: 'rejected',
} as const;
export type ModerationStatus = typeof ModerationStatus[keyof typeof ModerationStatus];
```

- **DTOs (`camelCase`, API boundary only):**
  - `DtoRegisterRequest`, `DtoLoginRequest`, `DtoAuthResponse`
  - `DtoAuthenticatedUser`, `DtoUserProfile`, `DtoUserProfilePhoto`, `DtoPublicProfile`
- **Entities (`PascalCase`, used by components & facades):**
  - `AuthenticatedUser` (`Uuid`, `Email`, `PlatformRole`, `AccountStatus`, `Profile`)
  - `UserProfile` (`DisplayName`, `Age`, `Bio`, `Interests`, `CoarseRegionCode`, `CoarseRegionLabel`, `ModerationStatus`, `Photos`)
  - `UserProfilePhoto` (`Uuid`, `Position`, `Url`, `ModerationStatus`)
  - `PublicProfile` (`UserUuid`, `DisplayName`, `Age`, `Bio`, `Interests`, `CoarseRegionLabel`, `Photos`)
- **Mappers (pure functions):** `user.mapper.ts` (`mapDtoToAuthenticatedUser`, `mapDtoToPublicProfile`, `mapDtoToProfilePhoto`)
- **Services & Infrastructure:**
  - `AuthApiService` — `HttpClient` calls only, returns `Observable<Dto...>`
  - `ProfileApiService` — `HttpClient` calls only, returns `Observable<Dto...>`
  - `AuthFacadeService` — `signal()` state (`currentUser`, `isAuthenticated`, `isLoading`), RxJS orchestration, token storage abstraction (`TokenStorageService`, swappable for Capacitor Secure Storage)
  - `authTokenInterceptor` — injects `Authorization: Bearer <token>`, clears session on `401`
  - `authGuard` — redirects unauthenticated users to `/login`

---

## 6. Security, Privacy & Invariant Checks (Mandatory Baseline)

Every control below is part of `SYM-001`'s Definition of Done:

- **XSS Prevention (CWE-79):**
  - Angular templates rely strictly on auto-escaping interpolation — zero `innerHTML`, `outerHTML`, or `bypassSecurityTrust*`.
  - `display_name`, `bio`, and `interests` are validated and stored as plain text (reject/strip HTML tags and control characters).
  - Baseline API & web security headers middleware: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, and strict `Content-Security-Policy` (`default-src 'self'`, `frame-ancestors 'none'`, no `unsafe-inline`/`unsafe-eval` scripts).
- **CSRF & CORS Protection (CWE-352, CWE-942):**
  - `/api/v1/*` uses stateless Sanctum `Authorization: Bearer <token>` auth only (no session/cookie auth on API routes), eliminating cross-site cookie CSRF on API endpoints; Laravel `VerifyCsrfToken` remains enabled for all web/admin routes.
  - All `GET`/`HEAD` endpoints are strictly read-only.
  - Explicit CORS allowlist in `config/cors.php` (local Angular dev origin + Capacitor origins `capacitor://localhost`, `https://localhost`; never wildcard `*` with credentials).
- **Injection Prevention (SQLi CWE-89, Command CWE-78, Header/CRLF/Log CWE-113/117):**
  - 100% parameterized Eloquent / Query Builder bindings (no `DB::raw`, `whereRaw`, or string concatenation).
  - Zero OS shell commands (`exec`/`shell_exec`) for image inspection or processing.
  - Reject `\r`, `\n`, and control characters in single-line fields (`display_name`, `coarse_region_*`, `interests`) and never log passwords, bearer tokens, or raw PII.
- **Access Control, BOLA/IDOR & Mass Assignment / BOPLA (CWE-639, CWE-862, CWE-915):**
  - Acting user is always derived from `$request->user()`, never from request body/query parameters.
  - Explicit `$fillable` on all models; Form Requests (`$request->validated()`) on every write endpoint.
  - `UserProfilePolicy` and ownership check on photo deletion (`$photo->user_id === $user->id` — deleting another user's photo UUID returns `403`/`404`).
  - Strict separation between `AuthenticatedUserResource` (self) and `PublicProfileResource` (peer — never exposes `email`, `birth_date`, `password`, `platform_role`, `account_status`, or raw storage paths).
- **Authentication, Sessions & Token Hygiene (CWE-287, CWE-200):**
  - Passwords hashed via Laravel `Hash::make` (Argon2id/bcrypt); strong minimum password validation (`Password::min(10)` or agreed policy).
  - Login returns a single generic error (`Invalid credentials`) to prevent email enumeration.
  - Sanctum token expiration configured (bounded TTL); logout revokes current token; suspended users are blocked both at login and via middleware on every authenticated request.
  - Frontend uses a swappable `TokenStorageService` (Capacitor Secure Storage / Keychain / Keystore on native; memory/`sessionStorage` + strict CSP on web POC — never tokens in URL query strings or `console.log`).
- **File Upload, EXIF Privacy & Path Traversal (CWE-22, CWE-434, NFR-02):**
  - Allowlist JPEG/PNG/WebP only, verified by **server-side magic bytes** (explicitly reject SVG, HTML, scripts, double extensions); max 5 MB per photo; max 3 photos enforced in service + DB `CHECK`/`UNIQUE` constraint.
  - **Strip EXIF metadata (including GPS coordinates!)** when storing uploaded profile photos so user location can never leak via image metadata.
  - Store with server-generated random UUID filenames outside public webroot; serve with `X-Content-Type-Options: nosniff`.
- **Rate Limiting, Resource Caps & Fail-Closed Handling:**
  - Rate limiters on `/api/v1/auth/register`, `/api/v1/auth/login`, and `/api/v1/me/photos`.
  - Bounded field lengths & array sizes (`interests` max 8 items, max 30 chars each; `bio` max 500 chars).
  - Registration wraps `users` + `user_profiles` in a DB transaction; any exception rolls back and fails closed with safe generic client errors (no stack traces or SQL errors exposed when `APP_DEBUG=false`).

---

## 7. Acceptance Criteria

- [x] **AC-1 (Register):** A new adult user (18+) can register via `POST /api/v1/auth/register`, creating `users` + `user_profiles` atomically and returning a valid Sanctum bearer token. Under-18 `birth_date` is rejected with `422`.
- [x] **AC-2 (Login / Logout):** Existing active user can log in (`POST /api/v1/auth/login`) and log out (`POST /api/v1/auth/logout`, revoking the token). Invalid credentials return a generic `401`/`422` without revealing whether the email exists. Suspended accounts cannot authenticate and existing tokens are rejected.
- [x] **AC-3 (Self Profile):** Authenticated user can fetch (`GET /api/v1/me`) and update (`PUT /api/v1/me/profile`) their display name, bio, interests (max 8), and coarse region. Mass-assigning protected fields (`platform_role`, `account_status`, `moderation_status`, `birth_date`, `user_id`) is ignored/rejected.
- [x] **AC-4 (Profile Photos Max 3 & Safe Uploads):** Authenticated user can upload up to 3 valid JPEG/PNG/WebP photos (<= 5 MB) and delete only their own photos. Attempting a 4th photo, uploading disguised/invalid files (e.g., SVG/HTML/PHP), or deleting another user's photo UUID is rejected server-side; EXIF metadata is stripped on save.
- [x] **AC-5 (Privacy Boundary):** `GET /api/v1/profiles/{userUuid}` returns *only* `userUuid`, `displayName`, computed `age`, `bio`, `interests`, `coarseRegionLabel`, and approved `photos` — never `email`, `birth_date`, `platform_role`, or precise coordinates.
- [x] **AC-6 (Security Headers, Rate Limits & Injection Safety):** Security headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `CSP`) are present; auth endpoints enforce rate limiting; CRLF/HTML-tag injection payloads in profile fields are rejected/escaped safely; explicit CORS allowlist is configured.
- [x] **AC-7 (Angular Architecture):** Angular client implements `DTO → Mapper → Entity → Component` with strict TypeScript (no `any`, no unsafe HTML sinks), Signals in `AuthFacadeService`, RxJS in API services, and working Login, Register, and Me Profile POC views.
- [x] **AC-8 (Tests & Quality):** Laravel feature & security tests cover AC-1 through AC-6 (including BOLA, mass-assignment, enumeration, bad MIME upload, and rate-limit tests) and pass; Angular build/typecheck/lint passes with zero errors.

---

## 8. Resolved POC Decisions (Confirmed 11 Dec 2026)

1. **Monorepo bootstrap:** Minimal monorepo scaffold (`apps/api`, `apps/mobile`, root `docker-compose.yml` with PostgreSQL/PostGIS) included directly in `SYM-001`.
2. **Age field:** Private `birth_date` stored in `user_profiles`; server enforces 18+ and returns only computed integer `age` in API responses.
3. **Photo serving in POC:** Profile photos stored on Laravel's private disk (`local` in POC, swappable to `s3` / DO Spaces / R2 via env), re-encoded via PHP GD to strip EXIF/GPS metadata, and served via controlled endpoint `GET /api/v1/photos/{photoUuid}` with `X-Content-Type-Options: nosniff`.
4. **Angular UI library:** Pure **Tailwind CSS** (KIS editorial theme; no Ionic overhead).
5. **Coarse Region in POC:** Curated coarse region enum (`PT-PORTO`, `PT-BRAGA`, `PT-AVEIRO`, `PT-COIMBRA`, `PT-LISBOA`, `PT-FARO`, `PT-OTHER`).
