# M1 Identity and Access: repository inspection and integration design

Date: 4 December 2026 (Asia/Shanghai). Status: owner-approved design; implementation in progress, not an M1 release.

## Owner decision and baseline

The owner explicitly closed and accepted M0 in the M1 development instruction on
4 December. This authorizes synthetic M1 development and supersedes the historical
M0-entry hold. It does not fabricate signed release evidence or university approval
for production use. The inspected starting revision is
`1ebb8d319a233420f76558ac5e2122b76fd66226` on `master`; its working tree was clean.
This is the inspected development starting point, not an independently signed M0
release attestation. Preserve all earlier commits.

The canonical execution record remains `docs/handoffs/handout_codex.md`.
This document is the M1 inspection/design proposal linked from that record.
SRS v1.1, Blueprint v0.1, accepted ADRs, source OpenAPI, existing migrations,
`app/Domain/Identity/`, and `M0MongoLiveIntegrationTest.php` remain unchanged.

## Inspection actually performed

Read all eight requested candidate entry documents/contracts, candidate policy and
overlay examples, repository instructions/handoff, Composer/npm configuration,
installed routes/auth/Sanctum composition, authorization/session/registration code,
and representative live MongoDB and HTTP tests. Consulted finalized SRS identity
and account requirements, Blueprint, ADR-01 and ADR-02 in the sibling source folders.

The extracted candidate has a second directory with the same package name inside
its outer directory. All 46 entries in its FILE_MANIFEST.json matched disk hashes.
The original ZIP was not present at the inspected Profiling directory level; this
checks extracted-file integrity, not the original archive bytes.

| Component | Actual baseline |
|---|---|
| PHP CLI | Explicit C:/tools/php84/php.exe 8.4.27 |
| Laravel / Sanctum / Tinker | 13.42.0 / 4.4.0 / 3.1.0 |
| MongoDB Laravel integration / PHP library | 5.12.0 / 2.5.1 |
| PHPUnit / Vite | 12.5.44 / 7.3.8 |
| Routes | Six entries: root, M0 health, Sanctum CSRF, two framework storage routes, /up |
| M1 API | None of the candidate's 20 operations is registered |
| Live catalogue check | Both local dev/test catalogues: 62 collections, 128 defined indexes, 190 physical catalogue indexes; checker passed |
| Existing full strict suite | 801 tests / 5,226 assertions, exit 0, 1m 55.998s |
| Frontend | Existing strict-verifier build passed (35 modules, 791ms); second build passed (731ms); TypeScript noEmit exit 0 |
| Candidate standalone checks | 92 domain checks and 25 synthetic flow checks passed; no Laravel/API acceptance implied |

Full strict evidence:
`storage/app/private/local-verification/5e5e9ce2228e0bd78fa88361b3cdbb2c/`.
No dependency installation, version changes, migration, database drop, cloud
provisioning, or M1 route activation was performed during inspection.
The unqualified verification-preflight script initially refused the ordinary
non-testing environment. The strict runner supplied its guarded testing environment
and passed. The refusal was preserved; no guard was weakened.

There is one Vite application. The existing CI performs pre-test and post-test
builds of that same application; there is no second frontend package to invent.

## Reuse map and remaining implementation gaps

| Slice | Existing functionality to retain | Missing integration or evidence |
|---|---|---|
| FND-03a | Sanctum stateful API configuration, bearer fallback disabled, AuthenticateSessionIdentity, SessionRevocationService, encrypted/fenced session labs | Runtime shared encrypted transport/provider, consistent session records and credentials provider, real /me and logout handlers, first-party HTTP tests on registered routes |
| FND-03b | AccessDecisionService, MongoAuthorizationRepository, current grant digest, scoped middleware, active-admin unique index and collision test | Restricted former-student self/history/recovery actions, fresh privileged MFA policy, operation-specific resources, field-level projections, route-level rejection tests |
| FND-04 | Atomic registration/audit/outbox services, redacted Problem responses, correlation and authority receipt/journal protocols | Authentication decision audit integration, distributed abuse controls, idempotent endpoint orchestration, review of failure/reporting boundaries |
| FND-05 | Notice requirements in RegistrationPayload and activation/admission tests; accepted notice/ack/consent collections | Versioned notice retrieval/publication authority adapter, exact hash/effective-date acknowledgment, material renewal and separate consent HTTP workflows |
| IAM-01 | ChallengeVerifier, registration prerequisite/claim/activation repositories, immutable original command and allocation protocols | Real start/verify controllers, synthetic delivery adapter, selected permanent-ID format, transaction and concurrent confirmation acceptance on actual routes |
| IAM-02/03 | Separate credentials and verified-alias schemas; session and challenge foundations | Password provider and all approved aliases, enumeration-resistant OTP/password reset, transactional CAS and shared throttles, revocation on credential changes |
| IAM-04 | Grants, coordinator invitations and credentials collections; current MFA timestamp field | TOTP enrollment/verification with encrypted secret and replay CAS, pending-MFA sessions, invitation acceptance and scoped revocation workflows |
| IAM-05 | Identity verification/identifier/duplicate schemas; preserved UUID identities and provenance | Official-source corroboration, scoped review, collision state, impact preview and atomic manual link/merge with audit |
| IAM-06/07 | Recovery cases with bounded custodian decisions, authority/recovery receipt primitives | Replacement-email verification and student-owned password completion, independent current appointments/approvals, dual-custodian recovery, MFA reenrollment and restore tests |

