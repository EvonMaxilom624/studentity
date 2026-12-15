# Cross-Milestone Contract Ledger (proposed; verify canonical routes)

| Producer | Consumer | Contract | Required semantics | Failure behavior |
|---|---|---|---|---|
| M1 | M2–M5 | Actor/session/role/program grant | Current scope, MFA freshness, revoked-state version | Default deny stale/unknown actor |
| M2 | M3/M4/M5 | Student/target-year academic fact | Permanent ID reference, program/year/term, effective and approved date, provenance | Unknown is not verified |
| M2 | M4/M5 | Student acknowledgment snapshot | Exact form/policy version and content hash | Admin proposal not equivalent to student acknowledgment |
| M3 | M4/M5 | Exact document/program acceptance | Requirement key, version/page, reviewer, receiving program | Scanner unknown/unsafe denies |
| M3 | M4 | Document invalidation/restriction event | Durable event ID, scope, exact document version, decision | Investigation flag alone does not revoke |
| M4 | M5/M6 | Certificate state projection | Authenticity, lifecycle, clearance and lookup availability separate | No optimistic clearance during recovery |
| M4 | Public/M6 | Restricted QR lookup response | Only institutionally approved fields and neutral unavailable states | No namesearch/enumeration |
| M5 | All | Export scope and retention decision | Report policy, actor, fields, purpose, expiry and audit | Reauthorize before download; no public objects |
| M5 | M3/M4/M6 | Legal hold/disposal and reconciliation | Schedule approval, hold, deletion evidence | No resurrecting lawful disposal |
| M0/M1 | All | Outbox/journal reconciliation | Correlation/event ID, idempotency, actor version | Fail closed on uncertain restore |

Every specialist must propose DTO and event-contract changes as reviewed versioned additions. **Primary Codex owns global schemas, authorization middleware and merged integration.** API operations here are capabilities, not invented existing route paths.
