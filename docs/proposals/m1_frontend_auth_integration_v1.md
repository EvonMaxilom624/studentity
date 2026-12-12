# M1 Frontend Auth & Identity Console — Integration Record

Date: 9 December 2026 (Asia/Shanghai). Status: **slice complete**; endpoint integration verified.

## Files created this slice

| File | Purpose |
|------|---------|
| `resources/js/auth/transport.ts` | Cookie-only Sanctum SPA transport: `M1Client` with axios (`withCredentials`, `X-XSRF-TOKEN` from encrypted cookie), one renew-and-replay on 419, no `Authorization` header, `bootstrapCsrf()` → `GET /sanctum/csrf-cookie` (expects 204), RFC 7807 `Problem` + `describeProblem` with `Retry-After` copy. |
| `resources/js/auth/api.ts` | Typed wrappers for all 18 IAM-01…IAM-05 operations. Every builder emits exactly the controller allow-list keys via `assertKeys`; CSRF travels as header only. |
| `resources/js/auth/auth-console.css` | Self-contained token palette under `.m1-console` — never collides with `resources/js/preview/preview.css :root`. |
| `resources/js/auth/AuthConsole.tsx` | 18 connected `<Panel>` primitives with local validators mirroring server rules, closed-body guards, 429 `Retry-After` countdown, secret masking (`provisioningUri`, `previewToken`), session/ staff gating, and preview→decide handoff. |
| `resources/js/studentity-m1.tsx` | Entry point mounting `AuthConsole` into `#app`, gated on `bootstrapCsrf()` + `probeRuntime()`; degrades to inert block when overlay off or origin mismatch. |
| `resources/views/studentity-m1.blade.php` | Blade template for `/synthetic/m1` route; mounts the Vite bundle. |
| `routes/web.php` | Added `/synthetic/m1` route pointing to `studentity-m1.blade.php`. |
| `vite.config.ts` | Added `'resources/js/studentity-m1.tsx'` to input array. |

## Endpoints wired (IAM-01…IAM-05)

| Panel ID | Endpoint | HTTP | Contract notes |
|----------|----------|------|----------------|
| `register` | `/api/v1/auth/registrations` | POST | `RegistrationInput` (all 9 keys). `acknowledged` must be boolean `true`; `yearLevel` integer; `classification` from frozen `CLASSIFICATIONS`; suffix `@example.invalid` enforced locally; password 10–72, no NUL. |
| `register-verify` | `/api/v1/auth/email-verifications` | POST | `{challengeId, oneTimeCode}` — code only lives in the encrypted mailbox. |
| `login` | `/api/v1/auth/sessions/password` | POST | Body keys: `identifier`, `password` (not `email`). 409 if session exists. |
| `logout` | `/api/v1/auth/sessions/current` | DELETE | Returns `{accepted: true}`. |
| `otp-start` | `/api/v1/auth/sessions/otp-challenges` | POST | Neutral 202 `{accepted: true}`; recipient throttle 429 / 30 s. |
| `otp-verify` | `/api/v1/auth/sessions/otp-verifications` | POST | `{challengeId, oneTimeCode}` → `{authenticated, mfaPending}`. |
| `reset-start` | `/api/v1/auth/password-reset-requests` | POST | `{email}` → 202 `{accepted: true}`; token only in mailbox. |
| `reset-complete` | `/api/v1/auth/password-reset-completions` | POST | `{token, newPassword}` → 200 `{accepted: true}`; logs out and invalidates session. |
| `notices` | `/api/v1/me/notice-acknowledgments` | POST | `{noticeVersion, termsVersion, acknowledged: true}` — versions ≤ 40 chars; requires student context (403 otherwise). |
| `mfa-start` | `/api/v1/me/mfa-enrollments` | POST | `{password}` → 200 `{challengeId, provisioningUri}` (secret-bearing). Needs open bootstrap permit (403), no existing credential (409). |
| `mfa-confirm` | `/api/v1/me/mfa-enrollments/{id}/confirm` | POST | `{oneTimeCode}` only (6 digits). UUID in path. |
| `mfa-verify` | `/api/v1/auth/sessions/mfa-verifications` | POST | `{oneTimeCode, challengeId?}` → session. |
| `invite` | `/api/v1/admin/coordinator-invitations` | POST | `{email, programId, permissionKeys?}` — token only in mailbox. |
| `accept` | `/api/v1/auth/coordinator-invitation-acceptances` | POST | `{token, newPassword}` — public, 409 when signed in. |
| `revoke` | `/api/v1/admin/role-grants/{id}/revoke` | POST | `{decision: 'revoke', reason, evidenceRef?}`. |
| `student` | `/api/v1/students/{id}` | GET | No query string permitted (`abort_if($r->query() !== [], 422)`). |
| `identity` | `/api/v1/students/{id}/identity-verifications` | POST | `{decision, riskTier, universityEvidenceRefs, reason?}` — `IdentityDecision` enum. |
| `preview` | `/api/v1/admin/duplicate-cases/{id}/preview` | POST | `{action, evidenceRefs, impactVersion, reason}` → `{previewToken, version, affectedCount, warnings}`. |
| `decide` | `/api/v1/admin/duplicate-cases/{id}/decisions` | POST | Transport supplement: **requires** `X-Studentity-Preview: <previewToken>` header **and** `impactVersion === String(preview.version)` in body; `command_hash` must match else 409. |

