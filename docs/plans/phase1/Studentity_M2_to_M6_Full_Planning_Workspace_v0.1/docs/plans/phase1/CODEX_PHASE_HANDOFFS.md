# Codex — Phase-Specific Implementation Handoffs

**Read-first rule:** These are planning handoffs. Do not start formal downstream development merely because this file exists. Inspect the live repo, M1 status, accepted M0 schema and SRS v1.1 before editing code. Use synthetic data only.

## Reusable Codex instructions for every milestone

- Read `docs/plans/phase1/README_START_HERE.md`, the relevant milestone plan, `INTEGRATION_DEPENDENCIES_AND_GATES.md`, and `TEST_AND_ACCEPTANCE_MATRIX.md`.
- Inspect `AGENTS.md` (and any nested instructions), current Git branch/working tree, accepted migrations/validators/indexes, composer.lock, UI architecture, existing OpenAPI definitions and all existing tests.
- Preserve SRS v1.1, Blueprint v0.1, published policy/notice versions and current M0/M1 foundations. No destructive schema reset and no real student data.
- Make a story-to-existing-code gap matrix; prefer adapting proven components over duplicating services or re-creating collections.
- Produce a change plan specifying files and tests before implementing. Use one small reviewable branch per slice, especially for sensitive security operations. Do not implement the whole milestone in one unreviewed step.
- Show all test and build outputs; distinguish green standalone PHP/unit tests from actual Laravel+MongoDB integration tests.
- Do not silently modify unrelated security middleware, global policy gates, role grants, certificate state or source documents.

## Codex handoff — M2

> You are implementing **Studentity M2 — Student Profiling & Academic Records** in the existing Laravel + MongoDB repository. First verify that M1 technical acceptance is completed and inspect the actual SRS v1.1 and current OpenAPI contract. Read `M2_PROFILING_ACADEMIC_RECORDS_PLAN.md`, the shared dependencies file and test matrix. Produce the M2 story/contract gap report with precise SRS clause IDs. Implement **M2-01 academic/program/term policy catalogue only** in the first PR, including university-approval guard, server role scope, MongoDB validation/index proof, negative tests and full regression suite; wait for review before M2-02. Use synthetic data. No unapproved form or academic calendar may be represented as official. Do not issue certificates or bypass M3 document checks.

## Codex handoff — M3

> You are implementing **Studentity M3 — Document Management** in the existing Laravel + MongoDB repository. Confirm M1 and M2 relevant interface gates. Read `M3_DOCUMENT_MANAGEMENT_PLAN.md` and shared files; verify actual SRS v1.1, current data schema and OpenAPI. Begin with **M3-01 versioned document policy catalogue**, followed by **M3-02 separate field/file permissions**, then storage/quarantine spike before any upload endpoint. Never permit ordinary preview/download/review when malware scanning is unknown, failed, or unavailable. Treat document-page version, receiving-program acceptance, and global investigation as separate concepts. Include denial/scan-outage/concurrency/rollback tests. Stage first PR and request review. No M4 issuance in M3.

## Codex handoff — M4

> You are implementing **Studentity M4 — Certificates and Public Verification** in the existing Laravel + MongoDB repository. Confirm the M2 and M3 eligibility contract gates and M1 security state, then read `M4_CERTIFICATES_VERIFICATION_PLAN.md` and shared files. Match the exact v1.1 FR/BR/NFR/AC/WF and current OpenAPI routes. Implement **M4-01 year-targeted eligibility decision engine only** as the first PR, with no public verifier or official PDF yet. Provide matrix tests for applicable acknowledged profile, verified identity, exact approved documents, applicable target-year term, account status, and conflicts. Next separately prove transactional unique `certificate_year_slots` issuance before exposing a usable certificate. Preserve authentic issuance vs lifecycle vs clearance vs verification availability. Fail closed during data recovery uncertainty. Never use real student data or unapproved official certificate wording. Report test evidence and wait for review.

## Required post-implementation report template

```
Milestone / story:
Git branch / latest commit:
Entry gate evidence and approval:
Relevant SRS v1.1 IDs verified:
Current API routes reviewed:
MongoDB collections/validators/indexes touched:
Files changed:
Test commands and results:
Security-negative/race/recovery evidence:
Frontend builds:
Unresolved defects and severity:
University approval dependencies:
Recommended next story or acceptance decision:
```

Do not label an implementation as an accepted M2/M3/M4 release until the actual repository evidence demonstrates its acceptance criteria.
