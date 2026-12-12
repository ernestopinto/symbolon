# SYM-002 — App-Wide Status Transition Engine, Object Issue Flow & Live Maps/GPS Suite

| Field | Value |
| :--- | :--- |
| **Ticket ID** | `SYM-002` |
| **Type** | Story |
| **Epic** | POC — Core Engine & Physical Exchange (Issuer Flow) |
| **Status** | `Done` |
| **Priority** | High |
| **Target Stack** | Laravel 12 API + Angular 20 (TS, Signals/RxJS, Tailwind v4) |
| **Target Hosting** | DigitalOcean (EU) |
| **Baseline Refs** | `CORE-03`–`CORE-05`, `FR-05`, `FR-07`, `NFR-01`–`NFR-05`, `NFR-07`, `DEC-005`–`DEC-009` |

---

## 1. Context & Goal (POC Scope)

Build the first core real-world gameplay pillar of Symbolon:
1. **App-Wide Status Transition Logic Engine:** A single, server-enforced, auditable state-machine engine in Laravel that governs all Symbolon lifecycles (`Discovery`, `Claim`, `Journey`) with explicit allowed transition tables, guard checks, atomic transactions, and an immutable `state_transitions` audit log (`NFR-01`, `NFR-03`).
2. **Object Issue & Placement Flow:** An authenticated member acts as **Issuer** for a new discovery — selects an object category, attests to safety/policy rules, pinpoints a location on an interactive live map (within an approved spot or pilot pin mode), captures foreground GPS + a private placement photo with a server-issued capture nonce, and submits it for validation → release → `OPEN_FOR_DISCOVERY` (`FR-05`).
3. **Live Maps & Foreground GPS Suite (Angular):** A reusable, Capacitor-ready interactive map component + foreground `GeolocationService` supporting live blue-dot position, accuracy radius, approved-spot markers/geofences, pinpoint selection, and safe XSS-free markers.

---

## 2. In Scope

### 2.1 Backend (`apps/api` — Laravel)
- **Reusable State Machine Engine (`app/Domain/StateMachine/`):**
  - `StateTransitionEngine` service: verifies allowed transitions, executes optional domain guards inside a DB transaction (`lockForUpdate()`), updates the model's status, and records an immutable row in `state_transitions`.
  - `InvalidStateTransitionException` (rendered cleanly as HTTP `409 Conflict` with safe message).
  - Backed Enums + explicit transition maps for the full app:
    - `DiscoveryStatus` (`draft`, `pending_validation`, `rejected`, `approved_waiting_release`, `open_for_discovery`, `claim_pending`, `awaiting_interpretation`, `awaiting_issuer_decision`, `accepted`, `dismissed`, `suspended`, `expired`, `cancelled`).
    - `ClaimStatus` (`pending_verification`, `needs_retry`, `manual_review`, `validated`, `rejected`, `expired`) — contract ready for `SYM-003`.
    - `JourneyStatus` (`reciprocal_round_open`, `minimum_cycle_complete`, `active_connected`, `paused`, `closed`) — contract ready for `SYM-004`.
- **Database Migrations (Additive & Reversible, PostgreSQL + SQLite compatible):**
  - `collection_points` — approved pilot spots (`uuid`, `name`, `description`, `access_instructions`, `coarse_region_code`, `coarse_region_label`, `latitude`, `longitude`, `radius_meters`, `is_active`).
  - `symbolon_objects` — physical object metadata (`uuid`, `issuer_user_id`, `category`, `title`, `hint`, `requires_interpretation`, `policy_attested_at`).
  - `discoveries` — lifecycle aggregate (`uuid`, `object_id`, `issuer_user_id`, `collection_point_id`, `mode` = `open|reciprocal`, `status` = `DiscoveryStatus`, `pinned_lat`, `pinned_lng`, `max_seekers`, `release_at`, `released_at`, `expires_at`).
  - `capture_sessions` — short-lived single-use server nonces (`uuid`, `user_id`, `discovery_id`, `purpose`, `nonce`, `expires_at`, `consumed_at`) for anti-replay capture integrity.
  - `discovery_evidences` — strictly private placement/claim proof records (`uuid`, `discovery_id`, `submitted_by_user_id`, `role`, `storage_disk`, `storage_path`, `mime_type`, `size_bytes`, `captured_lat`, `captured_lng`, `gps_accuracy_meters`, `capture_session_id`, `captured_at`).
  - `state_transitions` — immutable audit log (`id`, `entity_type`, `entity_id`, `entity_uuid`, `from_state`, `to_state`, `actor_user_id`, `reason`, `metadata` JSONB, `created_at`).
