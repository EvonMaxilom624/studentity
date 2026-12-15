# M4 — Certificates, Eligibility, QR Verification & Historical Lifecycle

**Status:** planning-only; no certificate generator or public service is claimed implemented.  
**Dependencies:** accepted M1 identity/authorization; accepted M2 annual submissions, term/year enrollment and effective status; accepted M3 approved mandatory documents, trusted evidence and dependency events.  
**Purpose:** implement truthful automatic certificate eligibility, immutable issuance history, race-safe uniqueness, privacy-preserving public verification, historical reissuance and recovery-safe clearance.

## 1. Four distinct concepts

1. **Issuance authenticity:** Fact that the system genuinely issued the certificate. Remains historically true even if later revoked, superseded or outside its current year (subject to lawful verification-register retention).
2. **Lifecycle:** Issued/Active, Superseded or Revoked (with immutable events); no routine reactivation of revoked/superseded numbers.
3. **Current clearance:** A *computed* statement of present eligibility for current academic year only. Separate from issuance authenticity, lifecycle and printed PDF contents.
4. **Verification availability:** May be Confirmed, Temporarily Unverifiable (partial recovery), or No Longer Available (authorized register disposal). Neither unavailable state implies fraud or an automatic revocation.

Do not collapse these into one `valid` boolean. A historical-year reissuance displays that historical academic year and actual new issuance date; it is **not** current-year clearance.

## 2. Required eligibility policy

- User has an identity verified by authorized academic review, with no unresolved blocking duplicate/identity conflict.
- The applicable student-authored annual profile/form (including new destination-program initial form where applicable) is officially acknowledged and satisfies *applicable* required questions.
- Every applicable mandatory document has an approved **program/academic-context-specific exact version**, not merely a clean scan or a source-program approval.
- At least one applicable **term within the certificate target academic year** was verified by authorized coordinator evidence; new COR not demanded solely on routine annual/semester rollover.
- Account/status and temporal policy meet certificate *target-year* rules. Current clearance requires current-year applicability, currently eligible Active status, trusted current term/eligibility information and no revocation/supersession.
- Initial BSIT face-to-face interview is not a certificate gate.
- Late or historical completion is allowed only by approved policy/exception. Historic issue or reissue uses actual clock time and its target historic year; no backdating.

Any unknown/incomplete required authorization or data state fails closed for positive clearance/issuance. An unacknowledged admin proposal *alone* does not invalidate an otherwise official prior submission.

## 3. MongoDB physical references and uniqueness

| Collection(s) | M4 responsibilities |
|---|---|
| `certificates` | Immutable issuance records, PDF/QR artifact pointers, unique unpredictable verifier numbers, actual issued_at, target AY/program |
| `certificate_year_slots` | Unique `(student_id, academic_year_id)` slot with current operative certificate pointer, updated transactionally to prevent double issuance |
| `certificate_dependencies` | Frozen issuance-time eligibility and exact evidentiary dependencies for authorized historical reevaluation |
| `certificate_lifecycle_events` | Append-only revoked/superseded/restored decision events; no silent state mutations |
| `minimal_verification_register` | Independently governed minimal authenticity/lifecycle/clearance-related verification facts, retention and authorized disclosure |
| `academic_status_events`, `enrollment_decisions`, `annual_profiles`, `student_acknowledgments` | Authoritative M2 eligibility inputs (never copied as unrestricted public profile data) |
| `document_acceptances`, `document_versions`, `reuse_restrictions`, `document_investigations` | Authoritative M3 evidence gates and revocation/flag consequence distinctions |
| `background_jobs`, `job_results`, `audit_events`, `legal_holds`, `disposal_actions`, `recovery_reconciliations` | Retry, audit, holds, disposal and fail-closed recovery control |

**Transactional issue rule:** ensure unique slot under a real unique MongoDB index and one bounded transaction encompassing operative-slot assignment, immutable certificate creation, dependency snapshot, verification-register state and durable audit/outbox work, with collision-safe idempotent retries. A rendered PDF or outbound notification may be generated/committed in a safe idempotent job after the authoritative issuance transaction, using verified matching artifacts and compensating failure states rather than claiming a completed file when it is not.

## 4. Proposed M4 implementation slices

| Story | Deliverable | Evidence to accept |
|---|---|---|
| M4-01 | Year-targeted eligibility decision engine with traceable failure reasons | Unit matrices: profile, mandatory docs, ID, term, year, statuses, blocking conflicts |
| M4-02 | Versioned dependency snapshot at issuance/reevaluation | Exact evidence and policy versions persisted; no hidden live-only dependency |
| M4-03 | Transactional `certificate_year_slots` uniqueness + idempotent issue command | Parallel double-request race produces exactly one operative slot |
| M4-04 | Official university-approved PDF template generator and actual timestamps | No signatory/signature; branding permission gate; year+issue date correct |
| M4-05 | Secure QR/token issuance and unpredictable lookup | No name search, enumeration-resistant queries and rate limits |
| M4-06 | Public verification privacy/status projection | Name/program/AY/no/date + separated approved statuses only, no confidential reasons |
| M4-07 | Dynamic current clearance and status-effective-date recomputation | Inactive/Withdrawn/Graduated and not-current-year tests; no false positive |
| M4-08 | Material content change, program shift and supersession | New number when eligible, old number traceable but superseded; one operative slot |
| M4-09 | Confirmed evidence invalidation with historical dependency cascade | All affected target years handled; preview, MFA, retryable per-record result |
| M4-10 | Authorized restoration + historical automatic reissue | New token, original stays revoked, actual new timestamp, student notification |
| M4-11 | Minimal verification register and lawful independent retention/disposal | Disposal of underlying profile/evidence does not destroy authorized register facts |
| M4-12 | Credible post-disposal investigations | No revocation from missing/deleted evidence or inconclusive allegation; approved new evidence only |
| M4-13 | Partial-recovery fail-closed public clearance | Trusted authenticity shown if available, positive clearance blocked until authoritative sync |
| M4-14 | Idempotent asynchronous PDF/notice processing + observability | No duplicate PDF/notification; partial failure correctly marked and retryable |
| M4-15 | Full clearance and public endpoint security load/negative tests + UAT | Race, abuse, privacy, rollback, backup consistency, accessibility verified |

