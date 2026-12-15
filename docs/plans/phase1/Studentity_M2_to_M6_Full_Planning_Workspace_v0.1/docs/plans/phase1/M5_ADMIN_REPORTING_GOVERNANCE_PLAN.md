# M5 — Administration, Reporting and Governance (v0.1)

**Status:** design proposal only. Final scope must be checked against SRS v1.1 and Blueprint v0.1, especially institutional roles, approved report fields and legal retention. This plan does not authorize new business rules.

## Guardrails and source-of-truth rules

1. Reports use read-only authoritative M2/M3/M4 projections, retaining academic-year, program and source version/timestamp. Status dashboards never transform a pending verification into an approved clearance.
2. Role, program and field permissions are checked on the server for every query and *again* before export download; stale grants and removed coordinators are denied.
3. Aggregates are not automatically privacy-safe. Suppression and approved disclosure categories require institutional policy; do not invent a threshold or release sensitive small groups.
4. Export request, generation, access, expiry and disposal are separate audited steps. Place generated files in private storage, not directly in public web routes.
5. Audit and security-decision journals require explicit high-trust permission, not general coordinator dashboard privileges. Redact OTPs, sessions, tokens and secret material.
6. Institution-owned report catalogues, notice templates, retention rules and legal grounds must be approved before becoming official.
7. Legal holds outrank disposal schedules. Lawfully disposed evidence cannot reappear from backups. M4 minimal verification register has a separately governed retention purpose (AUD-10); inconclusive post-disposal allegations alone do not revoke (AUD-11).
8. Build initially using synthetic data. No production reporting/export access without university authorization.

## Implementation slices

| Slice | Deliverable | M0 mapping collections (reference) | Entry dependency | Proof required | Owner proposal | Severity |
|---|---|---|---|---|---|---|
| M5-01 | Versioned approved reporting catalogue | `institutional_approvals`, `field_catalogue_versions` | M1 roles; institutional reporting purpose | Unapproved configuration never available | Codex | High |
| M5-02 | Program-scoped dashboard read services | `program_assignments`, `annual_profiles` | M1 grants; M2 student/year | Other-program and student unauthorized requests denied | Reporting LLM | High |
| M5-03 | Metric definitions, denominators and freshness | `annual_profiles`, `calendar_versions` | M2 versioned academic rules | Reproducible metric with source timestamp | Reporting LLM | Medium |
| M5-04 | Academic profile and enrollment aggregates | `annual_profiles`, `enrollment_decisions` | M2 authoritative state | Suppression of sensitive cohort inference | Reporting LLM | High |
| M5-05 | Document review and SLA aggregates | `document_acceptances`, `document_page_reviews` | M3 review decision versions | No unauthorized private document metadata/bytes | Reporting LLM | High |
| M5-06 | Certificate lifecycle reporting | `certificates`, `certificate_lifecycle_events` | M4 lifecycle contract | Authenticity not conflated with current clearance | Reporting LLM | High |
| M5-07 | Accessible dashboard and saved filter views | `report_exports`, `programs` | M5 report services | Role rechecked after reopening saved views | Reporting LLM | Medium |
| M5-08 | Export authorization, request and approval | `report_exports`, `audit_events` | M1 grants and approved reports | Field/purpose/role restrictions cannot be bypassed | Codex | Critical |
| M5-09 | Secure queued CSV/PDF exports, expiry and download | `report_exports`, `background_jobs`, `stored_objects` | M5-08 export gate | Private artifact; permission rechecked, retry idempotent | Reporting LLM after gate | High |
| M5-10 | Privileged audit explorer | `audit_events`, `security_decision_journal` | M1 privileged audit policy | No unauthorized event or journal access | Codex | Critical |
| M5-11 | Audit correlation, integrity and coverage review | `audit_events`, `security_decision_journal` | M0–M4 event conventions | Missing events surfaced, secret values redacted | Independent QA | High |
| M5-12 | Template-controlled notification operations | `notifications`, `job_results` | Approved notifications and M1 contacts | Retry-safe notices; no sensitive logs | Reporting LLM | Medium |
| M5-13 | Institutional approval/version governance console | `institutional_approvals`, `official_notice_versions` | University signatory/approval policy | No unsigned or self-approved configuration published | Codex | High |
| M5-14 | Purpose-limited rights/privacy request handling | `audit_events`, `institutional_approvals` | Verified institutional privacy policy | No disclosure without lawful authorization | Codex | High |
| M5-15 | Retention schedules and legal hold governance | `retention_policies`, `legal_holds` | University-approved retention | Active hold prevents destruction | Codex | Critical |
| M5-16 | Previewed audited disposal and restoration reconciliation | `disposal_actions`, `recovery_reconciliations` | M3/M4 retention and AUD-10–13 | No disposed evidence resurrection on restore | Codex | Critical |
| M5-17 | Operations/worker health and incident reporting | `background_jobs`, `job_results` | M0 health and existing workers | No secret logs; truthful degraded status | Reporting LLM | High |
| M5-18 | Integrated M5 access/privacy/security UAT and acceptance | `report_exports`, `audit_events` | All M5 slices | Critical scenarios and approvals traced | Independent QA + owner | Critical |

## Priority sequence

**Phase A / safe specialist work:** M5-02–07 scoped synthetic read models, versioned metrics and accessible dashboard. No unapproved report data or exports. **Phase B / central security:** M5-01/08–10 controlled approvals, export gate and privileged audit. **Phase C / controlled operations:** M5-11–17 notification, institutional approval, retention, hold/disposal and health. **Phase D / acceptance:** M5-18 full negative tests, role UAT and evidence.

## Candidate API capabilities (not committed method/path)

- Scoped aggregate query with explicit program/year/term and metric policy version.
- Authorization-first queued export lifecycle: request, approve (if required), create, fetch, expire, revoke.
- Restricted audit explorer and institutionally authorized policy status/hold/disposal previews.
- Health and notification status, backed by idempotent background jobs.

**Exit criteria:** exact SRS IDs and OpenAPI routes verified, all privacy and program authorization negative tests pass, export retry and permission revocation demonstrated, audit/disposal/restore fail-closed proven, role/browser/accessibility UAT documented, critical scenarios 100% passed and no unresolved high/critical defects, with separate university approvals. OD-32B baseline >=95% overall must be verified against final SRS before signoff.
