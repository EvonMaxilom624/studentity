# M2 — Student Profiling & Academic Records

**Status:** planned, implementation not verified  
**Dependencies:** M1 accepted identity, sessions, server authorization, audited actions, official notice/acknowledgment controls.  
**Purpose:** implement the approved BSIT first-profile, academic-year, program, enrollment, renewal, and controlled correction journeys **without yet treating document approval or certificate issuance as complete**.

## 1. Scope and non-goals

**In scope:** authorized academic years, terms, versioned calendars, program assignments, student classifications, provisional vs verified academic identity, verified year levels, annual profiles, BSIT initial one-time questionnaire, explicit student acknowledgments, official template rendering, retained snapshots, annual renewal, correction windows/exceptions, effective-dated status decisions, reactivation and program-shift records, documented interview events (not a certificate gate), roster import/term confirmation, and distinct progress/readiness indicators.

**Deferred/out of scope:** drag-and-drop full form designer (P2); advanced multi-program onboarding (beyond configuration needed for BSIT); OCR; interview booking; M3 final upload/review workflow; M4 certificate issue/verification; unapproved university forms/identifiable data.

## 2. Required invariants

1. One permanent System ID per person across enrollment changes, years, shifts and second degrees. The official Student ID may be provisional, and verification is never inferred from self-entry.
2. Each student has at most one authoritative annual profile per academic year; updates create versioned/acknowledged submissions, not silent overwrites.
3. The initial full BSIT questionnaire is completed **once on first BSIT profiling**; annual renewals carry it forward rather than asking it again. A destination program can require its own initial questionnaire.
4. Student-authored official submissions require authenticated student typed-name plus explicit declaration acknowledgement tied to exact content, form and notice versions, and timestamps. Administrator-proposed edits never fabricate this acknowledgement.
5. Progress percentage = valid answered **applicable required** questions / all **applicable required** questions. Exclude optional, not-applicable and interview questions; show document, identity, enrollment and certificate eligibility separately.
6. Students can submit forms with missing documents. Document approval and certificate eligibility remain separate workflows.
7. Active students may begin annual profiling when a new year opens, but verified enrollment requires authorized coordinator confirmation for an applicable term of that **same academic year**. Never force new COR solely because a year/term changed.
8. University-approved academic calendars distinguish opening, on-time deadline and final closure. Historical work is permitted only by the approved timeframe and scoped exceptions, with truthful Late status and no backdating.
9. Graduated, Inactive and Withdrawn ordinarily have retained historical read-only access. Restricted reactivation requests and specifically authorized historical-only completion exceptions do not grant general current-year edit/clearance access.
10. Academic statuses carry *effective_at* and actual *approved_at* separately; clearance consequences apply on the approved effective timeline, preserving decision history.
11. Shifts require System Administrator final authorization; preserve source program history. Same-program reactivation is coordinator-approved when evidence permits; graduate entering another program first needs administrator-approved program change.
12. Interview event date is entered by the authorized coordinator **after** the face-to-face interview; printable initial BSIT interview date is blank until this fact exists under the approved printing rule; interview is not a completion/certificate gate.

## 3. MongoDB domain boundaries

Use the **actual migrated validators/indices**; do not create duplicate collections or rework M0 storage unreviewed.

| Collection(s) in existing mapping | M2 responsibilities |
|---|---|
| `academic_years`, `terms`, `calendar_versions`, `programs`, `departments` | Governing academic structures and calendar-policy versions |
| `program_assignments`, `academic_status_events`, `academic_status_reason_codes`, `academic_requests` | Program/state timelines, review and authority history |
| `annual_profiles`, `profile_revisions` | Student-year lifecycle and immutable revision chain |
| `form_versions`, `field_catalogue_versions` | Approved, versioned question and field definitions (embedded `questions[]`, `fields[]`) |
| `student_acknowledgments`, `admin_change_proposals`, `correction_exceptions` | Attestation evidence, scoped corrections, student accept/reject/modify |
| `enrollment_decisions`, `roster_imports`, `roster_rows` | Term/year confirmation and reviewed import outcomes |
| `interview_events` | Actual, post-event interview facts, separate from student answer snapshots |
| `identity_verifications`, `users`, `student_identifiers` | M1-owned authoritative identity references; M2 must not rewrite them silently |
| `institutional_approvals`, `audit_events` | Approved configuration gate and accountable operational changes |

**Embedding rule:** Versioned definitions may embed bounded questions and field permissions; individual response revisions, approval decisions, academic events, and interviews remain independent records with provenance. Reference IDs are stable and MongoDB references require server-side existence and access checks.

## 4. Suggested slices, in dependency order