- **Geospatial Service (`GeoService`):**
  - Haversine distance calculation in meters (works identically on SQLite dev & PostgreSQL/PostGIS; ready for PostGIS `ST_DWithin` indexing as spots scale).
  - Validates coordinates (`lat [-90, 90]`, `lng [-180, 180]`), GPS accuracy cap, and proximity within `collection_point.radius_meters + tolerance`.
- **API v1 Endpoints (`/api/v1`):**
  - `GET /api/v1/collection-points` — list active approved spots (filterable by `coarse_region_code`).
  - `GET /api/v1/discoveries` — public regional `OPEN_FOR_DISCOVERY` listing (**coarse metadata only — zero exact coordinates or proof photos**, `FR-06`/`FR-07`).
  - `GET /api/v1/me/discoveries` — issuer's own issued discoveries (with full status history & own pin).
  - `POST /api/v1/discoveries` — create a `draft` object + discovery (`Issuer` role for this discovery; enforces max 1 active open discovery per user in POC, configurable).
  - `POST /api/v1/discoveries/{uuid}/capture-session` — generate single-use capture nonce (10-min TTL) before photo + GPS placement.
  - `POST /api/v1/discoveries/{uuid}/placement` — submit placement photo + GPS + pinned coordinates + nonce → strips EXIF, validates proximity & policy, transitions `draft → pending_validation`.
  - `POST /api/v1/discoveries/{uuid}/cancel` — issuer cancels before claim (`draft | pending_validation | approved_waiting_release | open_for_discovery → cancelled`).
  - `GET /api/v1/discoveries/{uuid}/transitions` — audit timeline for owner or moderator/admin.
  - **Admin / Moderator Review Endpoints (RBAC: `admin` or `moderator` only):**
    - `GET /api/v1/admin/discoveries/pending` — queue of `pending_validation` placements (with short-lived signed private evidence URL for review).
    - `POST /api/v1/admin/discoveries/{uuid}/approve` — transitions `pending_validation → approved_waiting_release` → `open_for_discovery` (with configurable POC release delay, e.g., `0s` in local POC, `900s` in pilot).
    - `POST /api/v1/admin/discoveries/{uuid}/reject` — transitions `pending_validation → rejected` with moderation reason.
- **Seeder:** `CollectionPointsSeeder` with 5 realistic Porto & Braga pilot spots (Palácio de Cristal, Parque da Cidade, Cedofeita / Miguel Bombarda, Jardim do Morro, Jardim de Santa Bárbara).
- **Automated Tests:** PHPUnit unit + feature + security tests covering the State Machine engine, all valid/invalid transitions, Haversine GPS tolerance, replay nonce rejection, RBAC admin gates, BOLA ownership checks, and coordinate privacy leakage.

### 2.2 Frontend (`apps/mobile` — Angular 20 + Tailwind v4)
- **Live Maps & Foreground GPS Suite:**
  - `GeolocationService` — foreground-only GPS via `navigator.geolocation` returning RxJS `Observable<GeoPosition>` (swappable for `@capacitor/geolocation`), plus a dev-only location helper when `environment.production === false` for easy desktop testing.
  - `SymbolonMapComponent` — reusable interactive map component (`input()` / `output()` signals, zero business logic):
    - Live pan/zoom map, blue-dot user location + accuracy circle, approved spot markers + geofence radius circle, and interactive pin-drop / spot selection for Issuer placement.
- **Strongly Typed Data Layer (`DTO → Mapper → Entity`):**
  - Runtime `as const` enums (`DiscoveryStatus`, `ClaimStatus`, `JourneyStatus`, `ObjectCategory`, `DiscoveryMode`).
  - DTOs (`camelCase`), Entities (`PascalCase`), pure `discovery.mapper.ts`, `DiscoveryApiService` (RxJS), `DiscoveryFacadeService` (Signals + RxJS).
