# Studentity M0–M6 — Master Roadmap and Entry/Exit Gates

| Milestone | Functional scope | Known state | Technical entry | Technical acceptance outcome |
|---|---|---|---|---|
| M0 | Laravel/MongoDB, strict collection catalogue, transactions, M0 tests | Closed per project owner | — | Link signed M0 SHA and evidence in repo |
| M1 | Registration, sessions, MFA, role/program grants, recovery, audit | Live status unknown here | M0 | Integrated security and authorization tests |
| M2 | BSIT annual profiles, acknowledgments, academic year/term verification | Plan prepared | M1 accepted | Student-year uniqueness, history, multi-role UAT |
| M3 | Private documents, quarantine, versioned pages, per-program approval | Plan prepared | M1 grants; M2 student/year identifiers | Scanner-fail-closed and exact-version review |
| M4 | Eligibility, certificate unique slot, PDF/QR, privacy-safe public verification | Plan prepared | M2/M3 authoritative evidence | Concurrency, lifecycle, disposal and recovery |
| M5 | Governed analytics, exports, audit, retention, operational admin | Proposed plan | Stable M1–M4 read models for integrated features | Role-scoped privacy/security/operations UAT |
| M6 | Full-system QA, threat testing, recovery, UAT, release readiness | Proposed plan | Integrated M1–M5 for execution | Signed technical acceptance and separate institutional production authorization |

M6 test **design** can start now. M3 can develop adapter mocks before M2 interfaces stabilize, and M5 reporting UI can be developed against synthetic fixtures. No agent should bypass a prerequisite by inventing a substitute identity or policy model.

**Global invariants:** permanent System ID; versioned student-year profile, student attestation, per-program exact document acceptance, single operative certificate student/year, authenticity/lifecycle/current clearance separate, active legal holds blocking disposal, and fail-closed reconciliation after restored backups (AUD-12/13). University policy approvals remain distinct from synthetic development proof.
