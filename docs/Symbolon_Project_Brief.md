# Project Symbolon — Development handover
**Codename confirmed:** 11 December 2026  
**Former codename:** FindMe Project  
**Baseline:** General System Requirements v0.3 (7 December 2026)  
**Headline:** Meet through things. Connect through meaning.  
**Closing line:** First you find something. Then you discover someone.

## Project instructions
Treat Symbolon as the internal development codename, superseding FindMe; commercial branding is not decided. Preserve the established business rules below. Distinguish approved decisions, proposed implementations and open questions; do not silently treat suggestions as final requirements. Keep this brief and the requirements document as the baseline for future product, UX and engineering work. Maintain versioned requirements and a decision register as the product evolves.

## Purpose and pitch
Symbolon is not a dating application. It is an object-led social discovery platform in which people discover each other through meaningful, real-world physical exchanges. An issuer leaves an object that expresses personality, interests, experience or values. Others seek it, optionally interpret its meaning, and the accepted finder reciprocates. After the minimum mutual exchange, participants may converse, deepen their discovery or agree to meet. The focus is human connection, curiosity and exploration, not appearance, romantic matching, popularity or instant messaging.

The codename comes from the ancient Greek symbolon (σύμβολον), a physical recognition token that could consist of two matching pieces retained by different parties, allowing recognition even between strangers. It reflects symbolism, reciprocity and the recognition of others through objects. Trademark/domain clearance is deferred.

## Established product and interaction rules
- Any user can be Issuer or Seeker; roles are discovery-specific.
- Profiles expose at most three photos, age, description, interests, display name and coarse region; no personal precise location, live position or detailed travel history. Limit detailed profile filtering during early adoption.
- An issuer registers an object, captures a clear in-app photograph at an approved physical location and submits placement evidence. After moderation and validation the discovery is opened.
- Multiple eligible seekers can enroll in the initial open discovery. One successful validated claim wins; chat and direct file exchanges remain disabled.
- A seeker submits a fresh photo at the spot, with location/time/capture evidence. The system compares it with the issuer reference and validates the physical find. No raw proof photos are exchanged between participants.
- A successful claim and a social acceptance are distinct. The issuer may optionally require a short interpretation of what the object means to them, and accept or dismiss the seeker based on this response. The gift remains collected if dismissed.
- An accepted first discovery leads to role reversal: the initial seeker issues an object for the initial issuer. The minimum cycle is two validated transfers, one in each direction. A round is one transfer; a cycle is two; a journey is an accepted relationship with continuing rounds.
- After the minimum cycle, the original issuer can propose additional cycles, conversation or the Find Me meeting phase. Any participant can withdraw. No compulsory meeting.

## Safety and verification
No written messages, personal photographs, real or replica weapons, extremist, racist or misogynistic symbols, dangerous materials, trackers, cash/high-value objects, food or sealed contents. Favor clean, low-value, inspectable owned objects that are freely gifted. Reject unsafe locations; no trespass, private homes, hazardous searches, digging or unsafe traffic exposure. Allow report, block, pause and withdrawal at all stages.
- Proposed pilot model: managed approved spots with permission; delayed release; no live user tracking. Exact object spot shown only to eligible enrolled seekers after release, never precise issuer location.
- Proof of Discovery (PoD): moderation/OCR/symbol checks; image quality; instance similarity, scene similarity, GPS accuracy, time/capture challenge and replay controls. Distinguish category classification from same-item verification. No single score is proof of possession. Manual review/retry/reject for uncertain cases.
- Claim arbitration: atomic reservations, unique successful claim, idempotency, pause concurrent searches while pending. Proposed tie-breaker: first valid submitted proof in server receipt order, not AI completion time. Reopen only when object availability is confirmed.
- Proposed permission model: private reciprocal round, mutual opt-in for chat, further rounds and meeting; Find Me shares an agreed public meeting pin/time rather than home or live GPS. Chat eligibility after cycle and actual consent are distinct. File exchange after minimum remains undecided.