| Story | Deliverable | Key dependency | Exit evidence |
|---|---|---|---|
| M2-01 | Academic/program/term catalog read services and default-deny admin configuration | M1 roles, M0 collections | Unauthorized publication blocked; no duplicate active version |
| M2-02 | Academic calendar versioning, opening/cutoff/closure and extension impact preview | M2-01 | Boundary-time, retroactive audit and timezone tests |
| M2-03 | Institutional field catalogue and applicability evaluation | M2-01 | Required/conditional/optional/not-collected tests, privacy permission tests |
| M2-04 | Approved BSIT form definitions and fixed printable template mapping | M2-03 | Faithful rendered prompts, blank interview date, continuation page tests |
| M2-05 | Mobile-first annual-profile draft wizard, autosave and student-year uniqueness | M2-03/04 | Concurrent draft/resume tests; no duplicate official profile |
| M2-06 | Official submit and student acknowledgement snapshots | M2-05 | Content hash/version binding, anti-forgery, replay tests |
| M2-07 | Student-visible separate progress, readiness and Late status | M2-02/03/06 | Denominator tests; no false clearance claim |
| M2-08 | Annual renewal/previous-year carryover | M2-06 | Initial BSIT questions not repeated; preserved old version |
| M2-09 | Correction windows, scoped exceptions and admin proposed edits | M2-02/06 | Expiry, student accept/reject/modify, immutable history |
| M2-10 | Academic status, year-level verified changes and reactivation/shift requests | M2-01 and M1 identity verification | Approval/effective-date, state, former coordinator read-only checks |
| M2-11 | Term enrollment verification and reviewed roster import | M2-01/10 | Ambiguous rows held; verified attributes never overwritten |
| M2-12 | Interview event tracking and permission-aware printable output | M2-04/06 | Actual coordinator-entered date, no eligibility impact |
| M2-13 | Integration with M3 readiness-contract placeholders and M4 reevaluation events | M2-07/10/11 | Event contract/idempotency verified; no certificate issued in M2 |
| M2-14 | M2 end-to-end BSIT UAT and negative security tests | All above | Three roles, authorization, browser/accessibility and rollback evidence |

**Implementation pacing:** small PRs—policy/catalogue first, then authoring, academic history, import, and integration. Build tests with each slice; do not defer all quality checks to the final PR.

## 5. State and transaction contracts

- `AnnualProfile`: Draft → Submitted/Acknowledged → RevisionDraft → Submitted/Acknowledged; submitted versions immutable, rejected/stale drafts cannot overwrite.
- `AdminProposal`: Proposed → StudentAccepted/Modified/Rejected or Withdrawn/Expired; pending alone does **not** affect official submission or clearance.
- `AcademicStatus`: immutable decision event with actor, reason, source, approved_at, effective_at; current derived status evaluated in university timezone, not naively overwritten.
- `RosterImport`: Uploaded → Mapped → Validated → AwaitingApproval → Applied/PartialFailure; ambiguous identity rows never auto-confirmed.
- Use unique student+academic-year invariant; optimistic version checks for edits; MongoDB transactions for snapshots+acknowledgments+audit/outbox when one logical decision spans records; recoverable operations on retries.
- `EnrollmentDecision` explicitly scoped to student, academic_year and term with evidence and verifier; do not confuse a historical COR with current-year verification.

## 6. API capability groups (route names MUST be reconciled with current OpenAPI)

- Read current year/terms, program/classification and versioned applicable form rules.
- Create/load/save annual draft; submit student acknowledgement; display official history and downloadable permitted form.
- Preview correction window; create/submit revision; view/respond to administrator proposal.
- Coordinator academic verification and enrollment review; request/approve status and reactivation/shift by authorized role.
- Roster upload validation, per-record matching, preview, manual resolution, applied outcomes.
- Interview event record/review and historical access; report separate profile/identity/enrollment/document readiness.

**For every operation:** specify request/response, role/ownership/field filtering, audit event, expected errors, idempotency, version check, rate limit where relevant, and minimum integration tests. Existing OpenAPI v0.1 route IDs are authoritative until intentionally versioned and reviewed.

## 7. Acceptance scenarios and blockers

- First BSIT profile works with missing documents, while showing a distinct document-pending state.
- 100% form completion does not falsely imply certificate eligibility.
- Verified academic year term confirmation persists through next term unless an actual disqualifying status change applies.
- Closed correction window blocks direct API writes; permitted exception expires, preserves audit and scope.
- Prior recognized submissions retain original wording and form version after new configuration publication.
- Coordinator from Program B cannot view/edit restricted Program A profile/evidence.
- An inactive/withdrawn student cannot use ordinary profiling endpoints; scoped reactivation/historical exception works independently.
- Shift changes coordinator authority only after System Administrator approval, never backdates source history.
- A student cannot self-assert verified year-level/status or forge another student's acknowledgement.
- Ambiguous roster matching is held for manual review; no auto merge or silent academic overwrite.

**Gate before implementation:** current M1 authorization/session and identity verification contracts accepted; university official BSIT template/calendar/fields can be developed with *synthetic test versions*, but they may not be publicly represented as official without the relevant institutional approval.

**Milestone acceptance:** all M2-critical tests pass, accessibility/browser review recorded, latest stable Git reference and no unresolved critical/high defects; project owner reviews evidence. M2 completion does not by itself authorize production student intake.

## 8. Traceability candidates

FR-ACA-001–025; FR-PRO-001–022; FR-FRM-001–017; FR-INT-001–008; FR-RPT-014; BR-004–012/015–018/030/036–037; WF-01/02/05/06/07/10; OD-02–11, OD-22/23/27–30. **Codex must verify numbering and any newer clauses in the actual SRS v1.1.**
