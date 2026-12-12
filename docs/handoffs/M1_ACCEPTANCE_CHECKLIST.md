# M1 Acceptance Checklist (11 December 2026)

## ✅ Completed Verification

- [x] **Strict verifier passed**: 1,213 tests / 12,057 assertions, 7m55.251s
- [x] **Both M0/M1 Vite entries passed**: 98 modules, built successfully
- [x] **TypeScript noEmit passed**
- [x] **Pint for all 16 touched PHP files passed**
- [x] **Source inputs unchanged** during verification
- [x] **Protected UserKind/M0 test and finalized SRS/Blueprint hashes match**
- [x] **62 collections, 128 defined indexes, 190 physical indexes verified**

---

## ⏭️ Open Coordination/Security Items

### 1. TEST-HARNESS Safety Issue
- [ ] **Freeze shared writes and review concurrent mutation-test/helper additions** before final strict rerun
  - Issue: Guard check accepted insert credentials with foreign user_id
  - Expanded insert branch allowlists collections but returns without per-document ownership checks
  - No foreign document was actually written
  - Status: Outstanding safety issue for active writer

### 2. UncertainCommitReconciliation Integration
- [ ] **Evaluate pre-existing unbound UncertainCommitReconciliation** for integration
  - Current status: Preserved, NOT integrated
  - Concern: Zero-visible-effects => aborted/retryable rule contradicted by pending transaction evidence
  - Note: Absent record cannot prove abort; deterministic in-memory key not durable operational reconciliation

### 3. Cross-Process/Crash Recovery
- [ ] **Define durable operation-specific reconciliation/intent policy**
- [ ] **Implement HTTP uncertain-result handling**
- [ ] **Define general idempotency/recovery guarantee**
  - Current: In-request policies only; not cross-process/crash recovery
  - No session IDs serialized for later replay
- [ ] **Verify pending transactions after exhausted errors** (may remain until server resolution)

### 4. Identity/Credential/Recovery Mutations Fault Coverage
- [ ] **Extend faults to identity decisions**
- [ ] **Extend faults to credential mutations**
- [ ] **Extend faults to recovery mutations**
- [ ] **Define independent authority/delivery boundaries**
- [ ] **Exercise ambiguous-commit behavior at actual M1 business-operation boundaries**

### 5. Frontend UAT and Hosted CI
- [ ] **Frontend reconciliation UX/browser/accessibility UAT** with owner
- [ ] **Hosted CI/artifact/SBOM/signing/provenance evidence** with owner

---

## ⏭️ Institutional Approval Items

### 6. Custody and Authority Approvals
- [ ] **Institutional decisions, independent custody approvals** - remain open
- [ ] **Signed release evidence** - remain open

### 7. Assisted Intake
- [ ] **Institution-approved assisted intake for users with no login access**
  - Real delivery and source appointments acceptance pending

### 8. Denied-Case Quarantine
- [ ] **Denied-case quarantine reconciliation**
- [ ] **Disabled/revoked admin reactivation/transfer**

### 9. Compromised Channel Recovery
- [ ] **Compromised privileged email/channel recovery acceptance**

### 10. Business Merge Adapters
- [ ] **Reviewed business-record merge adapters**
- [ ] **Identity fencing for concurrent dependent writes**

---

## ⏭️ Release Items

### 11. Immutable Notice Policy
- [ ] **Approved immutable notice text/source-object availability and publication/renewal protocol**

### 12. Release Artifacts
- [ ] **Browser workflow/accessibility UAT**
- [ ] **CI portability/release artifact/SBOM/signing/provenance evidence**
- [ ] **Final release Git reference**
- [ ] **Institutional production acceptance**

### 13. Secret Management
- [ ] **Full release secret-management scan**

### 14. Authenticated Canary/Fault Sweep
- [ ] **Uniform authenticated canary/fault sweep for every protected operation**

---

## ⏭️ Production Readiness Items

### 15. MongoDB Concurrency
- [ ] **MongoDB concurrency + validators production tests**
  - Real recovery approve/deny, OTP confirmation, completion consumption and reset/recovery process races tested locally
  - Production topology/network faults pending

### 16. Frontend Access
- [ ] **Frontend UAT/accessibility smoke**
  - Login flows keyboard and screen-reader basis
  - Vite builds verified, but UAT not completed

---

## Summary

**M1 v1.0 is NOT accepted or packaged.**

All work remains UNCOMMITTED on master, HEAD c0494bb; staging empty.

The strict verifier passed with all tests green, but several institutional, operational, and production-readiness items remain open before M1 v1.0 can be officially accepted and packaged.

---
*Document updated after completed verification run at 17:20 UTC on 11 December 2026*