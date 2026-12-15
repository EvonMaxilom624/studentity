# Paste-ready Codex and Parallel LLM Handoffs

## Primary Codex — planning-only import and reconciliation

> Inspect current Studentity Git branch/status, accepted M0 evidence, M1 status, SRS v1.1, Blueprint v0.1, OpenAPI and migrated MongoDB catalogue. Read the M2–M4 v0.1 plans and new M5–M6 package. In a reviewable **planning-only** branch, copy new files under `docs/plans/phase1/` without modifying SRS/Blueprint or runtime files. Reconcile exact SRS/API references in the M0–M6 workbook; report every missing reference, scope conflict and approval. Treat M5 and M6 as candidate groupings until checked. No feature code, real student data or schema changes in this PR.

## LLM B — M3 document module

> Build a contract proposal with synthetic mocks for `SafeStoredObject`, `ScanVerdict`, `DocumentPageVersion`, `ProgramAcceptanceChanged` using stable M1 program grants and M2 student/year keys. Start by threat modeling scanner outage and untrusted files; fail closed. Add exact-version and cross-program negative tests. Own only `feature/m3-*`, no auth/migrations/certificates; submit reviewed PR to Codex.

## LLM C — M5 reporting module

> Build synthetic mock read-only aggregate metrics, versioned denominators and accessible reports UI. Require current M1 role/program/field access and M2–M4 projection version contracts; deny other-program access. Do not implement unrestricted export, legal holds, disposal, audit permissions or new disclosure policies. Use `feature/m5-reports-*`, report tests and changed files for Codex review.

## LLM D — independent M6 QA

> Begin a requirement-gap audit and executable synthetic acceptance tests for cross-program IDOR, scanner outage, concurrent certificate slots, partial restore fail-closed AUD-12/13, export privacy, legal hold/disposal and accessible UAT. Use the workbook's 86 planned scenarios as a starting checklist, never claim they ran. For each actual failure provide commit SHA, test path and repro. No production secrets, real data, unreviewed code edits or self-signed acceptance.

## Optional M4 PDF/QR renderer specialist

> Produce side-effect-free dummy certificate PDF/QR rendering with no official wording/branding selection, no database writes and no clearance decisions. All issued certificates and public verifier behavior remain with primary Codex under M4 approval gates.

**All agents report:** branch/base SHA, files changed, exact SRS/API verified, shared interfaces affected, tests and builds run, negative/security evidence, pending policy approvals and PR/commit/reviewer.
