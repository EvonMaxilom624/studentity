# M2–M4 Forward Planning — Executive Roadmap

**Planning date:** 2026-12-15  
**Decision:** plan M2, M3, M4 now; implement only behind accepted preceding gates.  
**No production launch date is implied by these milestone plans.** Timings are dependent on current team capacity, M1 acceptance, university review and end-to-end integration.

| Milestone | Core user value | Main data and security boundary | Ready-to-start condition | Ready-to-close condition |
|---|---|---|---|---|
| M2 — Profiles and academic | Students complete BSIT profile and annual renewal, coordinators verify academic records | Official acknowledgment, academic time/status and verified term enrollment | M1 identity/authorization accepted | Versioned profile and academic-workflow tests, three-role UAT, no critical defects |
| M3 — Evidence and documents | Students safely upload pages; coordinators review exact versions and program-scoped acceptances | Quarantine, secure files, per-program decision, global investigations | M2 student/program/year context stable and M1 permissions retained | Unsafe objects inaccessible, verified approval/review flows, safe retries and holds |
| M4 — Certificates and verification | Eligible students receive authentic, privacy-limited QR certificates | Independent authenticity/lifecycle/clearance, idempotent issue, retention/recovery | M2/M3 eligibility and dependency decisions authoritative | Race/rollback, historic, privacy, public lookup, disposal and disaster recovery tests |

## Practical workflow for a solo Laravel + MongoDB developer

1. **Now:** Commit these Markdown plans to `docs/plans/phase1` and verify exact SRS v1.1/OpenAPI traceability.
2. **Finish/confirm M1 release evidence:** production sign-off not implied by successful synthetic technical tests.
3. **M2 implementation:** ship academic policy foundation before wizard; versioned official submission before renewal; verified academic and enrollment workflow before certificate integration.
4. **M3 implementation:** build storage/scanning safety boundary before presenting upload/review UI; then page versions, scoped review and global incidents.
5. **M4 implementation:** first a pure eligibility engine and database uniqueness proof; then PDF, privacy-limited verifier and historical/recovery features.
6. **Every milestone:** PR-by-PR regression testing, current migration/validator review, threat tests and written acceptance summary.

## Repository-ready handoff

Copy `CODEX_PHASE_HANDOFFS.md` into your live repository alongside the plans and have Codex start with a **read-only gap inspection**. Do not let an agent assume anything in these documents is already present in the repository.

## Planning risks and owner actions

- Institution-approved official BSIT template, field/data policy, calendars and document rules may not yet have signed approvals: keep development test-only.
- File scan vendor or private storage could require cost and privacy reviews: use protected local adapter and fail-closed tests before choosing production services.
- M4 public QR disclosure and official unsigned certificate recognition require separate official approval: synthetic verifier may be tested but cannot be represented as authorized public production verification.
- The MongoDB one-node replica set used for local testing proves transactions, **not** disaster availability or failover; test recovery and retention explicitly.
- Exact SRS v1.1 references and current OpenAPI endpoints were not readable in this session; confirm within the repo before binding implementation/QA tags.
