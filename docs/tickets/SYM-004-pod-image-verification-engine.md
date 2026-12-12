# SYM-004 — Fresh Discovery Capture (EXIF-Stripped) & Algorithmic PoD Verification Engine

| Field | Value |
| :--- | :--- |
| **Ticket ID** | `SYM-004` |
| **Type** | Story |
| **Epic** | POC — Proof of Discovery (PoD) & Verification Engine |
| **Status** | `Done` |
| **Priority** | High |
| **Target Stack** | Laravel 12 API + Angular 20 (Camera / Capture UI) + Pluggable PoD Verifier (`services/pod` Python/FastAPI or PHP GD POC) |
| **Target Hosting** | DigitalOcean (EU — private internal network) |
| **Baseline Refs** | `FR-07`, `FR-08`, `FR-09`, `NFR-01`–`NFR-04`, `NFR-06`, `NFR-07`, `DEC-006`–`DEC-011` |

---

## 1. Context & Goal (POC Scope)

In `SYM-003` we wired Seeker enrollment, the `Seek` live map, and atomic single-winner claim arbitration behind a pluggable `ProofOfDiscoveryVerifierInterface` using a basic stub (`PocHeuristicPoDVerifier`).

`SYM-004` implements Symbolon's **2-Level Seeker Proof Verification** (tested end-to-end with a real physical object scenario: e.g., **Pedro** places the white ceramic swan and **Clara** discovers it and captures a fresh photo from an approximate angle before moving it):
- **Level 1 — Geospatial Verification:** Foreground GPS within accepted intervals (`distance <= 75m` from pickup pin and `accuracy <= 150m`, config-driven).
- **Level 2 — Image Evaluation Algorithm (EXIF-Stripped):** Guided in-app fresh camera capture (`getUserMedia` + desktop file fallback), server-side magic-byte & GD EXIF/GPS stripping, anti-replay hashing (`SHA-256` + `dHash`), image quality gate (blur/exposure/resolution), and multi-signal visual similarity evaluating Clara's fresh photo against Pedro's private reference photo — producing `Approve`, `NeedsRetry` (with clear guidance), `ManualReview` (side-by-side Admin review), or `Reject`.

---

## 2. In Scope

### 2.1 Multi-Signal Algorithmic Evaluation Pipeline

Critical gates always override weighted aggregation (fail-closed):

| Stage | Signal / Check | Purpose & Failure Behavior |
| :--- | :--- | :--- |
| **Gate 1 — File & Privacy** | Magic-byte MIME (`jpeg`/`png`/`webp`), PHP GD re-encode | Strips 100% of EXIF/GPS metadata (`NFR-02`) and defeats SVG/HTML/polyglot uploads (`Reject`). |
| **Gate 2 — Anti-Replay** | `SHA-256` exact match + perceptual hash (`dHash`/`pHash`) distance check + single-use capture nonce | Detects exact byte replays or near-identical re-encoded screenshots of the issuer photo or prior claims (`Reject` / `ManualReview`). |
| **Gate 3 — Image Quality** | Minimum resolution (`>= 320×320`), blur detection (Laplacian / edge variance), dark/overexposed frame check | Rejects unreadable/blurry frames with calm guidance (`NeedsRetry`: *"Photo looks blurry or too dark — please retake closer in clear light"*). |
| **Gate 4 — Safety / Policy** | Optional QR code detection (if OpenCV engine chosen) | Flags concealed QR codes (`ManualReview` / `Reject` per v0.3 Section 4). |
| **Gate 5 — Geospatial** | Haversine distance (`<= 75m` to pickup pin) & GPS accuracy (`<= 150m`) | Rejects out-of-range or implausibly coarse GPS readings (`NeedsRetry` / `Reject`). |
| **Signal A — Object Instance Similarity** *(weight: 45%)* | Deep visual embedding cosine similarity + local keypoint matches *(Python/OpenCV+ONNX)* **or** multi-zone foreground color/edge-orientation correlation *(PHP GD POC)* | Evaluates whether the seeker photographed the **same physical item** from an approximate/shifted angle and lighting. |
| **Signal B — Scene Consistency** *(weight: 20%)* | Cautious outer-border / surroundings comparison | Checks rough environmental coherence while tolerating weather/light changes. |
| **Signal C — Geospatial Score** *(weight: 20%)* | Normalized distance-to-pin & GPS accuracy score | Rewards close, high-confidence foreground fixes. |
| **Signal D — Capture Integrity & Quality** *(weight: 15%)* | Valid fresh nonce, capture recency, sharpness & exposure score | Rewards clean in-app captures over degraded images. |

