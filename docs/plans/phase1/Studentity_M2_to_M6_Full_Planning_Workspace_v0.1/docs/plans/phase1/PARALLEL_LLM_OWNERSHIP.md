# Which milestones can run separately? — LLM Ownership and Safe Concurrency

**Recommended:** one Codex integrator and **two independent feature agents plus one independent QA agent**.

| Owner/workstream | Allowed parallel responsibility | Start gate | Forbidden conflicts |
|---|---|---|---|
| Primary Antigravity Codex | M1 completion; M2 student/year and program identity; M4 issuance/transactions; M5 sensitive admin/retention; final merges | Based on actual local gate | Must not invent institutional approvals |
| LLM B: M3 document specialist | Private storage/scanner/quarantine mock adapter, per-page versioning, UI and scoped approvals | Planning/mocks now; actual integration after M1 role grants + stable M2 IDs | No global migrations, auth policy or certificate slot writes |
| LLM C: M5 reporting specialist | Synthetic read-model metrics, scoped dashboards, accessible UI, export formatting behind approved interface | **Now** for planning/synthetic mocks; production integration after data/permission contracts | No report disclosure policy, global grants, audit deletion, legal holds/disposal |
| LLM D: M6 independent QA/security | Test design, threat models, traceability, synthetic fixtures, negative and recovery tests | **Now**; execute final integrated suite when M1–M5 accepted | No unreviewed application changes; cannot self-sign release |
| Optional LLM E: M4 PDF/QR specialist | Side-effect-free synthetic certificate renderer and QR formatter | **Now** for mocks only | No issuance transactions, true-clearance logic or university branding claims |

**M2 can be split** into academic year/form UI and server domain rules, but primary Codex must own permanent IDs, official form versioning, student submission and term authority. **M4 can be split only at side-effect-free rendering/test seams**; integrated issuance must remain under one core owner.

## Isolation protocol

1. Use different branches/worktrees: `feature/m3-*`, `feature/m5-reports-*`, `test/m6-*` from a recorded base commit. Never share a dirty working tree.
2. Use the same frozen SRS v1.1/Blueprint v0.1, current OpenAPI, MongoDB migrations, domain contract version and **synthetic** dataset.
3. First return a read-only gap report and proposed changed files. Require interface-owner review before implementation.
4. Never simultaneously edit `routes/api.php`, `config/database.php`, composer/npm lockfiles, global middleware, institutional policies or MongoDB validators/migrations.
5. Add negative tests, transaction/race tests where relevant, run regression and both applicable Vite builds; primary Codex integrates PRs sequentially with QA reruns.
6. Security, privacy, destructive retention, certificate issuance and public-verification policy require human review. No LLM can authorize university production use.
