# AGENTS.md (optional file to copy into the Laravel repository)

This is Studentity, a university student-data system. The authoritative requirements are Studentity SRS v1.1; the architecture deviation is ADR-01/ADR-02 v1.0 (Laravel + MongoDB). Do not edit the SRS or Blueprint v0.1.

The single maintained development handoff and execution checklist is [docs/handoffs/handout_codex.md](docs/handoffs/handout_codex.md). Read it before continuing work and update it as work advances; do not maintain competing assistant handoffs or roadmaps. Its approval checkpoints and protected-working-tree instructions remain in force.

When consulting project references, check both sibling folders `../Documentations/` and `../Studentity_M0_Laravel_MongoDB_Approved_v1.0/`. Use the finalized SRS v1.1 in Documentations as requirements authority and the accepted ADRs/physical-model invariants in the approved package for the Laravel/MongoDB implementation. Distinguish historical artifact status from current verified repository evidence; preserve source documents unchanged.

Use the existing working repository on `main`, per the owner's RAD instructions (15 December 2026). The prior sole local master branch was renamed without changing history or discarding work. Do not create feature branches or worktrees. Use small descriptive commits and a rollback checkpoint. Preserve protected files and existing work; do not stage unrelated contributions.

- RAD priority: a restricted authenticated Render development deployment on real MongoDB Atlas (or an existing approved deployment), then integrated M1/M2 and M4. Use targeted checks and brief deployment smoke tests; retain critical login, permission, write, document-security and certificate-integrity checks.
- Use an initially empty isolated development database. Only explicitly authorized developer/reviewer accounts may be provisioned. Do not seed demo data, fabricate student records or import institutional records without permission. Existing legacy synthetic laboratories stay preserved and disabled in the hosted RAD environment. Focused authentication tests may create and remove their own developer/reviewer fixtures in an isolated test database; no institutional student data.
- Primary owns deployment/authentication/shared schemas/main React entry/M1/M2/M4. External LLM owns M3 documents and M5 reporting only. Do not edit those contributions concurrently; shared route/schema/interface changes belong to primary and require coordination through the canonical handoff. Historical branch/mock guidance in imported planning packages is superseded by these RAD instructions.
- Preserve immutable source/version histories and the certificate one-slot-per-student-year invariant.
- No student/administrator, uploads, certificates or public verification endpoints unless the applicable M0 security gate and tests pass.
- Never invent an institutional approval, privacy legal basis, retention period, cloud budget, data region or production vendor.
- For dangerous changes (migrations, permissions, certificate status, retention/disposal, imports), provide diff, negative tests and rollback or repair plan. Never run destructive database commands without explicit human review.
- Reject any design where a restored old backup silently revives revoked permissions or falsely reports current clearance.
- Keep OpenAPI changes backwards-compatible or document proposed deviations for review.
- Use Composer/PHPUnit/Pest/Laravel and React Vite tests with pinned lockfiles; inspect test output before reporting success.
- For Antigravity and Codex: verify extension support locally; otherwise use Codex CLI in integrated terminal. One writing agent per branch/file set, review Git diffs after every task.