**Calibratable Decision Bands (config-driven via `config/symbolon.php`, never shown as certainty to users):**
- **`>= 82` (configurable)** → `Approve` (`ClaimStatus::Validated`, single winner committed, discovery moves to `awaiting_interpretation` or `awaiting_issuer_decision`).
- **`60 – 81` (configurable)** → `NeedsRetry` (`ClaimStatus::NeedsRetry` + actionable hint; allows seeker to submit an alternate-angle / clearer photo up to `max_claim_retries = 3`, keeping discovery safely reserved or releasing cleanly per policy).
- **`< 60` (configurable)** → `ManualReview` (or `Reject` on critical gate fail) so human review resolves uncertain/disputed finds (`NFR-07`).

### 2.2 Backend (`apps/api` — Laravel)
- **Additive, Reversible Migrations (PostgreSQL + SQLite compatible):**
  - Add `sha256_hash` (`VARCHAR(64)`, indexed) and `perceptual_hash` (`VARCHAR(32)`, indexed) to `discovery_evidences`.
  - Add `evaluation_summary` (`JSONB` nullable — stores structured breakdown of signals, total score, verifier version, and retry hint, **never exposed as raw score to peers**) and `retry_count` (`SMALLINT DEFAULT 0`) to `discovery_claims`.
- **Pluggable Verifier Architecture (`app/Domain/PoD/`):**
  - Config driver `SYMBOLON_POD_DRIVER` (`algorithmic_php` | `http_python` | `heuristic`) bound cleanly in `AppServiceProvider`.
  - If `http_python` (`services/pod/` FastAPI) is selected:
    - Private internal HTTP client (`HttpPoDVerifier`) with shared service secret (`X-Pod-Service-Token`, constant-time check), strict timeouts (`connectTimeout(3)`, `timeout(15)`), and **fail-closed fallback** to `ManualReview` on timeout/error (never auto-approves on failure!).
    - Docker Compose service (`pod`) on internal network only (no public host port exposed in production on DigitalOcean).
- **Retry & Moderation Endpoints (`/api/v1`):**
  - Support retry flow when a claim is in `needs_retry` (seeker can resubmit fresh photo + new nonce up to `max_claim_retries = 3`; transitions `needs_retry → pending_verification` via `ClaimStateMachine`).
  - Admin Moderation claim endpoints (`platform.role:admin,moderator` only):
    - `GET /api/v1/admin/claims/review` — list `manual_review` claims with **side-by-side** short-lived signed URLs (Issuer reference photo vs. Seeker fresh photo) + full algorithmic signal breakdown.
    - `POST /api/v1/admin/claims/{claimUuid}/approve` — transitions `manual_review → validated`, commits winner, closes competing entries, advances discovery.
    - `POST /api/v1/admin/claims/{claimUuid}/reject` — transitions `manual_review → rejected` (with reason; discovery stays safely suspended/paused unless object availability is confirmed — never blindly reopens a missing item!).
- **Automated Tests:** PHPUnit unit + feature tests covering exact-copy replay detection, blurry/dark image `NeedsRetry`, same-object high-similarity `Approve`, different-object low-similarity `ManualReview`/`Reject`, retry cap (`max_claim_retries`), fail-closed verifier timeout handling, EXIF stripping, RBAC on admin claim review, and raw evidence isolation.

### 2.3 Frontend (`apps/mobile` — Angular 20 + Tailwind v4)
- **Reusable In-App Camera Capture Component (`shared/capture/camera-capture.component.ts`):**
  - Opens live rear-camera preview (`navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })`) with a calm organic framing guide (*"Center the object cleanly in frame"*), capture shutter button, preview & retake, and automatic fallback to file input (`accept="image/jpeg,image/png,image/webp" capture="environment"`) on desktop/unsupported browsers.
  - Cleans up `MediaStream` tracks reliably on capture and `ngOnDestroy` (no lingering camera LED!).
- **Seek Claim Feedback & Retry UX (`SeekComponent`):**
  - Displays clear, calm outcomes without exposing internal numeric certainty:
    - `validated` → *"Successful discovery!"*
    - `needs_retry` → Shows specific guidance (e.g., *"Too blurry / move closer / try another angle"*) and keeps the capture control ready to retry.
    - `manual_review` → *"Your proof is under quick review — we'll update you shortly."*
- **Admin Side-by-Side Claim Review (`AdminModerationComponent`):**
  - Adds a **"Claims Review"** tab alongside pending placements showing Issuer ref photo vs. Seeker fresh photo, GPS distance, blur/quality flags, similarity breakdown, and Approve / Reject actions.

---

## 3. Out of Scope (Next Tickets)

- Optional Interpretation response (200 chars), Issuer Accept/Dismiss decision, Role Reversal (Reciprocal Round), and Post-Cycle Chat / Find Me (`SYM-005`).
- Large-scale ML model training / fine-tuning or GPU hosting (keep CPU-friendly for modest DigitalOcean Droplets).
- Live OCR text-reading / NSFW / weapon vision models (pluggable slot preserved in the PoD pipeline for pre-pilot hardening).

---

