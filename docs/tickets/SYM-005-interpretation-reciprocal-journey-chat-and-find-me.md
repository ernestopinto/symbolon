# SYM-005 — Interpretation, Issuer Decision, Private Reciprocal Journey, Chat & Find Me

| Field | Value |
| :--- | :--- |
| **Ticket ID** | `SYM-005` |
| **Type** | Story |
| **Epic** | POC — Social Journey, Reciprocity & Post-Cycle Progression |
| **Status** | `Done` |
| **Priority** | High |
| **Target Stack** | Laravel 12 API + Angular 20 (TS, Signals/RxJS, Tailwind v4, Leaflet) |
| **Target Hosting** | DigitalOcean (EU) |
| **Baseline Refs** | `CORE-06`–`CORE-08`, `FR-10`–`FR-12`, `NFR-01`, `NFR-02`, `DEC-003`, `DEC-004`, `DEC-008`–`DEC-011` |

---

## 1. Context & Goal (POC Scope)

Complete Symbolon's signature end-to-end relationship sequence (the core differentiator from Competitive Landscape v1.0):

`Meaningful object → Physical discovery → Optional interpretation → Issuer decision → Private reciprocal round (role reversal) → Minimum cycle complete → Mutual consent to Discover more, Let's talk (chat), or Find Me (public meeting pin)`

Key invariants strictly enforced server-side (`NFR-01`):
- **Physical validation ≠ social acceptance (`FR-10`):** Dismissing an interpretation closes the discovery while the finder keeps the gift — **never** promotes a second-place winner.
- **Same-person reciprocity (`CORE-07`, `FR-11`):** An accepted Round 1 creates a private 1:1 **Journey** where roles reverse (original finder issues a private object exclusively for the original issuer; completely hidden from public `Discover`).
- **Chat locked before minimum cycle (`CORE-06`, `FR-12`):** Chat stays strictly disabled until 1 full reciprocal cycle (2 opposite validated rounds) completes **AND** both participants explicitly consent (**mutual opt-in**).
- **Voluntary progression & safety (`CORE-08`, `NFR-02`):** Original issuer leads post-cycle proposals, neither party can compel the other, *Find Me* shares only an agreed public meeting pin/time (never live GPS or home address), and either participant can pause or close the journey at any time.

---

## 2. In Scope

### 2.1 Backend (`apps/api` — Laravel)
- **Additive, Reversible Migrations (PostgreSQL + SQLite compatible):**
  - `discovery_interpretations` — `uuid`, `discovery_id` (unique FK), `seeker_user_id`, `response_text` (`VARCHAR(200)`), `submitted_at`.
  - `journeys` — `uuid`, `initiator_user_id`, `counterpart_user_id`, `origin_discovery_id` (unique FK), `status` (`JourneyStatus`), `completed_cycles_count`, `chat_proposed_by_user_id`, `chat_initiator_consented_at`, `chat_counterpart_consented_at`, `next_cycle_proposed_by_user_id`, `paused_by_user_id`, `closed_by_user_id`, `close_reason`.
  - `journey_rounds` — `uuid`, `journey_id`, `cycle_number`, `round_number` (`1` or `2`), `issuer_user_id`, `designated_seeker_user_id`, `discovery_id` (nullable FK), `completed_at`, `UNIQUE(journey_id, cycle_number, round_number)`.
  - `journey_messages` — `uuid`, `journey_id`, `sender_user_id`, `body` (`VARCHAR(1000)` plain text, no attachments), `created_at`.
  - `meeting_invitations` — `uuid`, `journey_id`, `proposed_by_user_id`, `place_label` (`VARCHAR(120)`), `public_lat`, `public_lng`, `scheduled_for`, `note` (`VARCHAR(240)` nullable), `status` (`proposed | accepted | declined | cancelled`), `responded_at`.
