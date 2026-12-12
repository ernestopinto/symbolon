# SYM-003 — Discover Polish, Seeker Enrollment (`Seek` Map) & Atomic Proof-of-Discovery Claims

| Field | Value |
| :--- | :--- |
| **Ticket ID** | `SYM-003` |
| **Type** | Story |
| **Epic** | POC — Physical Exchange & Proof of Discovery (Seeker Flow) |
| **Status** | `Done` |
| **Priority** | High |
| **Target Stack** | Laravel 12 API + Angular 20 (TS, Signals/RxJS, Tailwind v4, Leaflet) |
| **Target Hosting** | DigitalOcean (EU) |
| **Baseline Refs** | `CORE-05`, `FR-06`–`FR-09`, `NFR-01`, `NFR-02`, `NFR-04`, `NFR-05`, `DEC-008`–`DEC-011` |

---

## 1. Context & Goal (POC Scope)

Complete the **Seeker** half of Round 1 so a second user (e.g., Pedro or Clara) can:
1. Browse polished **`Discover`** cards (showing the Issuer's profile avatar, clear copy instead of jargon, and a working **"Join search"** button).
2. **Join a search (enroll)** on an `open_for_discovery` object — unlocking the exact pickup pin on the live **`Seek`** map (`FR-06`), capped at `max_seekers` (default 5).
3. Navigate to the pickup spot, capture foreground GPS + a fresh in-app photograph, and submit **Proof of Discovery (PoD)** with atomic single-winner claim arbitration (`FR-08`, `FR-09`, `NFR-04`).
4. Transition the discovery cleanly via `StateTransitionEngine` into `awaiting_interpretation` (if the issuer enabled the meaning prompt) or `awaiting_issuer_decision` — setting up **`SYM-004`** (Interpretation, Issuer Accept/Dismiss & Reciprocal Journey).

---

## 2. In Scope

### 2.1 Backend (`apps/api` — Laravel)
- **Additive, Reversible Migrations (PostgreSQL + SQLite compatible):**
  - `discovery_entries` — Seeker search enrollments (`id`, `uuid`, `discovery_id`, `seeker_user_id`, `status` = `enrolled | withdrawn | closed_winner | closed_other_claimed`, `enrolled_at`, `closed_at`, `UNIQUE(discovery_id, seeker_user_id)`).
  - `discovery_claims` — PoD claim submissions governed by `ClaimStateMachine` (`id`, `uuid`, `discovery_id`, `entry_id`, `seeker_user_id`, `evidence_id`, `status` = `ClaimStatus`, `is_winner`, `idempotency_key`, `server_received_at`, `decision_reason`, `decided_at`, unique index on `(discovery_id, seeker_user_id, idempotency_key)` + partial unique index on `discovery_id WHERE is_winner = true` on PostgreSQL).
- **Pluggable PoD Verifier Interface (`app/Domain/PoD/`):**
  - `ProofOfDiscoveryVerifierInterface` + `PoDDecision` value object (`Approve | NeedsRetry | ManualReview | Reject`, reason, confidence metadata) so the future **Python/FastAPI CV similarity service** plugs in with zero refactor.
  - `PocHeuristicPoDVerifier` (POC implementation validating GPS proximity <= 75m, GPS accuracy <= 150m, sanitized non-empty raster image, and valid capture session nonce — no fake AI score claims).
- **Models, Enums, Policies & Service:**
  - `DiscoveryEntryStatus` enum (`enrolled`, `withdrawn`, `closed_winner`, `closed_other_claimed`).
  - `DiscoveryEntry` model & `DiscoveryClaim` model (implements `StatefulEntity` using `ClaimStateMachine`).
  - `ClaimService` / `SeekerDiscoveryService`:
    - `enroll(User $seeker, Discovery $discovery)` — enforces `open_for_discovery`, blocks issuer from enrolling in own object, locks discovery row (`lockForUpdate()`) to enforce `max_seekers` cap.
    - `withdraw(User $seeker, Discovery $discovery)` — marks entry `withdrawn`, immediately revoking exact coordinate visibility.
    - `createSeekerCaptureSession(User $seeker, Discovery $discovery)` — issues single-use 10-min anti-replay nonce (`purpose = seeker_claim`) only for active enrolled seekers.
    - `submitClaim(User $seeker, Discovery $discovery, array $validated, UploadedFile $photo)` — atomic DB transaction locking `discoveries` row:
      1. Handles `idempotency_key` replay safely (`NFR-04`).
      2. Rejects with `409 Conflict` if discovery is already `claim_pending` or closed (`FR-08`).
      3. Verifies single-use nonce, GPS proximity (`<= 75m` to `pinned_lat`/`pinned_lng`), and EXIF-strips photo via `ImageSanitizerService` into `discovery_evidences` (`role = seeker_claim`).
      4. Transitions discovery `open_for_discovery → claim_pending`, records `discovery_claims` (`pending_verification` + `server_received_at`), runs `ProofOfDiscoveryVerifierInterface`.
      5. On `Approve`: transitions claim `pending_verification → validated`, sets `is_winner = true`, closes winner's entry (`closed_winner`) and all other enrolled entries (`closed_other_claimed`), and transitions discovery `claim_pending → awaiting_interpretation` (if `requires_interpretation`) or `awaiting_issuer_decision`!
      6. On `NeedsRetry` / `ManualReview` / `Reject`: transitions claim accordingly without advancing the discovery; never blindly reopens a missing object.
- **API v1 Endpoints (`/api/v1`):**
  - Enhance `GET /api/v1/discoveries` (`DiscoverySummaryResource`): include `enrolledCount`, `isEnrolledByMe`, `isIssuedByMe` (still **zero** exact coordinates or proof photos!).
  - `GET /api/v1/seek` — list authenticated seeker's enrolled & recent searches (`SeekerDiscoveryResource`: reveals `pinnedLat`/`pinnedLng` **only** while entry is `enrolled` and discovery is `open_for_discovery` or `claim_pending`).
  - `POST /api/v1/discoveries/{uuid}/enroll` — enroll as seeker, returning `SeekerDiscoveryResource` with unlocked coordinates.
  - `POST /api/v1/discoveries/{uuid}/withdraw` — withdraw from search, revoking coordinate access.
  - `POST /api/v1/discoveries/{uuid}/seeker-capture-session` — issue single-use capture nonce for seeker claim.
  - `POST /api/v1/discoveries/{uuid}/claims` — submit PoD claim (throttled via `uploads` limiter).
- **Automated Tests:** PHPUnit feature & security tests covering enrollment caps, issuer self-enrollment block, coordinate reveal & withdrawal revocation, atomic single-winner concurrency, idempotency key replay, nonce anti-replay, EXIF stripping, raw evidence isolation (seeker cannot see issuer photo; issuer cannot see seeker photo), and state transitions (`Discovery` + `Claim`).

### 2.2 Frontend (`apps/mobile` — Angular 20 + Tailwind v4)
- **Discover Card Polish (`DiscoverComponent`):**
  - Render Issuer's **profile avatar** (first approved profile photo, or a Forest-tinted monogram circle fallback) — keeping placement evidence strictly private (`FR-07`/`NFR-02`).
  - Replace cryptic/dry labels: `"Interpretation"` → `"Meaning prompt"`; `"Exact spot shared after enrollment"` → clear **"Join search"** CTA button (or **"Open on Seek map"** if already joined, **"Your object"** badge if own discovery).
  - Calm slot indicator (e.g., `"2 of 5 seekers"`) with zero countdowns or speed incentives (`NFR-05`).
- **New `Seek` Tab (`/seek`, lazy-loaded & enabled in bottom 5-tab bar):**
  - Lists active enrolled searches and recently completed/closed searches.
  - Interactive **`SymbolonMapComponent`** showing the unlocked **exact pickup pin**, user's live foreground GPS blue-dot, and real-time Haversine distance to the pickup pin.
  - **"Capture live GPS"** (plus dev-only **"Dev: Simulate GPS at pin"** when `!environment.production`) + fresh photo capture (`capture="environment"`) + **"Submit discovery proof"** button (auto-generates UUID `idempotency_key` + fetches single-use server nonce).
  - Calm **"Successful discovery"** confirmation state showing next step (*"Meaning prompt ready in Journeys"* or *"Waiting for issuer"*), plus **"Withdraw from search"** action.

---

## 3. Out of Scope (Next POC Tickets)

- Real Python/FastAPI CV image similarity & angle matching (plugs cleanly into `ProofOfDiscoveryVerifierInterface` in Technical Experiment 001 / later iteration).
- Seeker writing the optional 200-char interpretation, Issuer Accept/Dismiss decision, Role Reversal (Private Reciprocal Round), and Post-Cycle Chat / Find Me (`SYM-004`).
- Real-time Laravel Reverb push notifications when another seeker submits a claim (`SYM-005`).
- "Report unsafe / missing object" suspension flow (`SYM-005` / Safety ticket).

---

## 4. Security, Privacy & Invariant Checks (Mandatory Baseline)

- **Location Privacy (`FR-06`, `NFR-02`):** Exact `pinnedLat`/`pinnedLng` is strictly withheld on `GET /api/v1/discoveries` and revealed **only** to users with an active `enrolled` entry in `SeekerDiscoveryResource`. Withdrawing or losing to another winner immediately strips coordinates from responses.
- **Raw Evidence Isolation (`NFR-02`):** Seeker never receives the Issuer's placement photo URL; Issuer never receives the Seeker's claim photo URL. Signed evidence URLs remain short-lived (15 min) with `X-Content-Type-Options: nosniff` and `Cache-Control: no-store, private`.
- **Atomic Claim Arbitration & Idempotency (`FR-08`, `FR-09`, `NFR-04`):** `lockForUpdate()` on `discoveries` + DB unique winner constraint guarantee at most one validated winner per discovery; duplicate `idempotency_key` submissions never create duplicate claims.
- **BOLA / Anti-Self-Claim:** Issuers cannot enroll in or submit claims on their own discoveries (`403`/`422`); non-enrolled users cannot request a seeker capture nonce or submit a claim (`403`).
- **Anti-Replay, Uploads & XSS:** Single-use capture nonce bound to `(user_id, discovery_id, purpose='seeker_claim')`, magic-byte + GD EXIF-stripping on seeker photos, zero `innerHTML` / unsafe sinks, rate limiting on enroll and claim endpoints.

---

## 5. Acceptance Criteria

- [x] **AC-1 (Discover Polish & Avatar):** `Discover` cards display the Issuer's profile avatar (or monogram fallback), clear copy (*"Meaning prompt"*, *"Join search"*), seeker slot count, and zero exact coordinates or raw placement photos.
- [x] **AC-2 (Seeker Enrollment & Cap):** Eligible seeker can join (`POST /api/v1/discoveries/{uuid}/enroll`) an `open_for_discovery` object and immediately receives exact `pinnedLat`/`pinnedLng`. Issuer cannot enroll in their own discovery; enrolling past `max_seekers` is rejected with `422`/`409`.
- [x] **AC-3 (Safe Withdrawal Revokes Access):** Enrolled seeker can withdraw (`POST /api/v1/discoveries/{uuid}/withdraw`), freeing their slot and immediately revoking access to exact coordinates.
- [x] **AC-4 (Atomic Single-Winner PoD Claim):** Enrolled seeker submits single-use capture nonce + GPS (`<= 75m` from pin) + valid EXIF-stripped photo + `idempotency_key`. Discovery transitions `open_for_discovery → claim_pending → awaiting_interpretation` (or `awaiting_issuer_decision`), claim transitions `pending_verification → validated` (`is_winner = true`), and all other enrolled seekers' entries close (`closed_other_claimed`).
- [x] **AC-5 (Concurrency, Idempotency & Anti-Replay):** A second seeker submitting a claim after the first wins receives `409 Conflict` (no second winner); retrying the same `idempotency_key` returns the original claim safely; reusing a consumed nonce or out-of-range GPS is rejected (`422`).
- [x] **AC-6 (Raw Evidence Isolation):** Seeker responses never expose the Issuer's placement photo; Issuer responses never expose the Seeker's claim photo.
- [x] **AC-7 (Angular `Seek` Live Map & UX):** `Seek` tab is active in the bottom 5-tab bar, renders the unlocked pickup pin + live GPS distance on `SymbolonMapComponent`, supports Withdraw and PoD submission (`DTO → Mapper → Entity → Component`, zero `any`, zero unsafe HTML sinks).
- [x] **AC-8 (Tests & Quality):** Laravel PHPUnit tests cover AC-1 through AC-6, Laravel Pint passes, and Angular production build + unit tests pass with 0 warnings/errors.

---

## 6. Resolved POC Decisions (Confirmed 11 Dec 2026)

1. **Discover card image:** Display the **Issuer's profile avatar** (with a calm Forest monogram fallback), keeping raw placement evidence strictly private so PoD cannot be spoofed.
2. **POC PoD verification mode:** **`PocHeuristicPoDVerifier`** behind `ProofOfDiscoveryVerifierInterface` (checks anti-replay nonce + sanitized raster image + GPS within `75m` of pickup pin → auto-validates smoothly in POC, swappable for the Python CV angle-matcher without refactoring).
3. **Max simultaneous searches per Seeker:** Default **`3`** simultaneous open searches per Seeker, configurable via `SYMBOLON_MAX_ACTIVE_SEARCHES_PER_SEEKER` in `config/symbolon.php`.
