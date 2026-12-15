# M3 — Document Management, Security, Review & Approval

**Status:** planning-only  
**Dependencies:** M1 permission/authentication foundation, approved M2 student/program/AY contexts; physical storage/scanning adapter spike, MongoDB transaction/index validation.  
**Purpose:** securely accept, inspect, version, review, and authorize student evidence without allowing unsafe uploads or cross-program approval leaks.

## 1. Scope

- University-approved, versioned and conditionally applicable document catalogue, including institutionally approved equivalents.
- Routine / Restricted / Highly Restricted classification; independent **status/view/download/verify/revoke/export** permissions, default deny and full audit.
- Mobile capture/gallery and desktop files; JPG/JPEG/PNG/PDF formats, ordered multi-page evidence, secure previews, page replacement, quality warnings, originals and optimized derivatives.
- Initial proposed max caps: student portrait 5 MB JPEG/PNG; scanned images 10 MB each; PDF 20 MB; these are administrative defaults subject to approved tested constraints rather than guarantees.
- Protected temporary storage, server-verified content and malware scanning **before** document release to ordinary view/download/review.
- Program/year-specific acceptance of exact current version; inspected versions required for bulk approval.
- Reviewed bulk operations, aging/targets/reminders, and safe partial retries.
- Local revocations independent of university-wide investigations; authorized global invalidation/restoration with historical dependency impact and idempotent propagation.
- Retention, archive, legal holds, authorized disposal and backup-restoration implications.

**Not in M3:** final certificate PDF issuance and public verification (M4), generalized OCR, e-signatures, automated fraud verdicts, formal rejection appeal process, physical interview booking.

## 2. Hard security and business invariants

1. **Quarantine first:** No ordinary document preview, download, review, approved reuse or export until validation+malware scan have cleared the exact stored object/version. Missing scanner/timeout/unknown verdict means Pending Security Check, not clean.
2. **Do not use a global `Approved` field.** Artifact upload state, page inspection, exact version review, program-specific acceptance and global invalidation/investigation are distinct dimensions.
3. **One program's acceptance is not another's.** A receiving program must make its own scoped acceptance under currently applicable rules and approved equivalents; no coordinator receives file permissions from another program's decision.
4. **New cross-program reuse blocked while flagged for global investigation** (OD-18/26); opening a flag alone does not revoke previously approved independent acceptances or invalidate existing certificates. Local revocation remains locally effective.
5. **Actual version inspected:** A page replacement creates a new immutable document version. Re-review is required for the new version; stale review markers and batch approvals cannot carry forward.
6. **Unlimited resubmission attempts** are not unlimited bandwidth/storage. Apply rate/size limits, approved version retention and holds.
7. **Manual academic authenticity decisions.** Malware scan and legibility hints are not academic approval. Quality warnings never auto-reject solely for blur, orientation, cropping or photo background.
8. **Global impact controls:** Confirmed invalidity demands authorized investigation evidence, impact preview, MFA/explicit final administrator authorization, per-record outcomes and safe retries. Global restoration similarly requires administrator authorization and does not silently restore independent program acceptances.
9. **Sensitive data restrictions:** No presigned/publicly listable storage URLs, unrestricted document previews, unsecured email attachments or sensitive log contents.
10. **Retention:** Original and replacement evidence follow university category schedules and holds; prior versions are not overwritten, but no indefinite retention is assumed. Backups and restored data must respect authorized disposal.

## 3. Storage and MongoDB model

| Collection / embedded structures | Responsibility |
|---|---|
| `document_catalogue_versions` with embedded `requirements[]` | Approved per program/class/year/term required types, accepted equivalents, sensitivity and versioned requirement keys |
| `upload_intents` | Authenticated, scoped, short-lived upload permit and expected format/size information |
| `stored_objects` with bounded `quality_warnings[]` | Private object metadata, checksum, isolation location, safety state, original/derivative reference |
| `security_checks` | File magic/structural results, scan engine/verdict/failures, version, timestamps, release decision |
| `document_artifacts`, `document_versions` with embedded `pages[]` | Stable artifact ID, immutable version/page manifest and content dependencies |
| `document_page_reviews` | Reviewer inspection of exact (version ID, page key) and reasons |
| `document_acceptances` | Program, academic context, catalogue version, stable requirement key, exact artifact version and decision |
| `reuse_restrictions`, `document_investigations`, `investigation_evidence`, `investigation_decisions` | Flags, risk outcomes, cross-program restrictions and global authority |
| `background_jobs`, `job_results`, `audit_events`, `legal_holds`, `retention_policies`, `disposal_actions` | Retryable cascades, audit, holds and lawful disposition |

**Object store rule:** MongoDB holds metadata and decision records; bytes are stored only in isolated private object storage. Separate quarantined objects and authorized cleared derivatives using protected storage policies. Do not infer clean status from a filename or client-provided MIME type.

**MongoDB transactions:** For accepted/revoked decision + audit/outbox + affected-index update, require atomicity. For long multi-student invalidation, use durable job/correlation record, per-record transaction boundaries and idempotent retry; don't wrap an unbounded multi-hour job in one transaction.

## 4. Recommended M3 implementation slices

