# IAM-06/07 uncertain-commit: durable reconciliation + HTTP handling — implementation spec (Codex backend lane)

Status: **proposal-only spec, checkpoint-gated.** Nothing here is implemented. This is a
task brief for Codex's backend scope — `app/Infrastructure/SyntheticM1/**`,
`routes/synthetic-m1.php`, `tests/Feature/SyntheticM1*` — which the owned-scope agent
will not edit. Execution requires Codex to take up this checkpoint and coordinate the
canonical handoff (`docs/handoffs/handout_codex.md`) per `AGENTS.md`.

Source of the gap: `handout_codex.md` "Acceptance limits and next work" (10 Dec 2026
checkpoint) — actual service-operation coverage exercised
`SyntheticNoticeAcknowledgmentService::acknowledge` and `SyntheticIdentityService::read`
with a dropped commit request and a dropped successful commit reply; all four produce
`UnknownTransactionCommitResult`, and neither returns an accepted result or identity
payload under uncertainty. Proven: 409 fail-closed. **Not** proven: automatic
resolution, or any general idempotency/recovery guarantee. No automatic business
retries are present in production code yet.

## Grounded symbols (do not invent alternatives)

| Symbol | Role in this spec |
|---|---|
| `SyntheticStaffAccess::run(closure)` | The transaction wrapper both services use (`$this->access->run(function (Session $tx) …)`). Currently propagates the driver's `UnknownTransactionCommitResult` uncaught — the seam where a reconciliation hook would live. |
| `SyntheticNoticeAcknowledgmentService::acknowledge(string $user, string $digest, array $input): array` | IAM-06/07 notice acknowledgment mutation. |
| `SyntheticIdentityService::read(string $actor, string $digest, string $student): array` | Identity read boundary. |
| `SyntheticRecoveryService`, `SyntheticPrivilegedRecoveryService` | Credential/recovery mutation boundaries (IAM-06 / IAM-07) — the "extend faults to" targets. |
| `SyntheticAuthority` + encrypted synthetic mailbox | The independent authority/delivery boundary. |
| Driver error label `UnknownTransactionCommitResult` | Already asserted in `tests/Feature/SyntheticM1BusinessCommitTest.php` and `SyntheticM1NetworkFaultTest.php` via a proxy `CommandSubscriber` that drops the commit request or the successful commit reply. Reuse that harness; do not add server failpoints. |

## 1. Durable, operation-specific reconciliation / intent policy (define BEFORE adding any retries)

For each service operation, define — and record as blank owner/Codex-filled values in
this spec, never inferred — an **intent record** with:

- a stable **idempotency key** binding the exact operation, actor, target revision,
  and input digest (purpose-bound keyed digest, consistent with the existing
  `SyntheticRegistrationCrypto`/`SyntheticAuthCrypto` domain separation; no `APP_KEY`
  fallback);
- a **commit-outcome classification** persisted with the intent: `committed`,
  `aborted`, or `unknown` (the third is the only one the dropped-reply fault reaches);
- a bounded **reconciliation state machine**:
  - `unknown` → re-observe the operation's owned side-effects against the exact pins
    (acknowledgment rows, success audits, admission revision counts — the same
    counts the 10 Dec checkpoint already proves are *not* auto-repeated);
  - resolve to `committed` **only** when the owned side-effects are observed exactly
    once at the pinned revision;
  - resolve to `aborted`/retry **only** when zero owned side-effects are observed;
  - remain `unknown` (fail-closed, no auto-resolution) otherwise.
- an explicit **no-op rule**: restoring an old application snapshot must never flip an
  `unknown` intent to `committed` or revive revoked/retired state (AGENTS.md
  "reject any design where a restored old backup silently revives revoked
  permissions").

Reconciliation must be **exact-owned cleanup** first, then observation — matching the
bounded raw loopback abort the 10 Dec checkpoint already uses. This is application
reconciliation, **not** a second test-only harness.

## 2. HTTP uncertain-result handling

- On `UnknownTransactionCommitResult` a controller must **never** answer `200` with an
  accepted result (the checkpoint proves the current code already does not), and must
  surface the uncertain state as the existing RFC 7807 problem+json shape with
  `Cache-Control: no-store` — never echo a secret, the raw driver exception, or a
  private message.
- Bounded retry: allow a retry **only** under the §1 policy and only while the
  operation's pins are unchanged; each retry re-observes side-effects. No blanket
  "always retry" path.
- Client contract (for the FND-01 UI record): the UI treats the uncertain response as
  "result unknown — reconcile," not success or failure; it may re-issue the same
  request and the server's §1 key deduplicates it.

## 3. Extend faults to the remaining boundaries

Add the dropped-request / dropped-reply cases (reusing the proxy harness) for:

1. **identity decisions** — `SyntheticIdentityService` verification/decision mutation,
   not just the read;
2. **credential/recovery mutations** — `SyntheticRecoveryService` (IAM-06 lost-email
   completion) and `SyntheticPrivilegedRecoveryService` (IAM-07 enrollment/completion);
3. **independent authority/delivery** — `SyntheticAuthority` revocation and the
   encrypted mailbox delivery boundary, proving a revoked authority makes replay deny
   (401) with no further success audit, as the 10 Dec checkpoint already shows for
   the two service replays.

For each: assert the owned side-effect counts stay exact (no auto-repeat), and that an
exact-owned cleanup + replay converges to one committed outcome.

## 4. Dangerous-change discipline (AGENTS.md)

- Provide the **diff** of the additive policy, **negative tests** (stale pin, restored
  snapshot, double-commit, concurrent same-key), and a **rollback** note: disable the
  synthetic flag / revert the additive code; never restore obsolete credentials, epochs,
  consumed proofs or intent state to undo a completed reconciliation.
- Keep the existing synthetic network guard/proxy; **no** server failpoints, global
  session kills, service/replica changes, production authorities, or
  accepted-catalogue migrations.

## Non-goals

No production failover / stepdown / restore claim, no application-wide
uncertain-commit guarantee, no automatic retries beyond §1–§2, no invented
institutional decision. On completion Codex updates the canonical handoff checkpoint
with a fresh strict run (expected to add a suite; the current baseline is the 10 Dec
`1,108 tests / 10,711 assertions` run) and re-verifies unchanged selected inputs.