- **POC Screens (wired into the 5-tab navigation bar):**
  - **`Discover` (`/discover`):** Regional feed of `OPEN_FOR_DISCOVERY` items (limited issuer info, coarse region, object category, expiry — zero exact coordinates, zero swipe UI).
  - **`Issue` (`/issue`):** Step-by-step Issuer flow matching v0.3 wireframe 02:
    1. Object details (category, title, optional interpretation toggle, mandatory safety policy checklist).
    2. Live Map pinpoint & foreground GPS capture (pick approved spot / drop pin inside spot geofence).
    3. Placement photo upload + submit → shows live status (`Pending validation` → `Open for discovery`) & status transition timeline.
  - **Admin Review Drawer/View (`/admin/moderation`, visible only to `admin`/`moderator`):** Inspect pending placements (private photo + GPS distance readout) and Approve or Reject in 1 click for rapid POC testing!

---

## 3. Out of Scope (Next POC Tickets)

- Seeker enrollment, exact spot reveal to enrolled seekers, and Seeker Proof-of-Discovery (PoD) submission & atomic claim reservation (`SYM-003`).
- Automated Python/FastAPI PoD CV/OCR similarity scoring (human-in-the-loop approval first, per Competitive Landscape v1.0 & `NFR-07`).
- Interpretation submission, Issuer Accept/Dismiss decision, and private Reciprocal Journey / Chat / Find Me (`SYM-004`).
- Real-time Laravel Reverb push notifications (`SYM-005`).

---

## 4. State Machine Overview (App-Wide Core)

```text
DiscoveryStatus (enforced server-side via StateTransitionEngine):

  draft ──(submit placement)──► pending_validation
    │                              ├──(mod reject)────────► rejected
    │                              └──(mod approve)───────► approved_waiting_release
    │                                                          └──(release delay)──► open_for_discovery
    │                                                                                  ├──(seeker claim)──► claim_pending
    │                                                                                  │                      ├──(valid + prompt)──► awaiting_interpretation ──► awaiting_issuer_decision
    │                                                                                  │                      ├──(valid, no prompt)──────────────────────────► awaiting_issuer_decision
    │                                                                                  │                      │                                                       ├──(accept)──► accepted (creates Journey)
    │                                                                                  │                      │                                                       └──(dismiss)─► dismissed (gift kept, closed)
    │                                                                                  │                      └──(invalid + spot ok)──► open_for_discovery
    │                                                                                  ├──(unsafe/missing)──► suspended
    │                                                                                  └──(window elapsed)──► expired
    └──(issuer cancel from draft / pending / waiting / open)──► cancelled
```

Every transition validates `(from -> to)` against the central transition map, runs domain guards inside a DB transaction with row locking, and appends an immutable `state_transitions` audit record.

---

## 5. Security, Privacy & Invariant Checks (Mandatory Baseline)

- **XSS Prevention (CWE-79):**
  - `PlainTextRule` on object `title`, `hint`, and moderation `reason` (reject HTML tags & control/CRLF chars).
  - **Map popup safety:** Build all map popups/tooltips using safe DOM `textContent` / escaped text — **never** interpolate user or spot strings into raw HTML popup strings (`bindPopup(htmlString)` is forbidden with dynamic strings!).
  - Strict Angular auto-escaping; zero `innerHTML` or `bypassSecurityTrust*`.
- **Location & Evidence Privacy (`FR-02`, `FR-06`, `NFR-02`):**
  - Public `GET /api/v1/discoveries` (`DiscoverySummaryResource`) **strictly omits** `pinned_lat`, `pinned_lng`, `captured_lat`, `captured_lng`, exact timestamps, and raw placement photo URLs.
  - Placement evidence photos live on Laravel's private disk outside webroot, re-encoded via PHP GD to strip EXIF/GPS metadata, and served via short-lived HMAC-signed URLs **only** to the issuer or an `admin`/`moderator`.
  - Foreground GPS capture only — zero background geolocation polling.
