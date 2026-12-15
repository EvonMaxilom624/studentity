# Studentity M2–M6 Forward Planning Workspace (v0.1)

This ZIP is designed for **repository planning-only import**: extract to your existing `studentity` repository root so its files live under `docs/plans/phase1/`.

**M0:** closed per project owner; **M1:** live implementation acceptance not verified here; **M2/M3/M4/M5/M6:** forward development plans, not completed code.

This bundle preserves original M2–M4 v0.1 plan files and adds M5, M6, the parallel-LLM ownership matrix, and an editable M0–M6 traceability/acceptance workbook. No application code or `.env` is included.

**Import safety:** inspect `git status --short` and current plan files before copying; do not overwrite existing tracked changes. Prefer a new docs-only branch and review diffs. `PROJECT_WORKSPACE_IMPORT.md` describes the new planning package; `M2_M4_PROJECT_WORKSPACE_IMPORT.md` holds the old import notes.

**Canonical authority:** finalized SRS v1.1 and Architecture Blueprint v0.1 remain unchanged; local Codex must reconcile exact requirement IDs, routes, migrations and test results against the actual repo. No university official-production authorization is implied. Synthetic data only.

**Parallel work:** Codex owns integration and shared security/schema; separate LLMs can own M3 adapter/UI behind stable contracts, M5 reporting UI/mock read models, and M6 independent QA/test design. Read `PARALLEL_LLM_OWNERSHIP.md`.
