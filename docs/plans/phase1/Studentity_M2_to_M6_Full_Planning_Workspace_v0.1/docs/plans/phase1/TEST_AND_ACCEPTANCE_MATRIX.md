# M2–M4 Verification & Release Evidence Matrix

This file defines **required proof**, not executed test results. Every row needs a link to automated test(s), relevant requirement ID(s), and an accepted Git commit in the live repository.

| Test ID | Milestone | Type | Scenario | Pass criterion |
|---|---|---|---|---|
| M2-T01 | M2 | Integration | First BSIT form + mandatory biodata | Correct applicable required fields; official submission immutable |
| M2-T02 | M2 | Negative | Form unapproved/inactive | Cannot be used for official submissions |
| M2-T03 | M2 | Negative | Cross-program coordinator access | Denied for all protected reads/writes |
| M2-T04 | M2 | Concurrency | Duplicate student/year profile creation | One authoritative annual profile; safe repeat |
| M2-T05 | M2 | Integration | Typed-name student acknowledgment | Exact content and rules version bound; no forged admin signature |
| M2-T06 | M2 | Boundary | Correction open/closed/exception expiry | Server enforces institutional timezone and scope |
| M2-T07 | M2 | History | Annual renewal | Initial BSIT questionnaire not repeated; original snapshots preserved |
| M2-T08 | M2 | Domain | Completion percentage | Conditional/optional/not-applicable correct; interview excluded |
| M2-T09 | M2 | Boundary | Academic-year rollover and late/closure | Correct original-year records; no backdating/current-year substitution |
| M2-T10 | M2 | Authority | Status approved-at vs effective-at | Clearance source state changes at correct time; audit immutable |
| M2-T11 | M2 | Domain | Same-program reactivation vs program shift | Correct separate authority; current role transfer |
| M2-T12 | M2 | Negative | Roster ambiguous or conflicting | Held manual; no verified identity/year-level overwrite |
| M2-T13 | M2 | Domain | Interview not attended | Does not block profile completion/certificate inputs |
| M2-T14 | M2 | Render | BSIT printed form and long answers | Clean official layout, no handwriting, blank interview date when unrecorded |
| M3-T01 | M3 | Security | Scanner unavailable / timeout | Quarantine remains inaccessible and unreviewable |
| M3-T02 | M3 | Security | Malicious, malformed or MIME mismatch | Isolated/rejected, no ordinary preview/download |
| M3-T03 | M3 | Boundary | Large file / invalid format | Server limit and signature check enforced |
| M3-T04 | M3 | Access | Status-only vs view/download/verify | Separate privileges enforced, including Highly Restricted |
| M3-T05 | M3 | History | Page replacement | New version, preserved other pages and prior approval provenance |
| M3-T06 | M3 | Concurrency | Stale batch approval | Rejected when inspected version changed |
| M3-T07 | M3 | Authority | Cross-program acceptance | Receiving program must independently authorize |
| M3-T08 | M3 | Domain | Active global investigation flag | Existing approvals retained; new reuse refused |
| M3-T09 | M3 | Domain | Local revocation | Other programs' approvals unchanged |
| M3-T10 | M3 | Security | Global confirmed invalidation | MFA/preview/authorized decision, affected-year records traceable |
| M3-T11 | M3 | Recovery | Partial invalidation retry | Exact outcomes and idempotent convergence |
| M3-T12 | M3 | Retention | Legal hold, archive and restored backup | Held evidence not disposed, lawfully disposed evidence not resurrected |
| M3-T13 | M3 | Accessibility | Multi-page previews and warning notices | Keyboard/assistive access, warning not auto academic rejection |
| M4-T01 | M4 | Domain | Positive issue with all gates | Exactly one authentic student/year operative certificate |
| M4-T02 | M4 | Negative | Missing term, identity, acknowledged form or document | Issuance refused with safe status |
| M4-T03 | M4 | Concurrency | Simultaneous issue commands | Unique year slot and immutable audit, no double issuance |
| M4-T04 | M4 | History | Material shift or content change | Old superseded; new number only if destination eligible |
| M4-T05 | M4 | Domain | Current-year status becomes inactive | Historic issue remains authentic, clearance not valid |
| M4-T06 | M4 | Domain | Nonrevoked reactivation | Clearance may resume without new PDF only if unchanged and eligible |
| M4-T07 | M4 | Domain | Revoked / superseded reactivation | Old number never silently regains operative status |
| M4-T08 | M4 | History | Cross-year invalidation / restoration | Original revoked, distinct truthful historical new issue |
| M4-T09 | M4 | Privacy | Public verify valid/revoked/not found | Only approved fields; no allegations, private IDs or docs |
| M4-T10 | M4 | Security | QR guessing/enumeration | Rate limit and anti-enumeration; no name search |
| M4-T11 | M4 | Retention | Profile disposed but minimal register retained | Authentic facts verifiable during separately approved period |
| M4-T12 | M4 | Retention | Register lawfully disposed | Neutral unavailable, never declares forgery |
| M4-T13 | M4 | Policy | Post-disposal inconclusive investigation | Existing certificate lifecycle unchanged |
| M4-T14 | M4 | Recovery | Partial restore academic+certificate disagreement | Positive clearance withheld; temporary unverifiable |
| M4-T15 | M4 | Recovery | Old backup restored revoked administrator role | Denied privileged certificate operations |
| M4-T16 | M4 | Reliability | PDF/outbox worker fails | No claim of completed PDF, retry-safe no duplicate issuance |
| M4-T17 | M4 | Rendering | Signed/branding and historic certificate content | Approved unsigned wording, actual date, QR and proper academic year |

## Evidence required per milestone

1. Git SHA/tag, branch, non-secret diffs and migration names.
2. Verified local environment and `php artisan --version`; MongoDB server/driver/replica-set information (do not include passwords or secrets).
3. Command transcripts for automated tests (test/assertion counts, skips, failures) and both applicable Vite builds.
4. Access-control matrix results: student, assigned coordinator, other-program coordinator, System Administrator, unauthenticated public verifier.
5. Database integrity proof: unique index violation, transaction abort/rollback, concurrent worker/idempotency and snapshot validation.
6. Failure-injection proof for queued background jobs, scanner unavailability, failed notifications and recovery discrepancies as applicable.
7. Accessibility/browser UAT record for three roles with assistive-technology participation, per SRS.
8. Traceability to exact SRS v1.1 FR/BR/NFR/AC/WF numbers and owner approval.
9. Formal project milestone acceptance, documented deferrals, and **separate** institution/go-live gates.

**Acceptance policy baseline from confirmed OD-32B:** critical scenarios 100% passing, overall >=95%, zero unresolved critical/high defects; low-priority exceptions only by documented university deferral and no waiver of nonwaivable security/accessibility/recovery conditions. Actual release metrics must be measured and reported, not assumed.