- **Domain Rules, Models, Policies & Services:**
  - `NoContactInfoRule` (`app/Rules/NoContactInfoRule.php`) — blocks URLs, emails, `@handles`, and phone-like digit patterns inside the 200-char interpretation (`FR-10`).
  - `Journey` model (implements `StatefulEntity` using `JourneyStateMachine`!), `DiscoveryInterpretation`, `JourneyRound`, `JourneyMessage`, `MeetingInvitation`, and `MeetingStatus` enum.
  - `JourneyPolicy` — strictly restricts every Journey endpoint to `initiator_user_id` or `counterpart_user_id` (any third user gets `403`, preventing BOLA/IDOR!).
  - `JourneyService`:
    - `submitInterpretation(User $finder, Discovery $discovery, string $text)` — only winning finder while `awaiting_interpretation`; transitions Discovery `awaiting_interpretation → awaiting_issuer_decision`.
    - `decideDiscovery(User $issuer, Discovery $discovery, string $decision)` — only owning issuer while `awaiting_issuer_decision`:
      - `dismiss` → transitions Discovery `awaiting_issuer_decision → dismissed` (finder keeps gift, closed, no second winner).
      - `accept` → transitions Discovery `awaiting_issuer_decision → accepted`, atomically creates `Journey` (`reciprocal_round_open`), Round 1 (completed), and Round 2 (roles reversed: original finder = Issuer, original issuer = designated Seeker).
    - `createReciprocalDiscovery(User $reversedIssuer, Journey $journey, array $validated)` — creates a `mode = reciprocal` draft discovery attached to the open `JourneyRound` (excluded from public `GET /api/v1/discoveries` and auto-enrolled exclusively for the `designated_seeker_user_id` once placed!).
    - Hook inside `SeekerDiscoveryService::commitValidatedWinner`: when a `mode = reciprocal` discovery's PoD claim is validated, marks the `JourneyRound` completed, increments `completed_cycles_count` when Round 2 of a cycle completes, and transitions `Journey`: `reciprocal_round_open → minimum_cycle_complete` via `StateTransitionEngine`!
    - Post-cycle progression (requires `completed_cycles_count >= 1` & Journey not `paused`/`closed`):
      - `consentToChat(User $actor, Journey $journey)` — initiator proposes (`chat_initiator_consented_at`), counterpart opts in (`chat_counterpart_consented_at`); when both consent, transitions Journey `minimum_cycle_complete → active_connected`.
      - `sendMessage(User $actor, Journey $journey, string $body)` — strictly requires `completed_cycles_count >= 1` AND mutual chat consent (returns `403` otherwise!).
      - `proposeMeeting(User $actor, Journey $journey, array $validated)` & `respondToMeeting(User $actor, MeetingInvitation $meeting, string $decision)` — initiator proposes public meeting pin/time; counterpart voluntarily accepts or declines.
      - `proposeNextCycle` & `acceptNextCycle` — mutual opt-in opens Cycle `N+1` (new private Round 1 & Round 2, transitioning Journey back to `reciprocal_round_open` while preserving chat access if already mutually consented!).
      - `pause`, `resume`, `close` — either participant can pause or close at any time, immediately revoking chat/meeting/private-spot access.
- **API v1 Endpoints (`/api/v1`):**
  - `POST /api/v1/discoveries/{discoveryUuid}/interpretation`
  - `POST /api/v1/discoveries/{discoveryUuid}/decision`
  - `GET /api/v1/journeys` & `GET /api/v1/journeys/{journeyUuid}`
  - `POST /api/v1/journeys/{journeyUuid}/reciprocal-discoveries`
  - `POST /api/v1/journeys/{journeyUuid}/chat/consent`
  - `GET /api/v1/journeys/{journeyUuid}/messages` & `POST /api/v1/journeys/{journeyUuid}/messages`
  - `POST /api/v1/journeys/{journeyUuid}/meetings` & `POST /api/v1/journeys/{journeyUuid}/meetings/{meetingUuid}/respond`
  - `POST /api/v1/journeys/{journeyUuid}/next-cycle/propose` & `POST /api/v1/journeys/{journeyUuid}/next-cycle/accept`
  - `POST /api/v1/journeys/{journeyUuid}/pause`, `/resume`, `/close`
