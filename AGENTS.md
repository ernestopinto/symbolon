# Project Symbolon — Workspace Project Memory

> **Headline:** Meet through things. Connect through meaning.  
> **Closing line:** First you find something. Then you discover someone.

## Source of Truth
- Product brief: `docs/Symbolon_Project_Brief.md`
- Baseline requirements: `docs/Symbolon_Project_General_System_Requirements_v0.3.docx` (historical v0.3; interpret former project codename *FindMe* as *Symbolon*, while keeping *Find Me* for the optional post-cycle meeting phase).
- Competitive & market research: `docs/Symbolon_Competitive_Landscape_v1.0.md` (preliminary research; proposed strategies/features do not override approved requirements).
- Living decisions: `docs/Decision_Register.md`

Always distinguish **Confirmed/Established** decisions, **Proposed** defaults, and **Open** questions. Never silently treat proposals as final requirements.

## Confirmed Technical Direction (11 Dec 2026)
- **Repository:** Monorepo (for now).
- **Frontend Client:** **Angular (TypeScript, RxJS + Signals) + Capacitor** — pure CSR static SPA (no Angular SSR) so the same codebase runs as a mobile-first PWA and wraps into iOS/Android via Capacitor.
- **Backend API & Ops:** **Laravel** (API, policies/authorization, queues, scheduler, Reverb WebSockets, and internal Admin/Moderation console).
- **Database & Verification (candidate components aligned with stack):** PostgreSQL + PostGIS; replaceable Python/FastAPI Proof-of-Discovery (PoD) service kept on the private internal network.
- **Target Hosting:** **DigitalOcean** (design for EU region e.g. `FRA1`/`AMS3`, native PHP/Laravel, queues, Reverb, PostgreSQL+PostGIS, private internal PoD service, and S3-compatible private object storage via Laravel's `s3` driver). Keep storage and edge layers decoupled so Cloudflare DNS/WAF/R2/Tunnel/Workers Static Assets can be layered on cleanly if desired without code changes.

## Development Workflow (Agile / SCRUM — Confirmed 11 Dec 2026)
Follow a strict ticket-first workflow for all feature, architecture, and experiment work:
1. **Draft Jira-style ticket:** Create a Markdown ticket under `docs/tickets/SYM-XXX-<slug>.md` (status: `Draft / In Discussion`).
2. **Discuss & align:** Review and refine scope, technical notes, risks, and Acceptance Criteria with the user until explicitly agreed (`Ready`). **Do not write implementation code before agreement.**
3. **Implement & verify:** Build strictly within the agreed ticket scope, verify every Acceptance Criterion, and update the ticket status (`In Progress` → `Done`).

## Branching & CI/CD Flow (Confirmed 11 Dec 2026)
- **Active development branch:** `develop` (never switch branches automatically; never commit or push unless explicitly requested).
- **Release & CI/CD pipeline (GitHub → DigitalOcean):** Develop on `develop` → commit & push `develop` → open PR & merge `develop` into `main` on GitHub → deploy from `main` to DigitalOcean.
- When implementing GitHub Actions CI/CD, run automated tests/builds/linting on `develop` & PRs to `main`, pin workflow actions safely, and trigger DigitalOcean deployment on merges to `main`.

## Security-by-Design (Mandatory on Every Ticket & Implementation)
Apply OWASP Top 10:2025, OWASP API Top 10, and CWE Top 25 controls as a first-class part of every ticket (`In Scope`, `Security Checks`, and `Acceptance Criteria`):
- **XSS:** Framework auto-escaping only (never `innerHTML`, `bypassSecurityTrust*`, or `{!! !!}` with untrusted input), plain-text validation on user fields, strict `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`.
- **CSRF & CORS:** Keep CSRF enabled for cookie-authenticated web/admin routes; keep `/api/v1/*` strictly token-based (`Authorization: Bearer`, no auth cookies) and `GET`/`HEAD` read-only; explicit CORS allowlist only (never `*` with credentials).
- **Injections:** Parameterized Eloquent/ORM queries only (no raw SQL interpolation), no shell execution on untrusted input, strip/reject CRLF/control chars in headers and logs.
- **Access Control & BOPLA:** Server-side Policies/ownership checks on every endpoint and record (prevent BOLA/IDOR); derive acting user only from verified server auth; explicit `$fillable`, `$request->validated()`, and API Resources.
- **Files & Privacy:** Magic-byte MIME validation, reject SVG/HTML/executables, strip EXIF/GPS metadata from uploaded images, server-generated UUID filenames outside webroot, size/count caps.
- **Auth, Limits & Fail-Closed:** Strong password hashing (Argon2id/bcrypt), generic auth errors (no enumeration), rate limiting on auth/uploads/claims, bounded token TTLs, transactional writes, fail closed on every error, never log secrets/tokens/PII.

## Key Architectural Invariants
- **Not a dating app:** No swiping, romantic icons, popularity rankings, countdowns, speed incentives, or public leaderboards.
- **Server-side enforcement (`NFR-01`):** Every permission, claim lock, and journey state transition is enforced in Laravel, never trusted from the client.
- **Privacy (`NFR-02`):** Coarse region only on profiles; exact object spot revealed only to eligible enrolled seekers after release; raw PoD proof photos are strictly private and never shared between participants.
- **Auth & CORS for Capacitor:** Account for native Capacitor origins (`capacitor://localhost`, `https://localhost`) alongside web PWA origins; avoid fragile cross-site cookie assumptions on iOS WKWebView and maintain strict explicit CORS allowlists.
- **Physical validation != social acceptance:** Interpretation dismissal closes the discovery while the finder keeps the gift (no second-place winner). Chat stays locked until one complete reciprocal cycle (2 opposite validated rounds) plus mutual opt-in.
- **Core differentiators to protect (from Competitive Landscape v1.0):** (1) **Same-person reciprocity** (relationship between two people, not an object travelling across random finders like GeoTraders/RoxGeo) and (2) **communication gated by physical exchanges**. Category framing: *physical-first social discovery*.
- **Design tension (effort vs. meaning):** Keep discovery, capture, notifications (pending/resolved claims), and journey states low-friction and clear; issuer placements auto-approve upon passing automated server checks (`DEC-011`, no manual pre-publication queue), while physical validity is verified on the Seeker's find snapshot (PoD), reserving human review for reports/disputes/flags.

## Visual Identity Reference
- Palette: Forest `#2D4A3B`, Paper `#F4F0E7`, Sand `#DCC7A0`, Clay `#B67850`, Ink `#25312B`.
- Destinations: `Discover`, `Issue`, `Seek`, `Journeys`, `Me` (chat lives inside an established journey).
