# FND-01 UAT + hosted-CI coordination brief v1

Status: **owned-lane coordination brief (frontend/CI).** Handoff input for Codex's browser-UAT
and hosted-CI pickup. **No hosted/CI result is claimed here** and this document dispatches
nothing; it hands Codex a precise pickup list. Companion documents: the IAM-06/07 policy
spec (`iam06_07_uncertain_commit_policy_v1.md`, Task A) and the owner-checkpoint request
(`fnd01_owner_checkpoint_request_v1.md`, Task D).

## Who does what

- **Owned lane (this agent):** `resources/js/**`, `.github/workflows/**`, `docs/proposals/**`.
  Frontend hardening + strict-verifier readiness is complete on this lane (recorded below).
- **Codex lane:** browser UAT against the running app; first hosted CI dispatch; IAM-06/07
  backend per the policy spec.
- **Owner gate:** signing / retention / hosted gate / institutional acceptance — compiled in
  the owner-checkpoint request (Task D).

## Recorded readiness on the owned lane

- **M1 source-manifest impact (recorded 9–10 Dec 2026, FND-01 packet).** Five M1 files are
  now in the selected-source manifest: `resources/js/studentity-m1.tsx` plus
  `resources/js/auth/{AuthConsole.tsx, api.ts, auth-console.css, transport.ts}`. Consequence:
  the strict verifier's before/after digest equality now includes those five paths; the
  mandatory post-test `npm run build` must emit the M1 bundle; a missing M1 build-manifest
  entry throws during the HTTP smoke stage.
- **Strict verifier (`php scripts/verify-local.php --ci-candidate`).** Recorded **OK** on the
  10 Dec 2026 checkpoint — full M0 PHPUnit suite at **1,108 tests** (the assertion total and
  the evidence directory are recorded in `docs/handoffs/handout_codex.md`), forced build,
  `sourceInputsUnchanged: true`, `deployable: false`. This is a **recorded, not
  re-run-this-session** number; Codex should re-confirm it on the Codex lane as part of UAT.
- **Frontend hardening (owned lane, recorded).** M1 console a11y live region in place
  (`AuthConsole` status region `role="status" aria-live="polite"`); the 18 IAM-01…05 typed
  wrappers in `auth/api.ts` each carry a closed-body `assertKeys` guard so no builder emits a
  key the endpoint's allow-list does not list.
- **Backend read-only review verdict (recorded).** "Safe to hand off for FND-01 integration"
  (all 10 review items PASS).

## Two Codex blockers (escalated, not worked around) — carry into UAT

From the M1 frontend integration record, both must be exercised by UAT, not papered over:

1. No read endpoint exposes the academic-catalogue pin / notice versions.
2. OTPs / password-reset / invitation tokens live **only** in the encrypted synthetic mailbox
   and have no runtime reader — the console panels surface `MAILBOX_BLOCKER`.

UAT must hit these panels and confirm the degraded, fail-closed behavior; it must **not** be
"passed" by faking a mailbox read.

## What Codex picks up

1. **(12) Browser UAT + hosted CI.** Against the running app: exercise the 18 operations, the
   two `MAILBOX_BLOCKER` panels, session-expiry, CSRF (`X-XSRF-TOKEN` header only), and error
   smoke. Then the first hosted dispatch of the **existing** `ci-strict-candidate.yml`
   (manual `workflow_dispatch`, `contents:read`, no secrets) — recorded as "the next manual
   dispatch will exercise the updated 5-file manifest." No hosted result is claimed until that
   dispatch has actually run.
2. **(13) First hosted dispatch that exercises the scanner/waiver gate.** **Dependency, made
   explicit:** the scanner/waiver gate is currently **proposal-only** — `ci-strict-candidate.yml`
   has no scanner or signing job yet. Before a hosted dispatch can *exercise the gate*, three
   owner-side things must resolve (see the owner-checkpoint request): the gate job wired in
   `.github/workflows/**` (owned lane, but gated), scanner-tool hosting (Syft / Grype /
   gitleaks), and the signing identity + key custody. The **existing strict job** can be
   dispatched independently of the gate; the **gate** is owner-gated.

## Standing caveats

- No hosted/CI result is claimed in this brief.
- No value is invented (digests, retention, regions, keys); the M1 source-manifest impact
  supersedes any pre-M1 baseline.
- This brief hands off a pickup list; it performs no dispatch, no UAT, and no backend work.