## UX direction
Object-led, not a swipe-based profile deck. Five navigation destinations: Discover, Issue, Seek, Journeys, Me. Chat lives inside the established journey. Six wireframes in v0.3: discover dashboard, issuer placement, seeker map, verification, interpretation and cycle-completion choices.
Organic editorial visual identity: Forest #2D4A3B, Paper #F4F0E7, Sand #DCC7A0, Clay #B67850, Ink #25312B. Candidate fonts: Lora/Playfair Display and Inter/DM Sans. Natural textures, analog photography, generous whitespace, simple maps. No romantic icons, popularity rankings, public leaderboards, countdowns or speed incentives.
User-facing phrases: Begin a discovery; Successful discovery; Discover a little more; Let's talk. Keep proof approval separate from social acceptance.

## Candidate development architecture (not final)
- Angular + Ionic/Capacitor mobile client; Laravel API; PostgreSQL/PostGIS for geospatial queries; replaceable Python/FastAPI verification service (ML Kit, embeddings, OpenCV); private evidence storage, queues, push and WebSockets.
- Domain: User/Profile, Object/Placement, CollectionPoint/Evidence, Discovery/Entry/Claim, InterpretationChallenge/Response, Journey/Round/Cycle, Consent/Meeting/Message, ModerationCase/Report.
- Backend enforces every permission and transition; authentication, encryption, restricted access, retention/deletion policy, audit, and reliable concurrency. No production security or legal compliance claim yet.
- Suggested repo names only: symbolon-core, symbolon-api, symbolon-mobile, symbolon-discovery-engine, symbolon-object-verification, symbolon-admin. No repositories or implementation were established in this conversation.

## Proposed defaults and decisions still open
- Adult-only pilot, contribution-first active participation, passive browsing first, one active object/journey per user, 3–5 seekers per open discovery; validate before committing.
- Initial object limits: 15 × 10 × 10 cm, 250 g, €10; incidental manufacturer's markings unresolved.
- Optional one-way moderated interpretation up to 200 characters; no handles, phone numbers, links, attachments or replies. Decide whether this repeats in private rounds.
- Example proof weights (not calibrated): object 45%, scene 20%, GPS 20%, capture integrity 15%; 85+ approval candidate, 65–84 further evidence, below 65 review/rejection. Critical safety gates override. Do not expose score as certainty.
- Decide approved-spot network, first pilot area, retrieval responsibilities, age/identity assurance, expiry, retry, tie-breaker, review SLAs and chat behavior during extra cycles.
- Defer commercial naming, revenue, smart lockers, advanced filters, paid visibility, payments, marketplace, AR and public leaderboards.

## MVP and next engineering work
1. Foundation: authentication, limited profiles, coarse discovery and onboarding.
2. Exchange: approved spots, object capture, placement moderation, seeker enrollment and claim reservation.
3. Verification: private capture, manual approval and same-object similarity experiments.
4. Journey: interpretation, issuer decision, private role reversal, minimum cycle, consent-driven chat/meeting.
5. Operations: moderation, reporting, blocking, expiry/retrieval, audit, notifications and analytics.
Technical experiment 001: register 20–30 items; test multiple angles and lighting/weather, visually similar different items, wrong locations, replay and poor GPS using human ground truth. Measure false accepts/rejects, recapture burden and costs.
Core acceptance tests: no unapproved publication; exactly one accepted concurrent claim; invalid/replayed evidence cannot advance; dismissed interpretation closes discovery without a second winner; one round keeps chat locked; two opposite validated rounds create chat/meeting eligibility; no consent/blocked user means no disclosure.
Primary product metric: accepted first discoveries completing a reciprocal cycle. Also measure participation, completion, consent, safety incidents, abandoned objects, moderation burden and validation errors.

## Existing reference files
The two files below are equivalent editable versions of the 15-page requirements baseline, including seven technical diagrams and six UX mockups. Preserve them as historical v0.3 documents; interpret references to FindMe as Symbolon, the new internal codename. Do not confuse Find Me (the optional meeting phase) with the former project name. The .docx is the recommended primary source.
- [FindMe_Project_General_System_Requirements_v0.3.docx](https://chatgpt.com/library?file_id=libfile_a0ca639370e88191b032692417be7680&account_id=personal)
- [FindMe_Project_General_System_Requirements_v0.3.doc](https://chatgpt.com/library?file_id=libfile_2a5592caf0e48191b800ad82df5f4900&account_id=personal)

## Resume from here
Use Symbolon in all future work. The next suggested milestone is a small supervised proof-of-discovery prototype plus validation of the onboarding and multi-seeker mechanics, before committing to a full mobile architecture. All technical choices above remain candidates unless explicitly confirmed by the project owner.