| Story | Deliverable | Exit evidence |
|---|---|---|
| M3-01 | Policy catalogue draft, official approval and publish guard | Unapproved config cannot become active; version snapshots preserved |
| M3-02 | Document category/field permission service and deny-by-default file gateway | Cross-program and Highly Restricted negative tests |
| M3-03 | Storage adapter and upload intent with strict caps, formats, path isolation | Oversize, wrong extension/MIME/magic, expired intent rejected |
| M3-04 | Malware/structural scanner adapter and quarantine state machine | Scanner offline, timed out or unsafe never releases file |
| M3-05 | Safe preview/quality pipeline, authorized optimization, original retention | No unsafe preview; warnings informative; originals traceable |
| M3-06 | Artifact+ordered-page manifest and immutable versions | Stable IDs and order; exact page references remain consistent |
| M3-07 | Per-page rejection, reason, partial replacement and resubmission | New version invalidates previous review readiness |
| M3-08 | Coordinator review queues and independent program acceptances | Unauthorized status/file/review access blocked |
| M3-09 | Reviewed bulk approval and stale-version revalidation | Only marked Reviewed exact-version entries approved; partial failure visible |
| M3-10 | Business-day review clocks, reminders and escalation | Return-for-correction closes reviewer clock; +2-day admin escalation |
| M3-11 | Shared evidence reuse restrictions, local revocation | Existing cross-program acceptance survives flag; new reuse blocked |
| M3-12 | Global investigation, confirmed invalidation, restoration | Risk corroboration, MFA, preview, approval, no silent auto restoration |
| M3-13 | Dependency/outbox contract for M4 historical certificate reevaluation | No false successful batch status; safe retry and accurate student notice |
| M3-14 | Storage retention, legal hold, disposal and restoration checks | No held record disposal, no deleted file resurrected on restore |
| M3-15 | Full M3 security/accessibility/UAT and threat testing | Critical upload and cross-program tests pass, evidence signed |

## 5. End-to-end state flow

```
Requested upload
  -> UploadIntent (short-lived, scoped)
  -> Quarantined Object (private only)
  -> MIME/magic/structural and malware check
     -> Scan failed/unavailable: PendingSecurityCheck (no preview/review)
     -> Unsafe: Isolated/Rejected (clean replacement allowed)
     -> Cleared: safe preview/optimized derivative available to permitted viewers
  -> Immutable DocumentVersion (ordered pages[])
  -> Program-specific Reviewed/Approved or Rejected/Correction Required
  -> Page replacement => new version => reinspection and reapproval
  -> Optional authorized local/global revocation or restoration
  -> M4 reevaluation event (M4 responsible for certificate lifecycle)
```

Every transition must preserve actor, time, exact version, program+academic context, permission decision, reason and relevant policy version. User communication is protected; external email does not include sensitive attachments/allegations.

## 6. API capability groups (names must match current OpenAPI)

- Document requirement catalogue/version retrieval by program/classification/year/term.
- Upload intent request, transfer receipt, security check state polling, permitted preview/download.
- Student artifact/page manifest, replacement and correction reason history.
- Coordinator filtered queues, page review, version-specific accept/reject/revoke and guarded bulk review/approve.
- Administrator investigation opening, evidence requests, impact preview, MFA-protected global decision, retry status and approved restoration.
- Legal-hold/retention administration under designated university authority and auditable disposal.

No API may return an object-store key that bypasses authorization. All read paths enforce a fresh server-side check, even when the UI already hides a file.

## 7. Acceptance and negative test matrix

- Upload rejection: unsupported extension, MIME/signature mismatch, oversize, malformed PDF, executable payload, untrusted image transform, suspicious content.
- Malware engine outage / timeout / unknown verdict results in Pending Security Check and zero ordinary file access.
- Quarantined file cannot be guessed or downloaded from a URL, and coordinator cannot approve it.
- High-risk documents require distinct view/download/verify/export grants; status-only access does not imply file access.
- Student may replace only page 2 of a 3-page artifact; page ordering and prior version remain immutable, new version is Pending Review.
- Bulk operation refuses unreviewed/stale exact versions and reports per-record outcomes/retries.
- Existing Program A/B acceptance continues during unconfirmed flag, while **new** unrelated program reuse is refused.
- Coordinator A's local revocation never directly changes B's independent acceptance.
- Confirmed global invalidation requires impact preview, authorized MFA final decision, and produces durable idempotent dependency results.
- Replacement approved locally does not silently undo university-wide invalidation. After central restoration, M4 controls actual historical cert reissuance.
- Retention tests honor holds, approved schedules, backup recovery consistency and no silent overwrite or indefinite data collection.

## 8. Institutional and integration gates

- Exact policy catalogue and accepted equivalents require university academic approval.
- Category-level retention, holds and disposal require university records authority.
- Storage/scanning providers, private regions and processing arrangements require university security/privacy/IT authorization before real data.
- Review-clock defaults are proposed until approved by relevant university authority; clocks must use the institution's policy timezone.
- M4 must consume an event including scope, exact artifact/version, decision ID, AY/program impact, correlation/idempotency key, outcome and authoritative timestamp.

**M3 readiness for M4:** every mandatory document requirement can be evaluated authoritatively, without false approvals or unsafe files, and dependency events have stable replay semantics. Passing M3 alone does **not** issue certificates.

## 9. Traceability candidates

FR-DOC-001–033; FR-NOT-004/007/008/010; FR-OPS-004/014; BR-013/014/019–025/032–035; AC-024–033/050–052/059; WF-03/04/08/09/12; OD-06/09/13/14/18/19/26/28; AUD-10/11/12. Exact IDs must be verified against the authoritative SRS v1.1 in the actual repository.
