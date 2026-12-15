# Save M5/M6 plans to Studentity Workspace

Copy to existing repository *after inspecting Git state*; do not install another Laravel skeleton or overwrite runtime application files.

**Suggested layout:** `docs/plans/phase1/` for Markdown; `docs/plans/phase1/traceability/Studentity_M0_M6_Traceability_and_Gates_v0.1.xlsx`; `docs/plans/phase1/reference/source_collection_mapping.csv`. Keep existing M2–M4 v0.1 plans unchanged.

PowerShell from current repo root:

```powershell
git status --short
git branch --show-current
# On a clean or deliberately reviewed worktree, use an unused planning branch:
git switch -c docs/m5-m6-traceability-v0.1
# Copy package documents to docs/plans/phase1, then:
git status --short
git add docs/plans/phase1
git commit -m "docs: add M5 M6 planning and cross-milestone traceability"
```

**Important:** branch name may already exist; don't create it twice or discard uncommitted files. The source mapping CSV is **reference only**, never a database migration. The workbook is editable and should be filled by Codex from canonical v1.1 and current OpenAPI. Save the ZIP or its Markdown files separately into ChatGPT Project files if you want them in Project knowledge: local repository changes do not automatically attach files here.