- **Access Control, BOLA & BFLA (CWE-639, CWE-862, CWE-863):**
  - Dedicated `DiscoveryPolicy` & `EnsurePlatformRole` middleware (`admin` / `moderator`) on all `/api/v1/admin/*` endpoints (regular `member` receives `403`).
  - Only the owning issuer can request a capture session, submit placement, or cancel their own discovery.
  - All state transitions enforced exclusively server-side (`NFR-01`); client cannot send arbitrary `status` fields (mass-assignment excluded from `$fillable`).
- **Capture Integrity & Anti-Replay:**
  - Single-use `capture_sessions` nonce with 10-minute TTL, bound to `(user_id, discovery_id)`, consumed atomically inside the placement transaction (replayed or foreign nonce returns `422`/`403`).
- **Rate Limits, Injection & Fail-Closed:**
  - Parameterized Eloquent queries only; zero shell execution; upload & issue rate limiters; transactional placement + state transition + audit write (rolls back & deletes uploaded file on any failure).

---

## 6. Acceptance Criteria

- [x] **AC-1 (App-Wide State Machine Engine):** `StateTransitionEngine` enforces allowed transitions for `DiscoveryStatus`, `ClaimStatus`, and `JourneyStatus`, rejects illegal transitions with `409 Conflict`, and writes an immutable `state_transitions` audit record atomically on every valid transition.
- [x] **AC-2 (Approved Spots & GPS Validation):** `GET /api/v1/collection-points` returns seeded Porto/Braga approved spots. Submitting placement GPS outside the approved spot's allowed radius (or invalid lat/lng) is rejected with `422`.
- [x] **AC-3 (Object Issue & Anti-Replay Placement):** Authenticated user creates a `draft` discovery (with policy attestation), requests a single-use capture session nonce, and uploads a valid placement photo (magic-byte + GD EXIF-stripped) + GPS to transition `draft → pending_validation`. Reusing a consumed nonce or another user's nonce fails closed.
- [x] **AC-4 (Admin Moderation & Release):** Only `admin` / `moderator` can access `/api/v1/admin/discoveries/*` (`member` gets `403`). Approving transitions `pending_validation → approved_waiting_release → open_for_discovery` (with full audit trail); rejecting transitions `pending_validation → rejected` with reason.
- [x] **AC-5 (Location & Evidence Privacy):** `GET /api/v1/discoveries` returns `open_for_discovery` items with coarse region, category, and limited issuer profile — asserting zero exact coordinates (`pinned_lat`/`captured_lat`) and zero raw placement photo URLs are leaked.
- [x] **AC-6 (Issuer Cancel & BOLA Protection):** Issuer can cancel their own `draft` / `pending_validation` / `open_for_discovery` discovery; another user attempting to cancel, submit placement, or view private placement evidence gets `403`.
- [x] **AC-7 (Angular Live Maps, GPS & POC UI):** Reusable `SymbolonMapComponent` + foreground `GeolocationService` work cleanly with interactive pinpointing, approved spot geofence circles, and user GPS marker; `Discover`, `Issue`, and Admin Moderation views follow `DTO → Mapper → Entity → Component` with zero `any` and zero unsafe HTML sinks.
- [x] **AC-8 (Tests & Quality):** Laravel PHPUnit tests cover AC-1 through AC-6 (state machine, GPS radius, nonce replay, RBAC, BOLA, privacy boundary, EXIF strip), Laravel Pint passes, and Angular production build + unit tests pass.

---

## 7. Resolved POC Decisions (Confirmed 11 Dec 2026)

1. **Map engine:** **Leaflet + OpenStreetMap tiles** (zero API key/billing card, calm editorial tint, Capacitor/DigitalOcean ready).
2. **Pinpointing rule:** **Free-pin anywhere on the live map** — Issuer taps anywhere on the map to release the pickup spot globally (e.g., Porto, Lisbon, Ho Chi Minh City), foreground GPS is verified within `75m` of the issuer's pin, and moderation verifies safety. Pre-seeded pickup spots were removed.
3. **Safety release delay (`NFR-02`):** Configurable via `SYMBOLON_RELEASE_DELAY_SECONDS` (default `0` in local POC, logging both `approved_waiting_release` and `open_for_discovery` in `state_transitions`; e.g., `900s` in pilot/DigitalOcean).
4. **Active open discoveries cap:** Strictly **1 active open discovery per issuer** (configurable via `config/symbolon.php`).