- **Automated Tests:** PHPUnit feature tests covering every v0.3 minimum acceptance case:
  1. Interpretation validation (<= 200 chars, rejects URLs/phones/handles/HTML).
  2. Dismissed interpretation closes discovery with no second winner and no journey/chat.
  3. Accepted discovery creates Journey with reversed roles; reciprocal discovery is invisible on public `GET /api/v1/discoveries`.
  4. Round 1 only keeps chat & Find Me strictly locked (`403`).
  5. Completing Round 2 (2 opposite validated rounds) completes Cycle 1 (`minimum_cycle_complete`), unlocking mutual-consent chat, Find Me, and Discover more.
  6. No mutual consent or paused/closed journey blocks chat/meeting (`403`); third-party user gets `403` on all journey endpoints (BOLA).

### 2.2 Frontend (`apps/mobile` — Angular 20 + Tailwind v4)
- **Interpretation Card on `Seek` (`/seek`):** When a winning discovery is in `awaiting_interpretation`, render the calm *"What does it tell you?"* card (200-char live counter, `"One response only · Chat remains locked"`, submit button).
- **Issuer Accept / Dismiss Card on `Issue` (`/issue`):** When an issuer's discovery is in `awaiting_issuer_decision`, show the finder's profile avatar + interpretation text (if present) and **Accept & begin journey** vs. **Dismiss** actions.
- **Unlock `Journeys` Tab (`/journeys`, lazy-loaded & enabled in the 5-tab bar!):**
  - List of active & closed Journeys with counterpart avatar, Cycle/Round progress pills (`Round 1 ✓ · Round 2`), and status badge.
  - **Journey Detail workspace:**
    - If you are the active reversed **Issuer** for an open reciprocal round: inline Free-Pin `SymbolonMapComponent` + object form + `CameraCaptureComponent` to place your private reciprocal object directly for your counterpart!
    - If you are the designated **Seeker** for an open reciprocal round: live `SymbolonMapComponent` showing the private pickup pin + GPS + `CameraCaptureComponent` to submit Round 2 PoD!
    - Once **Cycle 1 Complete**: renders the 3 calm editorial choice cards matching v0.3 Wireframe 06 (**Discover more**, **Let's talk** with embedded plain-text chat once mutually opted-in, and **Find Me** public meeting pin picker + Accept/Decline), plus **Pause / Close journey** controls.

---

## 3. Out of Scope (Later Tickets)

- Real-time Laravel Reverb WebSockets push for instant chat messages (POC uses clean HTTP polling / refresh on send; Reverb drops right in next).
- Peer-to-peer file/photo sharing inside chat (explicitly undecided/deferred per v0.3).
- User blocking & abuse reporting tables (`user_blocks`, `reports` — Safety Operations ticket).
- Optional *Collection of Connections* memory gallery (`PROP-008`, unapproved).

---

## 4. Security, Privacy & Invariant Checks (Mandatory Baseline)

- **Strict Server-Side Permission Gate (`NFR-01`):** Chat (`GET/POST /messages`) and *Find Me* (`POST /meetings`) enforce `completed_cycles_count >= 1`, mutual opt-in consent, and active journey status on the server — UI visibility is UX only.
- **BOLA / IDOR (`S3`):** `JourneyPolicy` verifies `$actor->id === $journey->initiator_user_id || $actor->id === $journey->counterpart_user_id` on every single journey, round, message, and meeting endpoint.
- **Private Reciprocal Isolation (`FR-11` / `NFR-02`):** Reciprocal discoveries (`mode = reciprocal`) never appear in public `GET /api/v1/discoveries`, can only be claimed by `designated_seeker_user_id`, and revoke exact coordinates if the journey is paused or closed.
- **XSS & Contact-Bypass Prevention (`S1` / `FR-10`):** `PlainTextRule` + `NoContactInfoRule` on interpretations (200 chars, no URLs/emails/phones/`@handles`/HTML); `PlainTextRule` on chat messages (1000 chars) and meeting notes; strict Angular auto-escaping (zero `innerHTML`).
- **Location Privacy (`FR-12` / `NFR-02`):** *Find Me* stores and shares ONLY an explicitly chosen public meeting pin + timestamp — never live user GPS or home coordinates.
- **Rate Limits & Fail-Closed:** Rate limiting on interpretation, chat messages, and meeting invites; transactional state transitions via `StateTransitionEngine` with immutable `state_transitions` audit log.

---

## 5. Acceptance Criteria

- [x] **AC-1 (Optional 200-Char Interpretation):** Only the validated finder can submit one interpretation on an `awaiting_interpretation` discovery (max 200 chars; rejects HTML, URLs, emails, `@handles`, and phone numbers), transitioning `awaiting_interpretation → awaiting_issuer_decision`.
- [x] **AC-2 (Issuer Dismiss — Gift Kept, No Second Winner):** Issuer dismissing an `awaiting_issuer_decision` discovery transitions it to `dismissed`, creates no Journey, keeps chat locked, and never promotes a second-place winner.
- [x] **AC-3 (Issuer Accept & Role Reversal):** Issuer accepting transitions discovery to `accepted` and creates a 1:1 `Journey` (`reciprocal_round_open`) with Round 1 completed and Round 2 reversed (finder = Issuer, original issuer = designated Seeker).
- [x] **AC-4 (Private Reciprocal Round Completes Cycle 1):** Reversed Issuer places a `mode = reciprocal` object (invisible on public `Discover`), designated Seeker validates PoD via our 2-level GPS + Image verifier, completing Round 2 (`completed_cycles_count = 1`) and transitioning Journey `reciprocal_round_open → minimum_cycle_complete`.
- [x] **AC-5 (Chat Locked Before Cycle + Mutual Opt-In):** Chat endpoints return `403` before Cycle 1 completes or when only 1 participant consented. Once both consent, Journey transitions to `active_connected` and plain-text messages work between the two participants (third parties get `403`).
- [x] **AC-6 (Find Me & Discover More + Pause/Close):** After Cycle 1, original issuer can propose a public *Find Me* meeting pin/time (counterpart can accept/decline) or propose *Discover more* (mutual opt-in starts Cycle 2). Either participant can pause or close the Journey at any stage, immediately revoking chat/meeting/private-spot access.
- [x] **AC-7 (Angular `Journeys` Tab & Wireframe Flows):** `Journeys` tab unlocked in the 5-tab bar; Interpretation card on `Seek`, Accept/Dismiss on `Issue`, and full Reciprocal Round + Chat + *Find Me* + *Discover more* UI on `Journeys` (`DTO → Mapper → Entity`, zero `any`, zero unsafe HTML sinks).
- [x] **AC-8 (Tests & Quality):** Laravel PHPUnit tests cover AC-1 through AC-6 (including all v0.3 minimum acceptance cases), Laravel Pint passes, and Angular production build + unit tests pass with 0 warnings/errors.

---

## 6. Resolved POC Decisions (Confirmed 12 Dec 2026)

1. **Private reciprocal round interpretation:** Direct by default (no extra interpretation gate in private Round 2+ so reciprocal rounds complete cycles smoothly — KIS).
2. **Chat during extra cycles (*Discover more*):** Once earned after Cycle 1 and mutually consented, chat stays **open** during Cycle 2+ (unless paused or closed).
3. **Active Journeys cap per user:** Configurable via `SYMBOLON_MAX_ACTIVE_JOURNEYS_PER_USER` in `config/symbolon.php` (default `3` for POC testing).
