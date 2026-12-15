# M6 — System Validation, Security, UAT and Release Readiness (v0.1)

**Status:** proposed planning and acceptance contract; not an executed M6 release. Start independent QA/traceability drafting now; execute integrated acceptance only on an accepted M1–M5 candidate in synthetic staging.

## Implementation / test assurance slices

| Slice | Deliverable | M0 mapping collections (reference) | Entry dependency | Proof required | Owner proposal | Severity |
|---|---|---|---|---|---|---|
| M6-01 | Freeze accepted branches, build and signed evidence | `institutional_approvals`, `audit_events` | Accepted M0–M5 outputs | SHA, artifacts, signatures and exceptions tracked | Codex + owner | High |
| M6-02 | Exact SRS/API/test traceability reconciliation | `audit_events` | Frozen SRS v1.1 and accepted code | No critical unmapped requirement | Independent QA | Critical |
| M6-03 | Student-to-certificate end-to-end integration journeys | `users`, `annual_profiles`, `certificates` | M1–M5 integrated | Synthetic full lifecycle tests pass | Independent QA | Critical |
| M6-04 | RBAC/IDOR/session/MFA/CSRF negative tests | `role_grants`, `user_sessions` | M1 grants + all module routes | Unauthorized scope and stale grants denied | Security QA | Critical |
| M6-05 | Public verifier and report privacy/abuse tests | `minimal_verification_register`, `report_exports` | M4 public + M5 exports | No private data/enumeration, neutral unavailable | Security QA | Critical |
| M6-06 | Threat model, dependency and secret security review | `audit_events`, `security_checks` | M1–M5 source | No unresolved critical/high vulnerabilities | Security QA | Critical |
| M6-07 | MongoDB validators, races and transaction proof | `certificate_year_slots`, `annual_profiles` | Live replica set | Exactly-one slot, rollback and idempotent retry | Independent QA | Critical |
| M6-08 | Queues/outbox and notifications failure injection | `background_jobs`, `job_results` | M3–M5 async jobs | Retries converge with truthful status | Independent QA | High |
| M6-09 | File malware, malformed and scanner outage tests | `security_checks`, `stored_objects` | M3 secure storage | Unknown/unsafe never previewed or approved | Security QA | Critical |
| M6-10 | Retention, legal hold, disposal and register drills | `legal_holds`, `disposal_actions` | M4/M5 lawful policies | No hold violation or lawful-disposal resurrection | Independent QA | Critical |
| M6-11 | Recovery reconciliation/permission rollback fail-closed | `recovery_reconciliations`, `role_grants` | AUD-12/13 | No stale clearance or reinstated revoked grants | Security QA | Critical |
| M6-12 | Backup/restore RPO/RTO evidence and runbooks | `recovery_reconciliations`, `stored_objects` | Approved RPO/RTO | Measured against approved targets; no claimed 1-node HA | Codex + operations | High |
| M6-13 | Capacity, performance, rate limiting under approved load | `background_jobs`, `audit_events` | Agreed workloads | Thresholds measured, not guessed | Independent QA | High |
| M6-14 | Assistive-technology/accessibility/browsers UAT | `annual_profiles`, `document_versions` | M1–M5 UI | No release-blocking accessibility defect | Independent QA | High |
| M6-15 | Three-role institutional functional UAT | `institutional_approvals`, `audit_events` | Signed UAT scenarios | Signed acceptance/approved low-only exceptions | Owner + institution | Critical |
| M6-16 | Staging deployment rehearsal, secrets and rollback | `background_jobs`, `recovery_reconciliations` | Approved staging infrastructure | Safe migrations and tested rollback | Codex + operations | Critical |
| M6-17 | Monitoring, incident, backups and operations handoff | `job_results`, `audit_events` | Operational ownership | Sign-off for runbooks, alarms and incident drills | Codex + operations | High |
| M6-18 | Technical acceptance vs separate production authorization | `institutional_approvals`, `audit_events` | All M6 evidence | No production handling without university approval | Project owner | Critical |

## Required end-to-end gates

- Identity/session authorization, role revocation, admin MFA, server CSRF, program and field/file scope.
- Academic-year uniqueness, authentic student acknowledgments and immutable profile versions.
- File scanner offline/malicious/mismatched content remains quarantined and inaccessible; document approvals target exact artifact/page versions and receiving programs.
- Certificate student/year unique slot and transaction atomicity under parallel workers; authenticity, lifecycle, clearance and verification availability have distinct truth semantics.
- Public verification only reveals approved minimum fields, rejects name searches and enumeration; lawful register disposal returns neutral unavailable, not forged.
- Holds, retention and backup recovery tests: no disposed evidence resurrection, no revoked-admin privileges, and no positive stale clearance during partial restore (AUD-10–13).
- Export privacy, audit provenance, idempotent queues, failure recovery, rate limits, accessible responsive interfaces and three-role UAT.
- Deploy/migration compatibility, backups, secrets management, recovery drill, documented rollback and on-call incident runbooks.

## Acceptance policy (working approved-decision baseline; check canonical SRS)

Critical acceptance tests **100% passing**, overall acceptance **>=95% passing**, **zero open high/critical defects**. Only authorized low-severity deferrals if permissible; never waive essential security, privacy, accessibility or recovery. Evidence must include: command/test logs, SHA, dataset classification (synthetic), MongoDB validator/index proof, both relevant frontend builds, security scans, UAT signoff and defect log. Do not confuse a single-node replica set with HA; measure recovery RPO/RTO against actual university-approved numbers, never guessed thresholds.

## Release decision states

1. **Blocked** — missing critical evidence/failed gates.
2. **Technically accepted** — integrated synthetic staging, signed project test evidence.
3. **Authorized for production** — only after separate documented university hosting, processing, privacy, policy, public disclosure, operations and go-live approval.

Do not treat states 2 and 3 as equivalent. Preserve final SRS v1.1 and Blueprint v0.1 unchanged.
