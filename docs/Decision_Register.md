# Project Symbolon — Decision Register

**Maintained from:** 11 December 2026  
**Baseline documents:** `docs/Symbolon_Project_Brief.md`, `docs/Symbolon_Project_General_System_Requirements_v0.3.docx`, `docs/Symbolon_Competitive_Landscape_v1.0.md`

---

## 1. Confirmed / Established Decisions

| ID | Date | Area | Decision | Notes |
| :--- | :--- | :--- | :--- | :--- |
| DEC-001 | 2026-12-11 | Identity | Internal codename is **Symbolon** (supersedes *FindMe*). *Find Me* remains the name of the optional post-cycle meeting phase. | Commercial branding deferred. |
| DEC-002 | 2026-12-07 | Product | Object-led real-world social discovery platform; explicitly **not** a dating, swiping, or attractiveness-ranking app. | From v0.3 baseline (`CORE-02`). |
| DEC-003 | 2026-12-07 | Product | Roles (**Issuer**, **Seeker**) are discovery-specific; open first round admits multiple seekers with one validated winner; private reciprocal second round reverses roles; minimum cycle = 2 opposite validated rounds; chat locked until minimum cycle + mutual consent. | From v0.3 baseline (`CORE-03`–`CORE-08`). |
| DEC-004 | 2026-12-07 | Privacy & Safety | Max 3 profile photos + coarse region only; raw PoD photos stay private (never exchanged between participants); physical validation is separate from optional social interpretation acceptance; all transitions enforced server-side. | From v0.3 baseline (`FR-01`–`FR-12`, `NFR-01`–`NFR-03`). |
| DEC-005 | 2026-12-11 | Repository | Start with a **single monorepo** rather than splitting into multiple repositories upfront. | Keeps early development simple and avoids premature multi-repo overhead. |
| DEC-006 | 2026-12-11 | Tech Stack | **Laravel API + Angular (TypeScript) + Capacitor** (pure CSR SPA, no Angular SSR). | Future-proof mobile path (PWA → Capacitor iOS/Android) with zero frontend rewrite. |
| DEC-007 | 2026-12-11 | Hosting | Target **DigitalOcean** as primary application/data hosting provider (EU region such as `FRA1`/`AMS3`). | Native fit for Laravel, queues, Reverb WebSockets, PostgreSQL+PostGIS, and private Python PoD container. Keep S3 storage driver and static SPA output provider-agnostic so Cloudflare edge/R2/Access can be paired cleanly if needed. |
| DEC-008 | 2026-12-11 | Process | **Agile / SCRUM ticket-first workflow:** write a Jira-style `.md` ticket under `docs/tickets/SYM-XXX-<slug>.md`, open it for discussion and agreement, and only then proceed to implementation. | Keeps scope explicit, testable, and aligned with KIS before touching code. |

---

## 2. Proposed Defaults (Pending Explicit Confirmation)

| ID | Area | Proposed Default | Needs Decision On |
| :--- | :--- | :--- | :--- |
| PROP-001 | Angular UI Layer | Pure Tailwind CSS + bare Capacitor vs. Ionic + Tailwind + Capacitor. | Confirm whether Ionic components are wanted or pure Tailwind editorial UI. |
| PROP-002 | Admin / Moderation UI | Build internal moderation/operations console directly inside Laravel (Blade + Alpine or Filament). | Confirm Blade/Alpine vs. Filament. |
| PROP-003 | Data & Verification Stack | PostgreSQL + PostGIS, Redis (queues/locks/Reverb), Python/FastAPI PoD service, S3-compatible private evidence bucket (DO Spaces or Cloudflare R2 `WEUR`). | Confirm DB/storage choices and Cloudflare edge role (DNS-only vs. Tunnel/Access/R2/Workers Static Assets). |
| PROP-004 | Pilot Constraints | Adults-only (18+), contribution-first active seeking (after passive browsing), 1 active open object & 1 active journey per user, 3–5 seekers per open discovery. | Validate before committing to policy. |
| PROP-005 | Physical Object Limits | `15 × 10 × 10 cm`, `250 g`, `€10` max value; managed approved-spot catalogue with delayed release. | Validate in pilot; incidental manufacturer text policy unresolved. |
| PROP-006 | Interpretation & PoD | Optional one-way moderated interpretation up to 200 chars; illustrative PoD weights (45% object, 20% scene, 20% GPS, 15% capture integrity) with human review. | Calibrate via Technical Experiment 001; start pilot with human review before automating approval. |
| PROP-007 | Positioning & Pilot | Category: *Physical-first social discovery*. Recommended initial pilot: Porto (~100 active adults, small geographic cluster, partner venues such as bookstores, photo associations, cafés, cultural centers). | Confirm pilot geography, partner spots, and observation window for primary metric. |
| PROP-008 | Engagement / Memory | **Collection of Connections** (private record of objects and meaningful journeys with a photo and memory, strictly non-public, no peer evidence/location leakage). | New proposal from Competitive Landscape v1.0 (Section 5.5); not yet approved for MVP. |

---

## 3. Open Questions & Deferred Scope

- **Open (pre-pilot):** First pilot area and approved-spot operator permissions; uncollected/abandoned object retrieval ownership; age/identity assurance; claim tie-breaker, expiry, retry, and moderation SLAs; whether interpretation repeats in private rounds; chat behavior during optional extra cycles; post-cycle file exchange policy.
- **Deferred (out of MVP):** Commercial name/trademark clearance, revenue model, smart lockers, advanced profile filters, paid visibility, payments, object marketplace, AR, public leaderboards.
