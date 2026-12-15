# Save these forward plans in your Studentity workspace

## Option A — Antigravity/Codex repository (recommended for implementation)

1. Download and extract the `Studentity_M2_M3_M4_Forward_Plans_v0.1.zip` file.
2. Open your **existing** `studentity` repository in Antigravity.
3. Add the planning files under `docs/plans/phase1/` (or your repository's established plans directory); do **not** overwrite `AGENTS.md`, the SRS, Blueprint, live migrations or application code.
4. Inspect `git status` and verify only intended new planning documents appear.
5. Commit on a dedicated docs branch; sample commands from repository root:

```powershell
git status --short
git switch -c docs/m2-m3-m4-forward-plans
# Copy the extracted .md files into docs/plans/phase1/ using File Explorer.
git add docs/plans/phase1
git diff --cached --stat
git commit -m "docs: plan Studentity M2 M3 M4 milestones"
```

If the docs branch already exists, reuse it or give the new branch a distinct suffix. Never force-overwrite unpublished work.

## Option B — ChatGPT Project workspace

Download the ZIP or individual Markdown files, then add them to your ChatGPT Project's files/knowledge area using the app's upload controls. Files linked in the conversation are **not** guaranteed to become permanent Project knowledge automatically. This assistant cannot directly add them to your Antigravity local repository or change Project attachments from this chat.

## Recommended workspace tree

```
studentity/
  docs/
    plans/
      phase1/
        README_START_HERE.md
        M2_PROFILING_ACADEMIC_RECORDS_PLAN.md
        M3_DOCUMENT_MANAGEMENT_PLAN.md
        M4_CERTIFICATES_VERIFICATION_PLAN.md
        INTEGRATION_DEPENDENCIES_AND_GATES.md
        TEST_AND_ACCEPTANCE_MATRIX.md
        CODEX_PHASE_HANDOFFS.md
        PROJECT_WORKSPACE_IMPORT.md
        reference/
          MongoDB_source_69_table_mapping_reference.csv
```

## Version and scope discipline

- `v0.1` means **planning baseline for review**, not SRS change and not implementation acceptance.
- Keep milestone implementation status and accepted commit hash in the live repository release notes, not by silently editing these plans.
- On a genuine design change, add `CHANGELOG.md` entry and version the plan. A material requirements change needs the existing SRS change-control authority.
- The final institutionally approved SRS is authoritative over these plans; the current code and installed MongoDB schema must be inspected before adding migrations.
