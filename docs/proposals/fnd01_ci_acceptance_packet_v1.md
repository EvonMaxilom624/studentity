# FND-01 CI and release-evidence review packet v1

Updated 23 November 2026. Review input, not a second roadmap: development order and
execution evidence remain in docs/handoffs/handout_codex.md. No release, signing,
artifact upload, deployment or institutional acceptance is granted here.

## Current measured candidate

GitHub repository EvonMaxilom624/studentity, master. Owner authorized the manual
synthetic GitHub-hosted candidate and the Vite build-order fix. Run45095083400
passed at578e1fd:731tests/4636assertions,40.362s; Vite prebuild779ms and mandatory
post-test build768ms; fresh rs0/catalogue/ledger and unchanged-input checks passed.
Follow-up d4b3086 changes only the handoff. Historical earlier packet statements
that no remote/workflow exists are superseded by this measured evidence.

Measured runner ubuntu-24.04 image20261116.376.1, PHP8.4.28/Composer2.11.2,
ext-mongodb2.5.7, Mongo8.0.38rs0, Node24.22.3/npm11.19.1. These are observed values,
not fully pinned release inputs. Runtime app dependencies remain Laravel13.42.0,
Tinker3.1.0, Sanctum4.4.0, Mongo integration5.12/library2.5.1, PHPUnit12.5.44.

## Checkout runtime maintenance

Previous v4.2.2 pin declares Node20; GitHub forced Node24 and emitted a warning.
Reviewed replacement: actions/checkout v7.0.1 at
3d3c42e5aac5ba805825da76410c181273ba90b1. Official tag resolves to that commit;
GitHub signature metadata verified=true; action.yml declares runs.using=node24.
README requires runner>=2.327.1 for Node24; measured runner2.338.2 satisfies it.
V7 refuses unsafe fork checkout under privileged PR/workflow triggers by default;
this candidate remains manual-only, with persist-credentials:false and
contents:read. No unsafe override is enabled and full source pinning is retained.

Local YAML checks and focused application regression coverage are recorded in the
handoff. Publishing/rerunning this pin change requires the owner's normal explicit
commit/push authorization; no hosted pass for this new pin is inferred from the
previous v4 run. Signature metadata does not attest Studentity release contents.