## 5. Certificate lifecycle state machine

```
Eligible(student, targetAcademicYear)
  -> IssueRequested(idempotency key)
  -> Transactional slot+issuance/dependency/register created
  -> PDF generation/verification artifact complete
  -> Issued certificate (authentic)
     -> Current clearance computed from live authoritative state
     -> Material change: Superseded (eligible replacement gets new number)
     -> Confirmed invalid evidence or admin final revocation: Revoked
     -> Authorized global restoration or approved historic completion:
        reevaluate target year; new-number certificate if eligible; original revoked stays revoked
```

- Existing prior-year certificates remain authentic if truly issued, but do **not** satisfy current-year clearance.
- Reactivation may restore *current clearance* for an existing nonrevoked nonsuperseded applicable-year certificate if content and evidence are unchanged; it must **not** resurrect an old revoked/superseded identifier.
- The system must distinguish `authentic_but_revoked` from `not_found/unavailable`, without public fraud allegations or details.
- For historical issuance, evaluate applicable **target-year** records; never require a different current-year enrollment as a substitute.

## 6. Public verification and privacy contract

**Input:** QR token or unpredictable certificate number. No account needed. No name-based search.

**Allowed output after separately approved privacy release:** student full name, academic program, academic year, certificate number, actual issue date, and **separate** authenticity, lifecycle, and current-clearance states. Exact labels/text need approved institutional wording. No System ID, official ID, birth date, contact data, interview answers, private reasons, upload links or allegations.

**Abuse defenses:** randomly generated high-entropy tokens, constant/neutral responses where needed to resist enumeration, limits, minimal logs, no search/autocomplete, approved retention of verification logs and private audit events.

**Availability:** If the minimal register is lawfully disposed, neutral *No Longer Available for Online Verification* message; do not say forged. During partial disaster recovery, show trustworthy issued/lifecycle information where authorized, but clearance is *Temporarily Unverifiable* until current authoritative state reconciles. Never infer revocation from missing data.

## 7. Recovery and post-disposal rules

- **AUD-10:** independent minimal verification register must have separately university-approved purpose/legal basis/retention/access/public disclosure; underlying profile or evidence may be lawfully disposed first.
- **AUD-11:** a credible new official source may justify a controlled investigation; inconclusive findings preserve existing status. Do not reconstruct destroyed evidence, infer fraud from disposal, or disclose private allegations.
- **AUD-12:** fail closed if restored certificate, academic or evidence data are inconsistent. Current clearance can be Valid only from reliably consistent sufficiently current authoritative data. Surface a neutral *Current Clearance Temporarily Unverifiable* status otherwise.
- **AUD-13:** production recovery security reconciliation prevents restoration of revoked user privileges; M4 admin operations must recheck trusted current authorization and MFA.
- **OD-14/15/24:** retention holds, RPO/RTO, backup drills and restoration validation apply across certificate register, files, dependency snapshots and security journals.

## 8. Acceptance matrix / edge cases

- Two concurrent eligibility/issuance calls for same student+AY cause one operative certificate slot, with repeat request returning same logical result.
- Duplicate academic identity and incomplete required document review block issuance but not initial profile submission.
- Current-year Active but no verified term → no certificate; prior-year properly verified term cannot satisfy this year automatically.
- Completion of a permitted historic year after turnover triggers truthful historic issuance with actual issue timestamp; no current clearance.
- Current-year certificate after a future-effective status change retains current clearance only until authorized effective time and then changes without false retroactive decision history.
- M3 global investigation flag alone preserves existing operative approval and clearance; confirmed authorized decision, not mere flag, initiates retroactive revocation.
- Global invalidation mid-batch must not misrepresent partial results; reprocessing converges without double issue.
- Restored evidence yields new identifiers on eligible historic years, revoked original remains revoked.
- Public verification returns approved minimum data and three independently distinguished status dimensions.
- Retention removes underlying personal evidence when authorized while the approved minimal verification register still verifies genuine issue facts until its own lawful disposal.
- During partial recovery, stale academic status never generates a positive current-clearance result.
- Public endpoints resist token guessing and excessive requests, without exposing confidential audit trails.

## 9. Institutional release gates

The university must approve official certificate wording/recognition of unsigned PDFs, branding permissions, public data disclosure, minimal-register retention and lawful basis, record disposal, hosting/privacy and production go-live. Synthetic proof-of-concept PDF and verification flows may be developed before such approvals but must never be represented as official.

## 10. Traceability candidates

FR-CER-001–021; FR-ACA-003/006/020; FR-DOC-021–027; FR-NOT-010; BR-024–027/031/035; AC-032/033/036–039/053/054/059; WF-08/09/11/12; OD-11/14/15/19/25/29/31; AUD-10/11/12/13. Codex must reconcile to current SRS v1.1 final identifiers and OpenAPI contracts.