## 4. Security, Privacy & Invariant Checks (Mandatory Baseline)

- **Privacy & EXIF Isolation (`NFR-02`):** Every fresh photograph is magic-byte validated and re-encoded via PHP GD before storage or algorithmic evaluation, stripping 100% of EXIF/GPS metadata. Raw Issuer and Seeker photos remain strictly isolated on private storage — never exchanged between participants.
- **Anti-Replay (`NFR-04`):** Combines single-use server capture nonce + `SHA-256` exact hash + perceptual hash (`dHash`/`pHash`) distance check against the issuer's reference photo and existing claims so re-uploading or screenshotting an existing image fails closed.
- **Fail-Closed Verification (`S5` / `NFR-07`):** Any exception, timeout, malformed payload, or missing reference photo in the PoD verifier **never** approves a claim — it fails closed to `ManualReview` or `NeedsRetry`.
- **Service-to-Service Auth & SSRF Safety (`S3` / `S4`):** If Python HTTP PoD service is used, its base URL comes strictly from server env (`SYMBOLON_POD_URL`, never user input), stays on the private Docker/DigitalOcean VPC network, authenticates via constant-time verified `X-Pod-Service-Token`, and enforces strict HTTP connect/read timeouts.
- **RBAC, BOLA & XSS (`S1` / `S3`):** Admin claim review endpoints require `platform.role:admin,moderator`; seekers can only retry their own `needs_retry` claims; all hints/reasons validated with `PlainTextRule` and rendered via Angular auto-escaping only (zero `innerHTML`).

---

## 5. Acceptance Criteria

- [x] **AC-1 (EXIF-Stripped Fresh Capture & Hashing):** Every uploaded/captured discovery photo is re-encoded via GD (EXIF/GPS stripped) and persists both `sha256_hash` and `perceptual_hash` on `discovery_evidences`.
- [x] **AC-2 (Anti-Replay Detection):** Submitting an exact copy or near-identical re-encoded copy of the Issuer's reference photo (or a previous claim photo) is caught by hash/pHash comparison and fails closed (cannot auto-approve).
- [x] **AC-3 (Quality Gate — Blur / Exposure / Resolution):** Submitting a tiny, solid-dark, blown-out, or severely blurry photo returns `NeedsRetry` with a clear actionable hint instead of advancing the discovery.
- [x] **AC-4 (Algorithmic Similarity Evaluation):** Comparing a matching object photo (even with slight shift/brightness/crop change) passes into `Approve` (`validated` winner committed); comparing a clearly unrelated photo fails into `ManualReview` / `NeedsRetry` / `Reject` and does **not** commit a winner.
- [x] **AC-5 (Retry Lifecycle & Claim Locking):** A seeker whose claim receives `NeedsRetry` can submit a fresh capture (with a new nonce, up to `max_claim_retries = 3`) transitioning `needs_retry → pending_verification`; exceeding retry cap moves to `ManualReview` or `Rejected`.
- [x] **AC-6 (Admin Side-by-Side Claim Review & RBAC):** Moderators/Admins can inspect `manual_review` claims (side-by-side signed photos + algorithmic signal breakdown) and Approve or Reject them; regular members receive `403`.
- [x] **AC-7 (Angular Camera Capture & Retry UX):** Live `getUserMedia` camera viewfinder (with framing guide, clean track disposal, and file fallback) works on `Seek` (and `Issue`), showing clear retry/review/success states without exposing raw certainty scores (`DTO → Mapper → Entity`, zero `any`, zero unsafe HTML sinks).
- [x] **AC-8 (Tests & Quality):** Laravel PHPUnit tests cover AC-1 through AC-6 (including fail-closed verifier error test), Laravel Pint passes, and Angular production build + unit tests pass with 0 warnings/errors.

---

## 6. Resolved POC Decisions (Confirmed 12 Dec 2026)

1. **Algorithmic verifier runtime:** **Pure PHP GD Multi-Signal Verifier** (`AlgorithmicPhpPoDVerifier`, default `SYMBOLON_POD_DRIVER=algorithmic_php`) running natively on Herd PHP 8.2 (~50ms, zero extra local runtime), behind `ProofOfDiscoveryVerifierInterface` so a Python/FastAPI OpenCV+ONNX container can be swapped in on DigitalOcean later with zero refactor.
2. **Retry reservation:** Keep discovery reserved (`claim_pending`) while the seeker holds a `needs_retry` claim (up to `max_claim_retries = 3`) so a genuine finder standing at the object can retake a clearer shot without losing it.
3. **In-app camera capture & upload sizing:** Wire reusable `CameraCaptureComponent` (`getUserMedia` + desktop file fallback + client-side `1600px` JPEG downscale) onto **both `Seek` and `Issue`**, and bump server `max_photo_bytes` to `10 MB` + add `composer run serve` with `12M`/`16M` PHP limits.
