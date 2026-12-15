# M5–M6 Proposed Acceptance Tests — Not Executed

New tests in this package: **42** (M5: 21, M6: 21). Existing M2–M4 plans contribute **44** cases. The workbook includes all **86**. All test path, run SHA and exact SRS fields need later local verification.

## M5 proposed tests

| ID | Type | Scenario | Expected result | Story |
|---|---|---|---|---|
| M5-T01 | Approval | Unapproved report catalogue | No publication | M5-01 |
| M5-T02 | Access | Other-program aggregate query | Denied | M5-02 |
| M5-T03 | Privacy | Small-cell aggregate inference | Suppressed per approved policy | M5-04 |
| M5-T04 | Domain | Metric year/version boundary | Reproducible time-correct values | M5-03 |
| M5-T05 | Access | Student requests admin report | Denied server-side | M5-02 |
| M5-T06 | Privacy | Document aggregate request | No private file or reasons | M5-05 |
| M5-T07 | Domain | Certificate status aggregate | Authenticity and clearance separated | M5-06 |
| M5-T08 | Accessibility | Keyboard and assistive dashboard | Accessible table alternative | M5-07 |
| M5-T09 | Export | Disallowed export field | Denied; no generated object | M5-08 |
| M5-T10 | Access | Grant revoked before download | Download denied | M5-09 |
| M5-T11 | Export | Expired private download | No access after expiration | M5-09 |
| M5-T12 | Reliability | Duplicate export worker retry | One logical export result | M5-09 |
| M5-T13 | Access | Unauthorized audit explorer | Denied | M5-10 |
| M5-T14 | Integrity | Missing audit journal link | Gap surfaced without secret exposure | M5-11 |
| M5-T15 | Reliability | Duplicate notification retry | Idempotent logical result | M5-12 |
| M5-T16 | Approval | Unsigned/self-approved config | Not published | M5-13 |
| M5-T17 | Privacy | Unverified data rights request | No unauthorized data release | M5-14 |
| M5-T18 | Retention | Active legal hold under due disposal | No deletion | M5-15 |
| M5-T19 | Recovery | Disposed evidence restored from old backup | Not resurrected | M5-16 |
| M5-T20 | Access | Unauthorized operations dashboard | Denied, no secrets | M5-17 |
| M5-T21 | UAT | Integrated M5 role/access test | Critical cases pass with evidence | M5-18 |

## M6 proposed tests

| ID | Type | Scenario | Expected result | Story |
|---|---|---|---|---|
| M6-T01 | Release | Incomplete evidence manifest | Release blocked | M6-01 |
| M6-T02 | Trace | Critical SRS without executed test | Acceptance blocked | M6-02 |
| M6-T03 | E2E | Student-to-certificate scenario | End-to-end gates enforced | M6-03 |
| M6-T04 | Security | Cross-program IDOR/stale role | Denied | M6-04 |
| M6-T05 | Security | CSRF/session/MFA misuse | Denied and audited | M6-04 |
| M6-T06 | Privacy | QR enumeration/abuse | Throttled, no sensitive output | M6-05 |
| M6-T07 | Security | Dependency/secret scan | No critical/high open defect | M6-06 |
| M6-T08 | Concurrency | Parallel issue same student/year | One operative slot | M6-07 |
| M6-T09 | Transaction | Failure during issuance | Rollback, no orphan records | M6-07 |
| M6-T10 | Reliability | Duplicate queued event | Idempotent result | M6-08 |
| M6-T11 | Security | Scanner timeout | Quarantine remains inaccessible | M6-09 |
| M6-T12 | Retention | Legal hold and disposal recovery | Hold respected | M6-10 |
| M6-T13 | Recovery | Partial academic/certificate restore | Clearance unverifiable | M6-11 |
| M6-T14 | Recovery | Old revoked-admin backup | No restored privilege | M6-11 |
| M6-T15 | Recovery | RPO/RTO drill | Measured vs approved objectives | M6-12 |
| M6-T16 | Load | Approved workload stress | Within approved targets | M6-13 |
| M6-T17 | Accessibility | Assistive multi-role UAT | No blocking defects | M6-14 |
| M6-T18 | UAT | Student/coordinator/admin scripts | Evidence and allowed deferrals | M6-15 |
| M6-T19 | Release | Deployment rollback exercise | Safe recovery verified | M6-16 |
| M6-T20 | Operations | Alert/incident escalation drill | Signed runbook handoff | M6-17 |
| M6-T21 | Governance | Production request with no approval | No production processing | M6-18 |

**Proof convention:** match exact SRS v1.1 ID, accepted source SHA, command/test artifact, pass/fail, severity and reviewer; 0 passing tests are claimed here.
