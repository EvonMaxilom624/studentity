# FND-01 owner-checkpoint request v1 (Task D — decision-ready, NOT to be executed here)

Status: **owner-gated.** This request compiles the decisions that **only the owner
(institution) may make**. It is submitted for decision; **it performs none of them.** The
owned-scope agent does not provision, sign, host, deploy, or accept any of these, and no
value below (key, custody, retention, region, budget, legal basis, signatory) is invented.
Companions: the IAM-06/07 policy spec (Task A) and the UAT/hosted-CI coordination brief
(Task C), which feed into item D1 (the first hosted gate dispatch).

## Decisions requested (one checkpoint each)

- **D1 — First hosted dispatch that exercises the scanner/waiver gate.** The existing
  `ci-strict-candidate.yml` has **no** scanner or signing job; the gate is proposal-only
  (FND-01 packet, "Proposed scanner-gate and waiver plumbing"). To run a gate, the owner
  must approve: (a) wiring a new signing job into `.github/workflows/**` (owned lane, but
  gated — the test job's `contents:read` must **not** be widened to hold release authority),
  (b) hosting the scanners (Syft over the pushed image digest → Grype Critical/High gate +
  gitleaks history+tree gate; gitleaks findings are **not** waivable), and (c) the
  time-boxed, owner-signed waiver file (`.waivers/studentry-fnd01.yml`, all fields
  owner-filled). The **existing strict test job** can be hosted independently; the **gate**
  cannot proceed without D1.
- **D2 — Signing identity and key custody.** The process (separate, trusted, non-test
  signing authority; exact artifact+SBOM+source+builder binding; rotation/revoke/recovery
  controls) is recorded in the FND-01 packet. The **actual** signing identity, key custody,
  and OIDC trust policy are **not** decided. Owner decision required; no key is provisioned
  here.
- **D3 — Artifact / evidence retention.** Approve duration, access control, region, and
  budget for retaining complete manifests, failure logs, and artifact/SBOM/signature linkage.
  No existing uploaded artifact or backup is claimed; no retention value is asserted here.
- **D4 — Institutional approval.** Named operational reviewers, tested deployed
  restore/revoke/session/storage behavior, and institutional M0 acceptance. Independent
  signoff required; not inferred from any lab proof.
- **D5 — Independent custody / authority.** The independent authority/delivery boundary
  (encrypted synthetic mailbox + `SyntheticAuthority`) and independent custody of the
  signing/scanning side must stay outside the untrusted test job; owner confirms the
  separation and its custody.
- **D6 — Signed release evidence.** Owner confirms that release evidence is produced and
  bound by **digest** (SBOM + provenance bound to the exact pushed image digest, per the 10
  Dec ruling), and that signature metadata attests Studentity release contents — which it
  does not yet.
- **D7 — M1 v1.0 packaging gate (explicit).** Per the canonical handoff, **M1 v1.0 is
  NOT accepted or packaged**: no package/deploy is authorized from aggregate test counts.
  Packaging requires the above D1–D6 plus a clean release Git reference, reviewer signoff,
  and institutional acceptance. This checkpoint exists so M1 v1.0 is **not** implicitly
  treated as done.

## What is explicitly NOT in scope for this request

- No signing key, custody, region, retention duration, budget, legal basis, vendor, or
  production deployment value is invented or provisioned.
- No hosted dispatch is run, no workflow is wired, no tool is installed, and no waiver is
  filled in by the owned-scope agent.
- The IAM-06/07 backend reconciliation/uncertain-commit work is **Codex's** lane (Task A
  spec); it does not depend on D1–D7 to be *designed*, only the hosted gate does on D1.
- D4/D7 are institutional: they gate **packaging/acceptance**, not the design or the
  strict-local evidence already recorded.

## Suggested order for the owner

Resolve **D2 → D5** (custody/authority identity) → **D3** (retention) → **D1** (hosted
gate dispatch) → **D6** (signed evidence) → **D4** (institutional acceptance) → **D7**
(M1 v1.0 packaging). D1's gate job wiring can be prepared in the owned lane as
proposal-only; its **execution** and all of D2–D7 remain owner/institution decisions.