Sources: [release](https://github.com/actions/checkout/releases/tag/v7.0.1),
[action manifest](https://github.com/actions/checkout/blob/3d3c42e5aac5ba805825da76410c181273ba90b1/action.yml),
[README](https://github.com/actions/checkout/blob/3d3c42e5aac5ba805825da76410c181273ba90b1/README.md),
[commit](https://github.com/actions/checkout/commit/3d3c42e5aac5ba805825da76410c181273ba90b1).

## Candidate execution boundary

Manual workflow_dispatch only; contents:read; no persisted checkout credential,
project secrets, release credentials, automatic PR/push triggers or shared caches.
Disposable masked APP_KEY, loopback fresh job-local rs0, both fixed catalogues
proved empty before migration; no reset/drop/repair of existing state. Full20minute
job timeout and bounded replica-set readiness. Never run this bootstrap on accepted
local or production databases. The local strict entry point itself installs,
migrates, publishes and signs nothing.

composer install uses lockfile and --no-scripts, checks platform requirements, then
explicit package discovery. No locked Composer plugins; configured allow-plugins
is not blanket release trust. npm ci --ignore-scripts uses locked npm registry
URLs/integrity, followed only by explicit esbuild rebuild. Esbuild may fetch its
exact matching platform binary if optional installation is missing. Application
providers keep real security/issuer/storage/scanner authorities unavailable.
No dependency updates, platform ignores or local installations are part of this
review. Outbound network/package-source trust remains a separate control.

## Exact artifact, SBOM and signing gap review

| Evidence | What exists | Decision/proof still needed |
|---|---|---|
| Source identity | Full Git commit and selected source hashes, including CI YAML | Reviewed source change/approval association and independent origin verification; hashes alone are unsigned |
| Runtime/build identity | Observed runner/tool versions and action commit pins | Exact runner/base image, PHP/modules, Composer, Node/npm, Mongo package/key and build-tool identity; a major version selector is mutable |
| Complete application artifact | No deployable assembly; public/build and vendor excluded from source manifest | Select archive with exact vendor+build contents or OCI image after hosting/runtime decision; explicit path allowlist, executable bits, symlink policy, deterministic assembly and exact SHA256 digest |
| Runtime versus build inputs | Composer/npm lockfiles and private transitive lock inventory | Distinguish shipped PHP dependencies from frontend bundled dependencies and build-only npm/dev tools; include native extension/base OS packages for the selected artifact |
| SBOM | Lock inventory for review only | Select pinned SBOM producer and SPDX/CycloneDX format; bind actual shipped components, licenses, versions/hashes and dependency relationships to the exact artifact digest; inspect native/bundled components |
| Vulnerability/secret scanning | Existing code tests are not scans | Choose reviewed scanners, databases/as-of versions, severity policy and exception/expiry process; scan source/dependencies and final artifact without uploading secrets; no clean scan result claimed |
| Provenance/signature | No signing identity/custody selected | Separate approved trusted job/identity, exact artifact+SBOM+source+builder binding, key/OIDC trust policy, independent verification and rotation/revoke/recovery controls |
| Permission separation | Test job has contents:read and cannot mint release authority | Keep future signing/publishing outside untrusted test jobs; never widen current job rights as a shortcut |
| Evidence retention | GitHub log policy and private local metadata/excerpts | Define approved duration/access/region/budget; retain complete manifests/failure logs and artifact/SBOM/signature linkage. No existing uploaded artifact or backup claim |
| Recovery/signoff | Local/hosted lab proofs | Named operational reviewers, tested deployed restore/revoke/session/storage behavior and institutional M0 acceptance |

The selected-source manifest intentionally excludes .env/secret storage, docs,
vendor, node_modules and built assets. Do not rename it a release artifact or SBOM.
The lock inventory records dependency references, not independently verified
package bytes or vulnerability status; Composer dist checksums may be empty.

## M1 source-manifest impact (updated 9 December 2026)

`resources/js/studentity-m1.tsx` and four files under `resources/js/auth/`
(`AuthConsole.tsx`, `api.ts`, `auth-console.css`, `transport.ts`) are now
included in the selected-source manifest emitted by
`php artisan studentity:artifact-manifest --json`.

Consequences for the strict CI verifier
(`scripts/verify-local.php --ci-candidate`):

- The `source-inputs-before.json` and `source-inputs.json` files in
  `storage/app/private/local-verification/` will now record those five paths.
- The before/after digest equality check (`SourceArtifactManifest::matches`)
  will fail if any of the M1 source files are modified during the strict run.
- The mandatory post-test Vite build (`npm run build`) must succeed with both
  M0 and M1 entry points in `vite.config.ts` input array; a missing build
  manifest entry for the M1 asset will cause the Blade root view to throw
  during the PHPUnit HTTP smoke stage.

No new CI infrastructure or workflow changes are required. The existing
`ci-strict-candidate.yml` job (npm build step + `verify-local.php`) covers both
entry points automatically. The M1 source inputs have not yet been
hosted-verified on GitHub Actions; the next manual dispatch will exercise the
updated manifest.

## Scanner and gating policy (recorded with owner, 10 December 2026)

| Decision | Resolution |
|---|---|
| Vulnerability scanner | **Anchore grype**, the Syft family — consumes the Syft SBOM (or scans the image), so the vuln report and the SBOM share one image-digest binding. |
| Secret scanner | **gitleaks** over the Git history + working tree; deterministic rules, exit-code gating. |
| Release fail-gate | Grype **blocks on any Critical or High** in shipped components; Medium/Low are reported but do not block. gitleaks blocks on any verified finding. |
| Exception handling | **Time-boxed, owner-signed waiver** bound to a specific CVE/finding, with an expiry date and a re-review due date; a scan fails unless the waiver is present **and** unexpired. No standing "ignore this CVE" allow-list. |
| Scope note | No clean-scan result is claimed yet; these are the *policy* the CI signing job will enforce. Actual first run evidence still pending hosted dispatch. |

## Proposed scanner-gate and waiver plumbing (proposal-only, checkpoint-gated — 10 December 2026)

**Status: draft contract for the owner's review. Nothing here is wired into a workflow, no
tool is installed, and no value is filled in.** `ci-strict-candidate.yml` currently has no
scanner or signing job; this describes what a *future* signing job would enforce. Execution
requires an owner checkpoint and a hosted dispatch (this packet's own rule: no hosted/CI
result is claimed here).

**Where the gate would live.** A new job, downstream of the current
`strict-ci-candidate` test job, with a separate (to-be-decided) signing identity — the
existing test job's `contents:read` must *not* be widened to hold release authority. It
consumes the Syft SBOM produced over the pushed image digest (one digest binding for SBOM
+ vuln report) and adds two checks:

| Check | Tool | Block condition | Waivable? |
|---|---|---|---|
| Vulnerability gate | **Anchore Grype** over the Syft SBOM (or the image) | any **Critical or High** in shipped components; Medium/Low reported but do not block | Yes — a matching, unexpired waiver below |
| Secret gate | **gitleaks** over Git history + working tree | any **verified** finding | **No** — a gitleaks finding always blocks |

**Gate logic (pseudo, one job).**
1. `grype sbom:<sbom> -o json` → collect findings at severity Critical/High.
2. For each such finding, match a waiver record by exact finding id (CVE id).
3. A finding is **suppressed only if** a waiver exists *and* `expires >= now` *and* the id
   matches exactly. Any un-waived or expired Critical/High → job **fails**.
4. `gitleaks` (pinned ruleset, exit-code gated) → any verified finding → job **fails**,
   unconditionally.

**Waiver contract.** One data file (proposed path `.waivers/studentity-fnd01.yml`), one
record per waived finding, owner-signed and time-boxed. The gate fails unless a record is
present **and unexpired**. No standing "ignore this CVE" allow-list. Every value below is
left blank for the owner — none is invented:

```yaml
# .waivers/studentry-fnd01.yml  (proposal schema; fields owner-filled; file is proposal-only)
waivers:
  - id: ""              # stable waiver id (owner-chosen, e.g. "wv-0001")
    finding: ""         # exact Grype finding id / CVE id this waiver covers
    severity: ""        # Critical | High   (only these are waivable; Medium/Low never need a waiver)
    component: ""       # shipped component + version the CVE is reported in (from the SBOM)
    reason: ""          # one-line justification for deferring the fix
    expires: ""         # ISO-8601 date; the gate suppresses the finding only while now < expires
    reReviewDue: ""     # ISO-8601 date the owner must re-review by (informational, does not extend expiry)
    signedBy: ""        # owner signatory identity (owner-supplied; not inferred)
    signedAt: ""        # ISO-8601 timestamp of signature (owner-supplied)
```

Gating rule in one line: `block = (Critical/High findings not matched by a present,
unexpired waiver) or (any verified gitleaks finding)`.

**Open items this draft does not decide** (remain owner/institution checkpoints): the
signing identity and key custody for the gate, whether waivers live in-repo or in a
signing-side store, the gitleaks ruleset version and allow-list scope, and the hosted
dispatch that first exercises the gate. No scanner, waiver, key, region or retention value
is asserted here.

## Proposed image hardening (10 December 2026)

Working from the current `Dockerfile`. These change the image digest and so go
through the owner's checkpoint (they invalidate the verified `studentity-m0:local`
digest `sha256:6393…` and its build log `storage/app/private/studentity-docker-build-verified.log`).

**Implemented (10 Dec 2026, item #1 — base-image pinning).** The three mutable
base tags are now pinned to their **multi-arch manifest-list (index) digest**
resolved from Docker Hub's registry API on 10 Dec 2026. The index digest (not the
single-arch sub-digest) is the reproducible pin: it keeps the image multi-arch on
any future build platform while still making two builds of the same commit resolve
to identical base images — a prerequisite for the owner's "sign the image by digest"
decision.

| Base | Mutable tag (was) | Pinned `FROM` digest | linux/amd64 sub-digest (reference only) |
|---|---|---|---|
| Node build stage | `node:24-bookworm-slim` | `sha256:115c0283a4266dd3efe6c0cd3841738842d8fd66fb8b4fd2eebbaee2ff7d27b8` | `sha256:987aaf3d…fcced96` |
| Composer stage | `composer:2` | `sha256:faffbcaa22e8687143d4d26d474105f78a9ab13cd2835e3292b52d2768d75e50` | `sha256:c73e94fb…59eac` |
| Runtime | `php:8.4-apache-bookworm` | `sha256:4920870fe522bc33b79781364545992d5a2c7f2a80ae06ff3ac657c486f2b8fb` | `sha256:2e43e341…1104` |

**Implemented and locally verified (10 Dec 2026).** Local build
`docker build --pull -t studentity-m1-pinned:local .` succeeded — all three pinned
bases pulled and resolved, multi-stage assembly and `apache2ctl configtest` passed,
image exported. The container was smoke-tested on loopback with a disposable
non-secret `APP_KEY`:

- `GET /m0/health` → **200** `{"status":"ok","phase":"M0","mode":"synthetic-only"}`
  (PHP booted, ext-mongodb present, session store writable).
- `GET /` (M0 index) → **200**; `GET /synthetic/m1` (M1 console page) → **200** —
  confirms the M1 entry point ships in the same pinned image.
- `GET /build/assets/studentity-m1-C10-lS5y.js` (baked `public/build`) → **200** —
  the M1 bundle is present in the final image and served by Apache.

Verified image digests (local, pre-push): content/manifest-list digest
`sha256:540214e57d92b546936cf80252409e9f8d9cfb2d8fd63b726f2c3191112dfa05`,
per-arch `sha256:ab32a20de3a0ca8cbdc4186a3d4e2e348ee1410c7f428299593d52fe9fee5773`
(amd64). This **supersedes** the 9 Dec M0 baseline `studentity-m0:local`
`sha256:6393945aa68a8fde016e6b5d52e03ac1af76211e4d3dbc4fa0363b91e7385225`
(it was built from the pre-pin `Dockerfile`). The *authoritative* pushed digest is
still the hosted CI dispatch value; these local digests are only a pre-push build
check. Rollback: revert the three `FROM` lines + the two comment lines (single-file
change; the pre-edit `Dockerfile` is the rollback).

**Runtime smoke dependency (not a pin defect):** the image ships no `.env` and bakes
`database/database.sqlite` read-only into a layer, so Laravel's default
`SESSION_DRIVER=database` throws `SQLSTATE[HY000] … attempt to write a readonly
database` at session save and every stateful (cookie) request 500s. A real Render
deploy supplies `.env`/writable volumes; for the local smoke test,
`SESSION_DRIVER=file` was set so sessions write to the container-writable
`storage/framework/sessions` (created and `chown www-data` in the `Dockerfile`). This
is a deployment-environment gap to note for the FND-07 host-composition review, not
a regression in the base-image pinning.

**Still pending owner checkpoint (items #2–#4):**
2. **Non-root runtime** (`USER www-data`) — `PORT=10000` is unprivileged, so Apache does
   not need root; contains blast radius.
3. **Apache hardening** — `ServerTokens Prod`, `TraceEnable Off`, disable
   `autoindex`/`info`/`userdir` modules, add `nosniff`/`X-Frame-Options: DENY`/
   `Referrer-Policy` headers (HSTS at Render's TLS edge, not in-container).
4. **Hygiene** — `apt-get clean`, drop `libssl-dev` build headers post-`pecl`, move
   `composer` install into a build stage so the runtime image does not ship it.

## Decisions recorded with owner (10 December 2026)

| Decision | Resolution | Basis |
|---|---|---|
| Deployment/package format | **OCI image** (multi-stage Dockerfile: Node build → Composer → `php:8.4-apache-bookworm`, Apache+mod_rewrite, ext-mongodb 2.5.7, baked `public/build`, `PORT`=10000). Host target: Render with Docker (synthetic staging first). | `Dockerfile`, `.dockerignore`; handoff "Deployment platform decision". |
| SBOM producer | **anchore/syft run over the final image**, CycloneDX output (SPDX acceptable). The SBOM binds to the exact pushed **image digest** (Syft image-mode records the digest it scanned), per the owner's "sign the exact Docker image by digest; bind its SBOM and provenance to the image digest" ruling. | Owner decision, 10 Dec 2026. |
| SBOM scope consequence | Syft image-mode is container-native (per-layer, includes base `bookworm` OS packages + the PHP/Mongo extension), which directly answers the "shipped PHP vs build-only npm/dev tools" row — Vite build-time inputs stay in the build stage and are not shipped, so only runtime dependencies appear in the final-image SBOM. | Direct corollary of the two decisions above. |

Still open after these two: scanner + severity/exception policy (item #2), signing identity/key custody (item #3 — process is decided, the actual authority is not), artifact/evidence retention (item #4).

## Decisions remaining with owner/institution

Select the vulnerability/secret **scanner** and its severity/exception policy (item #2),
the signing identity and key custody (item #3), and artifact/evidence retention (item #4);
then obtain independent institutional signoff. The deployment format, runtime and SBOM
producer are now decided (see table above) and are no longer open. No provider,
institution legal basis, region, retention duration, key or production budget is
invented. This review prepares those decisions; it neither provisions them nor
stalls synthetic UI design behind production artifact decisions.

## Concrete verifier and rejection policy

`php scripts/verify-local.php --ci-candidate` (local explicit PHP8.4 binary).
Skipped/incomplete/risky/warning/notice/deprecation/empty-suite outcomes fail.
Mandatory post-test Vite build and selected-source before/after equality remain;
deployable=false. The workflow prebuild supplies assets required by the HTTP
smoke test on clean checkout. --preflight-only cannot combine with strict mode.

No result in this packet grants production readiness, API binding or private
file delivery. FND-07 scope/DTO/logging/host composition and FND-06 operational
storage/scanner/auth/recovery acceptance remain separate reviews.