## Conflicts resolved or requiring design review

1. Work on master as explicitly required by the owner. Candidate instructions to
   create feat/m1 branches are not adopted. No duplicate repository or worktree.
2. Do not bulk-copy m1-src or add another policy namespace. Existing Laravel domain
   services carry stronger authority binding and test evidence. The demo stays an
   external reference, with no production binding or plaintext OTP API response.
3. Permanent System ID uses the owner's selected STY-YYYY-XXXXXXXX format. The
   candidate's ST- plus 32 hexadecimal digits conflicts with that decision.
   Retain original issued IDs, issuer lookup, uniqueness and nonrecycling semantics.
4. Repository roles are student/coordinator/system_admin and account states are
   lowercase. Candidate administrator/title-case values are incompatible with the
   accepted BSON enums and protected UserKind. Adapt incoming contracts explicitly.
5. Keep exact sessionEpoch == authoritativeEpoch. Candidate >= can accept an
   impossible future epoch. A boolean trusted flag or same-backup journal cannot
   replace bound, independently current authority evidence.
6. AccessDecisionService currently denies inactive/withdrawn/graduated accounts
   outright. SRS FR-ACT-015/017 requires authenticated historical read, security and
   reactivation access. Add a narrow, explicit self-owned read-only action set;
   ordinary edits and all unknown actions remain denied.
7. The candidate's account.me shortcut occurs before staff active-state checking.
   Retain disabled/inactive staff denial. Fresh MFA must protect administrative
   actions and the owner-required coordinator MFA must also be enforced.
   Candidate five-minute freshness and 12-character password limits are proposed
   values, not institutional acceptance. Use explicitly test-scoped policies until
   accepted operational values are supplied; respect bcrypt's byte bound or use a
   reviewed Argon2id configuration, never silently truncate accepted passwords.
8. auth_challenges.consumed_at is an optional BSON date, not a nullable BSON date.
   Match the established absent-field convention, with purpose/digest/expiry/attempt
   CAS in one atomic operation. TTL is cleanup, not an authorization decision.
9. recovery_approvals is not an accepted independent collection: custodian decisions
   are embedded in recovery_cases. Keep that mapping and independent appointment
   proofs; do not invent a fourth application role for external custodians.
10. official_notice_versions has approved/active/retired states and mandatory
    approval/object references. Draft examples must not masquerade as approved BSON
    notices. Synthetic test authorities and artifacts must remain clearly labeled.
11. The existing derivative covers seven operations, the candidate CSV twenty.
    The CSV has no complete DTOs and omits necessary invitation acceptance, TOTP
    enrollment, recovery completion and impact-preview transport operations.
    Reconcile the original OpenAPI and add a reviewed derivative contract for these
    workflows; preserve the original and existing seven-operation historical contract.
12. Render currently serves a synthetic preview with array sessions/cache. This is
    not the shared encrypted M1 session store. Do not connect live auth to that
    preview configuration or automatically deploy M1 while it remains unsuitable.
13. M0 acceptance does not turn the advisory readiness inspector into an activation
    authority. Do not simply switch its hardcoded blocked/false fields to green.

## Recommended implementation approach

Integrate within the existing domain and infrastructure modules. Promote reviewed
session/authority mechanisms through explicit runtime adapters and test those same
registered routes against the local replica set. Keep synthetic keys, notices,
issuers, mailboxes and independently simulated authority recovery boundaries in
fixtures. Missing operational authority evidence continues to fail closed.

