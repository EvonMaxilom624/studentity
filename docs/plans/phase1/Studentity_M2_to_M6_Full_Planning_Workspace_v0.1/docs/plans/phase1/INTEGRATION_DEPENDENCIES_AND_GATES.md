# Cross-Milestone Integration Dependencies & Gates

**Plan status:** design only; none of the milestones described below is accepted by this document.

## 1. Dependency chain

```mermaid
flowchart TD
  M0[M0 foundation — confirmed closed by project owner]
  M1[M1 identity, sessions, role scope and audit — verify acceptance]
  M2[M2 profiles, academic years, verified enrollment]
  M3[M3 secure evidence, exact-version approval]
  M4[M4 certificate eligibility, issuance and public verification]
  U[University approvals — feature-specific production gates]
  M0 --> M1 --> M2 --> M3 --> M4
  M2 --> M4
  M1 --> M3
  M1 --> M4
  U -.-> M2
  U -.-> M3
  U -.-> M4
```

### Integration ownership

| Boundary | Producer / owner | Consumer | Required contract |
|---|---|---|---|
| Authenticated actor/role/program grant | M1 | M2/M3/M4 | Trustworthy active grants, verified identity, session/MFA freshness, server-side deny default |
| Official student/year profile snapshot | M2 | M4 | Student ID, target AY, exact acknowledged submission+policy versions, completion state |
| Academic status and effective date | M2 | M4 | Approved/effective time, authorizing role and evidence; no backdating |
| Enrollment term confirmation | M2 | M4 | Target AY and term, official verification decision and evidence provenance |
| Approved document requirement catalogue | M3, with academic policy context from M2 | M4 | Stable versioned requirement keys by program/year/classification |
| Document program acceptance and invalidation events | M3 | M4 | Exact document/version, scoped decision, impact, durable event id and replay semantics |
| Authorized certificate lifecycle/clearance | M4 | Student dashboard, reporting, public verifier | Separate issuance authenticity, lifecycle, current clearance, uncertainty |
| Privacy/report/disposal controls | Cross-cutting governance | All milestones | Minimum data use, field/file permissions, legal holds, approved retention and public disclosure |

## 2. Technical gate checklist

### G-M2: Begin formal M2
- [ ] Actual Git branch/commit identified; working tree reviewed.
- [ ] M1 acceptance evidence for authenticated student and scoped administrative actors.
- [ ] Laravel/MongoDB integration tests running on synthetic local replica set.
- [ ] Existing SRS v1.1, OpenAPI and MongoDB schema loaded and exact mapping checked.
- [ ] University-specific form/calendar/field templates represented clearly as **synthetic draft**, not official before authorization.

### G-M3: Begin formal M3
- [ ] Program and annual context from M2 reliable and scoped.
- [ ] Document category/requirement policy contract agreed; existing approval governance reused.
- [ ] Protected private storage and scan/quarantine architecture spike passes deny-on-failure tests.
- [ ] Exact-version acceptance and cross-program authorization model tested.

### G-M4: Begin formal M4
- [ ] M2 term-year and acknowledged profile inputs authoritative.
- [ ] M3 doc approvals, version states, investigation flags and event replay reliable.
- [ ] `certificate_year_slots` uniqueness and ACID transaction proof repeated against current MongoDB deployment.
- [ ] Separate minimal verification register retention/disclosure approved for production; synthetic testing allowed before official approvals.
- [ ] PDF/QR wording and public disclosure policy gate explicitly enforced.

### G-RELEASE: Milestone completion (each)
- [ ] All critical business behavior + server-side authorization negative tests passing.
- [ ] MongoDB unique index, transaction rollback, race and idempotent retry tests passing where relevant.
- [ ] All affected request/response contracts compared with current OpenAPI; no silent API breaking changes.
- [ ] Previous milestone regression suites and both applicable frontend builds passing.
- [ ] No unresolved critical/high defects, and approved low-risk deferrals documented.
- [ ] Release report includes commit SHA, commands, counts, failures, coverage and nonproduction scope.
- [ ] Written project-level milestone acceptance recorded; **production** approvals are separately required.

## 3. Cross-milestone high-risk scenarios

| Scenario | M2 | M3 | M4 | Expected result |
|---|---|---|---|---|
| Profile 100%, documents missing | Official acknowledged profile | Required docs missing | No issuance | Display distinct task states; no false clearance |
| One verified enrollment term, next term starts | Year/term confirmed | No change by default | Year term gate stays satisfied | COR not automatically demanded anew |
| Student shifts program midyear | Assignment history and destination approval | Reevaluate document requirements | Material certificate supersession when necessary | Only one operative cert/student-year |
| Program A accepts document; Program B sees it | Scope maintained | B must get separate authorized acceptance | Uses applicable current program decision | No cross-program access leak |
| Global investigation flag | Academic and profile unchanged | Existing approvals continue; new reuse blocked | Existing certificates unaffected by flag alone | Not revoked without confirmed decision |
| Confirmed global invalidity | Snapshot refs retained | MFA/impact-preview approved invalidation | Historical dependent certificates revoked | Retryable complete outcomes; no silent delete |
| Authorized evidence restoration | Historic academic context maintained | Global restoration approval | New-number reissues on eligible years | Revoked originals still revoked |
| Status becomes inactive on future date | Approved/effective timestamps | No automatic doc invalidity inference | Current clearance changes at effective point | Issuance authenticity retained |
| Historic completion after cutoff | Scoped exception, truthful Late | Exact year/doc decisions | New truthful historic issue, not current clearance | No backdate/current-year substitution |
| Underlying evidence lawfully disposed | Historical approval decisions as lawfully retained | Authorized disposal and holds | Minimal register retained for separate approved period | Verify historical issuance during approved retention |
| Partial database restoration | Reconcile academic state | Reconcile approvals | Clearance temporarily unverifiable | No false valid response |
| Revoked operator restored from old backup | M1 ACL reconciliation | Access denied to file operations | Access denied to certificate actions | Fail-closed permission enforcement |

## 4. Parallel work policy

- Design and contract reviews for M2/M3/M4 may proceed concurrently now.
- Implementation spikes using **synthetic isolated** data may happen before upstream release *only if* they do not introduce live APIs or weaken security gates; mark them `experimental`.
- Production-path integration should move downstream only after upstream owner accepts the contract; otherwise use adapters/mocks and a test plan, not invented success states.
- Don't treat test counts alone as acceptance. Milestone-specific evidence, versioned source and release signoff are required.

## 5. Source-authority order

1. Final SRS v1.1 and approved OD/AUD decisions.
2. Current accepted MongoDB migrations/validators and verified repository code.
3. Existing OpenAPI contract.
4. Approved ADRs; Blueprint v0.1 as historical architecture reference when an ADR has superseded it.
5. These planning-only documents.

If a conflict is found, prepare a concise design-impact decision for the owner; don't silently replace original requirements or approve university policy on their behalf.