## Transport supplements honoured (from `handout_codex.md`)

1. **Cookie-only session**: the HttpOnly cookie `studentity_synthetic_m1` is the sole credential; no bearer token is constructed, stored or sent.
2. **CSRF via encrypted cookie**: the browser sees `XSRF-TOKEN` (encrypted by `PreventRequestForgery`); axios replays it as `X-XSRF-TOKEN`; `_token` is never synthesized client-side.
3. **Bootstrap CSRF**: `GET /sanctum/csrf-cookie` → 204; the session middleware emits the cookie.
4. **Single renew-and-replay**: on 419 the client re-boots the CSRF cookie once and replays the original request.
5. **Closed request bodies**: each call uses `assertKeys` to guarantee the exact allow-list; a local error surfaces before a request is wasted.
6. **RFC 7807 problem+json**: `{type,title,status,code,correlationId}`; `Retry-After` on 429 (60 s IP, 30 s recipient) parsed and used for a UI countdown.
7. **`Cache-Control: no-store`** on every synthetic response (not enforced client-side but acknowledged).
8. **RequireSyntheticRuntime**: the console probes `GET /api/v1/me` — 404 means the overlay is off or the origin is not the exact loopback `APP_URL`; the UI degrades to an inert block listing the required env flags.
9. **Encrypted mailbox**: OTP, reset tokens, and invitation tokens are written only to the encrypted synthetic mailbox in the authority DB; no runtime endpoint or artisan command reads them. The console surfaces a permanent blocker note and never invents a value.
10. **Authority catalogue pin**: `programId`/`departmentId`/`yearLevel`/`classification`/`noticeVersion`/`termsVersion` must come from the seeded `academic_catalogue` pin (`_id = config('synthetic_m1.notice_namespace','runtime')`); no read endpoint exposes any of it. The console surfaces a blocker note.
11. **Preview→decide handoff**: the opaque `previewToken` and its `version` are held only in React state, masked in the rendered JSON, and never written to storage; `decide` hard-fails locally when no preview is held.

## Verification performed

- `npx tsc --noEmit` → exit 0 (strict, noEmit, jsx: react-jsx, skipLibCheck).
- `npm run build` → exit 0 (vite 7.3.8, 98 modules, built M0 + M1 bundles).

## Two Codex blockers (escalated, not worked around)

1. **No read endpoint exposes the academic_catalogue pin or the notice versions** — the registration panel documents this and disables no fields, but the user must copy values from the seeded fixture rather than discovering them in the UI.
2. **OTPs, reset tokens and invitation tokens are written only to the encrypted synthetic mailbox in the authority database, and no runtime endpoint or artisan command reads it** — every OTP/reset/invitation panel surfaces a permanent blocker note (`MAILBOX_BLOCKER` constant) and the user must paste the value recovered through the documented test procedure (`$crypto->cipher()->open(...)`); the console never invents one.

## Constraints preserved (per AGENTS.md & owner agreement)

- Worked directly on `master` — no feature branches, no worktrees.
- Synthetic data only — no real student records, secrets or credentials.
- Preserved Codex's uncommitted backend work (`app/Infrastructure/SyntheticM1/**`, `routes/synthetic-m1.php`, `bootstrap/app.php`, `tests/Feature/SyntheticM1*` — untouched).
- No dependency installs, no commits/pushes/deploys.
- No invented institutional approval/notice values to pass tests.
- No edits to `docs/handoffs/handout_codex.md` or `docs/proposals/m1_*_status.csv` (awaiting handoff checkpoint).
- OpenAPI deviations documented here rather than silently changed.

## Next slices (pending owner decisions)

1. **FND-01 CI & release evidence**: `actions/checkout` v7.0.1 pin already satisfied at `.github/workflows/ci-strict-candidate.yml:34`; SBOM/scanner/artifact/signing/retention need owner decisions that must not be invented.
2. **Accessibility/keyboard + session-expiry/CSRF/error smoke** once the console is mounted on a real route (via `http://127.0.0.1:8000/synthetic/m1`).
3. **Read-only security/diff review** of Codex's IAM-06/07 backend work — on request only.

---

Generated by the owned scope agent (Frontend M1 Auth & Identity UI + FND-01 CI & Release Evidence) — per `docs/proposals/m1_identity_access_integration_v1.md:162` and `handout_codex.md:865`.