Bulk overlay installation is rejected because it introduces conflicting enums,
weaker authority assumptions and duplicate policies. A replacement identity stack
would discard existing transaction and recovery proofs and require much broader
revalidation. Selective integration is the recommended design for owner review.

## Incremental execution order and exit checks

Each slice has a red/green test cycle, focused MongoDB/HTTP verification, diff review,
and a small commit of explicitly selected files. Do not push/deploy automatically.

- [x] Inspection: verify candidate integrity, source authorities, clean starting
  revision, live catalogues, protected hashes and baseline tests/builds.
- [ ] FND-03a: compose real cookie-only session transport and lifecycle; /me and
  logout contract; prove anonymous 401, forged/missing CSRF 419, rotation, old-cookie
  rejection, no bearer fallback and no response/exception secret disclosure.
- [ ] FND-03b: server-resolved grants/resources/fields and exact epochs; prove
  cross-program 403, read-only former students, disabled staff denial, current
  revocation/partition/restore denial and active-admin collision behavior.
- [ ] FND-04: integrate safe errors, decision audit, durable throttling and replay
  boundaries before account-changing endpoints; prove rollback and retry do not
  duplicate authoritative state, and audit failure denies protected actions.
- [ ] FND-05: approved exact notice versions and independent acknowledgments/consent;
  prove draft/unapproved/stale-version rejection and immutable old evidence.
- [ ] IAM-01: registration and email confirmation; reuse existing prerequisite and
  activation transactions, expose no OTP, issue one permanent ID only after verified
  confirmation; concurrent confirmations, issuer outage and audit rollback tests.
- [ ] IAM-02/03: verified aliases/password, OTP login and reset; neutral public
  responses, CAS/retry/expiry/lockout checks and obsolete-session invalidation.
- [ ] IAM-04: TOTP, pending-MFA privileges, invitation/acceptance, grant revocation;
  test cryptographic vectors, replay/race, scope, inactive staff and stale MFA.
- [ ] IAM-05: manual identity review, duplicates and impact-preview link/merge;
  prove name/upload alone never verifies, collisions block conflicting identity,
  and all original IDs and provenance survive failure/retry/merge.
- [ ] IAM-06/07: lost-email and two-custodian administrator recovery; prove current
  appointments, distinct approvals, student-controlled new password, old-alias and
  session invalidation, MFA reenrollment and old-backup privilege denial.
- [ ] Frontend integration: connect reviewed synthetic auth flows only after their
  endpoints pass; keyboard/accessibility and session-expiry/CSRF/error smoke.
- [ ] Acceptance/release: map all 20 API rows and 26 scenarios to real methods and
  revision-specific execution evidence; full M0 regression, both build stages,
  catalogue/concurrency/rollback/recovery evidence, lock/source hashes, security
  review and named technical acceptance. Only then assemble the v1.0 release ZIP.

No M1 acceptance row is marked passed from the standalone package or M0 lab totals.
All twenty endpoint rows remain unimplemented at this inspection revision. Existing
lab proofs are reuse evidence rather than an accepted route-level implementation.

## Operational decisions still separate from synthetic development

Production authority/journal custody and restore independence; shared encrypted
session host and protected keys; sender transport/control; approved notice text and
legal basis; appointment/custodian proofs; exact MFA/password/throttle policy;
hosted MongoDB transaction/backup/recovery acceptance; signed image/SBOM/provenance
and M1 technical reviewer signoff. Do not invent values or approvals to pass tests.

## Evidence preservation

Protected SHA-256 values remain:
- UserKind.php: A79AE473FEE5482E5DFFB0EEF81E3F4BD4C350EA85F2B7AB0D99884CC065BED1
- M0MongoLiveIntegrationTest.php: 5D54B0911AB0CCE2BD8D5EE6F4CE980A9BE7539BFE531DE5A2A0EC2281BC19A0

Finalized source hashes recorded read-only:
- SRS v1.1 DOCX: 7FCF5302872249A32C0326271530779094CC2A15E75C94F5A34784A08679E0AE
- Blueprint v0.1 DOCX: 0D4664F47D90479D13D211AF09A7AE3D254A75E0D2A7194F5978192F72950903

Owner approved this design and M1 execution in chat. See the canonical handoff for tested increments and the pending runtime composition decision.


## Execution update (4 December 2026)

Owner approved the isolated synthetic composition. See the current canonical
handoff checkpoint and the two execution CSVs for tested runtime coverage at
`7fc28d9fbe79bb89c54d6a48c1c80cc605348408`. The original inspection table above is historical to its
starting revision. Full M1 acceptance and production readiness remain pending.
