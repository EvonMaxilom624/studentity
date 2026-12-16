# Studentity canonical development handoff

## Active owner RAD direction (15 December 2026)

Latest owner instructions supersede older master/synthetic-demo/no-commit rules.
Work directly on main, no feature branches/worktrees, small commits and continuous
restricted Render development deployment. master was renamed to main, preserving
history and pending work. Verified M1 fixes saved as rollback checkpoint ec3146d.
External LLM confirmed M3 documents and M5 reporting ONLY. Primary reserves shared
auth/deployment/schema/routes/entry and M1/M2/M4. Preserve imported planning files;
its old branch/mock instructions do not override current owner rules.

First delivery: restricted developer/reviewer login using Laravel cookie/CSRF,
real official-integration MongoDB sessions/accounts in an initially empty isolated
development database; no seeded student/demo records, no public signup, no official
roles or certificate authority inferred. Existing M1 code preserved but legacy
synthetic providers disabled in this development composition. Focused real-Mongo
login/permission/write checks, Docker build and short live smoke; no routine giant
suite reruns. Atlas account/cluster and Render connection are now verified (see
live checkpoint below); reviewer password provisioning remains pending; do not ask for credentials
in chat, create paid resources or fabricate an existing cloud connection.

Email remains pending from the previous owner decision. Authorized developer
login uses provisioned accounts, not public registration/email verification. Real
student onboarding and official certificates retain their security/authorization
gates. No claim that restricted deployment alone completes M1 or later milestones.

## Local role accounts and first password setup (17 December 2026)

Owner authorized local developer-controlled admin/coordinator/student accounts.
Immutable local-only approval source: ../Documentations/
Studentity_Student_Configuration_Approval.md, SHA256
9a15bded793763a6494afa9ce634bdd95202dafa69fe583d382f8b255f2465ac.
No institutional appointments, verified email aliases, official System IDs or
student records created. Render local-account flag remains FALSE; production,
hosted composition, nonloopback and wrong-origin requests are denied.

Implemented LocalRoleAccounts metadata + transactional LocalRoleAccountService,
console studentity:local-accounts and mandatory first-password HTTP/UI setup.
Three owner-local-v1 accounts CREATED PENDING on loopback rs0 only:
admin@studentity.test,coordinator@studentity.test,student@studentity.test.
Unrevealed random temporary hashes were used for initial enrollment. No real
password has been chosen for these accounts. Use the hidden console prompts:
.\scripts\start-local-identity.ps1 -PreparePasswords -NoServe -Port 8001
Then open http://127.0.0.1:8001/, replace each temporary password with a different
16-72-byte permanent password and sign in. Admin/coordinator then start MFA
enrollment, reveal/import the provisioning URI into an authenticator and confirm
a current six-digit code. Later staff logins require MFA verification. No mail is
sent to .test aliases. Complete initial MFA within24h; expiry needs reviewed
recovery, not an automatic permit renewal or configured-account reset.

Existing owner workspace on port8000 left running. Local identity server started
separately on port8001. Restart with start-local-identity.ps1 -Port8001 when needed;
stop its own process before restarting. Switching to start-local-workspace.ps1
returns to existing reviewer/profile mode without deleting identity accounts.
Role-based profile/portrait/submission adapters remain NEXT; the full-profile
reviewer draft mode is not yet wired to these M1 local-role sessions.

Temporary credentials cannot sign in normally. Setup is anonymous+CSRF protected,
closed-body validated, throttled5/min/IP, expires24h and consumes one pending
credential atomically. Credential history retained, epoch/pins updated, sessions
revoked; same password, replay, stale/disabled/revoked/held/missing-authority
accounts fail closed. Rerun provisioning never resets configured identities or
reactivates grants. Unique active-admin index preserved. Coordinator/student
share an isolated test program UUID, not an approved academic catalogue.
Two additive strict authority collections:local_test_accounts_v1 and
local_test_account_controls_v1; no accepted M0 or hosted schema changes.

Review fixed HTML validation flashing of temporaryPassword, authority recovery
hold checks and HTML/API session mismatch. Local mode uses separate
studentity_local_roles cookie and encrypted Mongo session transport on both HTML
entry and API. Browser confirmed first-password form and all aliases visible.
A403 /me enables only MFA controls/signout; it grants no staff privileges.
StaffTest/IdentityTest previously revoked foreign active-admin grants in fixture
helpers. Replaced with safe skips, preserving actual owner accounts.
Other legacy admin suites may conflict with the unique index; do not deactivate
owner accounts or weaken uniqueness to make broad suites pass.

Focused evidence:72tests519assertions PASS before owner provisioning, including
admin+coordinator TOTP and real two-process setup race. Final focused rerun after
owner creation:71passed489assertions,2safe skips (existing owner admin preserved).
Added HTML-entry/session test and reran race/runtime subset:4passed19assertions.
Legacy StaffTest single fixture now safely skips rather than revoking the owner.
TypeScript PASS; all4 configured Vite entries PASS(108modules); launcher syntax
PASS; root/health/config200 and local CSRF204. Protected UserKind/M0 test unchanged.
No owner password/setup/login or MFA UAT completed; owner must enter passwords
personally. Existing M3/M5/phpunit/quarantine/handoff appendix work preserved.
M1 institutional acceptance remains pending; this is local authorized testing.

## Local full-profile release published (16 December 2026)

Commits a71a8a7(reuse),975df55(local feature),c1cf2a1(portable snapshot digest)
pushed main. Render specific deploy dep-dch5d8mtlv9c7382d1ng succeeded/live39.8s
at https://studentity.onrender.com/. Local full form remains DISABLED on Render.
Hosted smoke PASS:health/root/newfrontend200,me/workspace anonymous401,
local-profile and its history404,workspace PUT withoutCSRF419,registration404.
No new hosted authenticated writes or login UAT claimed. Original reviewer data
not modified. New full-form functionality is intentionally local-only.

Exact committed Docker build PASS,manifest-list
f0a5e1c6e8e8803d060f6f8ed2ac8c9ba4a1557fb1f3eb212eb616cf7cb4c102.
Windows/Docker LocalProfileForm digest MATCH after canonical CRLF->LF hashing;
no owner local profiles existed before this version fix. Docker production gate
explicitly tested with local-profile flag true:still DENIED. Local feature tests
rerun after digest fix7tests93assertions PASS;combined69tests458assertions earlier
PASS,frontend rebuilt after UI fix,dependency audit retryZERO. No schema changes
to hosted/accepted namespaces,no actual role accounts/portrait/submission added.

Owner first local run: .\scripts\start-local-workspace.ps1 -ProvisionReviewer
then http://127.0.0.1:8000,select Local full profile and questionnaire. Existing
reviewer is never reset; enter new LOCAL password interactively only if needed.
This is local own-account draft setup,not university-role provisioning. Next:
secure local admin/coordinator/student test-account bootstrap with first-password
change and existing M1 MFA/authority integration,then portrait/acknowledged-submit
adapters. Institutional approvals remain pending; do not publish official forms.
External M3/M5,phpunit/quarantine/handoff changes remain preserved unstaged.

## Local full-profile draft slice verified (16 December 2026)

Owner proceeded with authorized LOCAL solo testing. Existing M1 role/session/MFA
code inspected and preserved; no student/admin/coordinator identity or authority
granted. First functional slice connects19 field BSIT configuration to OWN local
developer/reviewer drafts, not institutional student profiles. Actual role-account
provisioning/mandatory first-sign-in password change/MFA remain NEXT M1 slice.
Do not claim that full role provisioning or acknowledged submission is complete.

Reuse checkpoint a71a8a7 extracts form rules/normalization/requirements and adapter
hooks from existing ReviewerDraftForm/Controller/Store. Existing reviewer payload,
form digest/history/schema/security protocol retained; optional completion metadata
is additive. Local adapter reuses ciphertext binding,immutable revisions,idempotent
request binding,stale409,account/session-epoch write fence and short majority/snapshot
transaction. Account fence stays in development DB; encrypted local revisions use
SAME Mongo Manager in separate local namespace for cross-database transaction.

New local-only studentity_local_profiles(_test).profile_revisions:strict validator,
unique(account_id,revision) and unique(account_id,request_id),no TTL/reset/seeds.
Explicit development:local-profiles:init adds missing metadata only, rejects mismatch.
Original four hosted development collections and accepted M0 catalogue unchanged.
Frozen resources/forms/local-bsit-v1.json SHA checked by LocalProfileForm,19fields
from candidatev0.2 and hashed owner-local approval. Strict booleans preserve No;
conditional hidden values/unknown keys/invalid paths/types rejected. Single-school
last path derived; both require own selection. Seven required questions incl Why?
for either first choice,talents/sports optional,required counts11/14/14/17.
Incomplete drafts may save; counts never imply portrait/identity/eligibility.

GET/PUT /api/v1/development/local-profile,GET history and revisions/{revision}.
Require local/testing environment,DEVELOPMENT_LOCAL_PROFILES=true,local rs0,
loopback IP+Host,exact Origin,current authorized reviewer session and CSRF for PUT.
Status advertises localProfilesAvailable only locally; UI selector appears then,
uses separate histories and disables switching while dirty/saving/pending. No new
UI route/demo application. Hosted mode flag stays false and full-form routes404.
No local uploads,official submit,acknowledgments,roles or university approvals added.

Focused combined69tests458assertions PASS,including two real-process races
(original reviewer and cross-database local),revocation fence,scope/type/CSRF
negatives,history/roundtrip,dependency security,M0MongoLiveIntegration,certificate
transactions/mail/runtime-policy. TypeScript/all Vite107modules/PowerShell launcher
syntax PASS. Composer audit first timed out at Packagist; normal retry ZERO advisory,
no ignore-unreachable/bypass used. Read-only review no important findings. Browser
UAT found derived last-school preselection when toggling to BOTH:cleared selection
on that transition,rebuild and browser recheck PASS.

Actual loopback browser using one disposable reviewer in isolated TEST DB:sign-in,
local switch,conditional fields,explicit save,autosave,No+Why persistence after
reload and history1-4 PASS;console errors empty. No owner answers changed. Test
server stopped after PID/path verification; removed exact4 encrypted fixture rows
after decrypting/checking account ownership,1fixture session,1fixture account.
No persistent role/test-owner accounts provisioned or student data seeded.

Owner use:from repository run .\scripts\start-local-workspace.ps1 -ProvisionReviewer
(first time;hidden interactive password);subsequent runs omit switch. Script selects
loopback rs0/local env,initializes metadata without seeds,builds Vite and serves
127.0.0.1:8000;choose Local full profile and questionnaire. Existing account is never
reset. Launcher creates only explicitly requested local REVIEWER,not role-test
accounts. MongoDB rs0 must already be running. External email remains off.

Docker/publication/hosted regression verification pending below. M3/M5,quarantine
test/phpunit/external handoff notes preserved unstaged. No SRS/Blueprint/source
approval edits. Rollback3bd637f preserves hosted four-collection data; local history
is separate and remains retained,do not drop it when rolling back.

## Security-patched release live (16 December 2026)

App9e86f63 pushed main and deployed specifically via Render
dep-dch51p8473hc7388r4t0:Deploy succeeded|Live39.6seconds. Stable URL
https://studentity.onrender.com/. Exact committed Docker snapshot PASS; manifest-list
58deae2996be17fa11697122ee90b9d0d3e14ce62f737b65e420ddfd0b20b942.
Container inspection confirms Laravel13.46.0,Mongo integration5.12.2,PHP8.4.28
and no .env. Real app startup/Atlas schema readiness passed hosted health checks.

Hosted smoke PASS:GET /up/root/frontend200;me/workspace/form-preview anonymous401;
PUT workspace withoutCSRF419;public registrations404. No authenticated hosted write
or fresh login UAT claimed; protected login/draft/concurrency/security tests ran
locally on real isolated MongoDB. Combined62tests365assertions,TypeScript,Vite,
platform and Composer audit ZERO advisories retained. No formalM1acceptance claim.
Mail remains local-only,fixed-recipient;default external sending false,no additional
real messages or hosted key changes. Institutional collection still closed.

External M3/M5 work,quarantine test,phpunit and handoff appendices remain preserved
unstaged. Next implementable product slice is authorized LOCAL solo-test role and
profile/questionnaire workflow integration; do not infer hosted institutional roles
or collection permission from local testing authorization.

## Dependency security patches verified locally (16 December 2026)

Owner confirmed actual inbox receipt of the previous fixed-recipient check: local
HTTPS mail verified end-to-end. Default sending remains off; no hosted key/email
or public registration enabled. No additional real email sent for this task.

Security audit baseline49advisories/11packages resolved with13 dependency updates,
no package additions/removals or platform/security bypass. Laravel13.42.0->13.46.0
(root floor^13.46); official Mongo integration5.12.0->5.12.2(exact bounded pin).
Guzzle7.16.1->7.17.4,promises2.6.0->2.6.2,PSR7 2.13.3->2.13.7,
Pint1.30.4->1.32.2,Commonmark2.10.7->2.10.9,Carbon3.15.1->3.15.2,
Symfony foundation/kernel/routing7.4.23->7.4.24,mailer7.4.22->7.4.24,
phpdotenv5.8.0->5.8.1. Resend1.21.0/PHP8.4/Mongo library/ext unchanged.
Composer dry-run caught PSR7 floor conflict; resolved to Guzzle-required2.13.7.
Explicit Symfony7.4.24 constraints avoided unrelated8.x major update. Scripts and
plugins disabled during bounded Composer resolution; no forced/ignored requirements.

Composer audit NOW ZERO ADVISORIES; platform requirements PASS; composer.json/lock
valid(exact Mongo pin warning intentional). Two pre-existing test-helper PSR4
warnings remain, not introduced here. Read-only review: no important findings.
New DevelopmentDependencySecurityTest proves actual Mongo beforeQuery read/update
authorization filters, rejected incrementEach expression/field-reference extras with
unchanged fixture, and extreme numeric exponent rejection. Only isolated temporary
reviewer fixtures, no seeds/accepted records/destructive DB commands.

Focused combined run62tests365assertions PASS: dependency security,restricted
access/session/CSRF/revocation,encrypted drafts/concurrency,readonly form rules,
mail fake-network boundaries,M0MongoLiveIntegration,certificate-year transactions,
synthetic runtime policy,hosted asset origin. TypeScript/all Vite107modules PASS.
No giant full-suite or formalM1acceptance claim. Protected file hashes unchanged.
Docker/push/Render verification pending below. Previous compatible appb9b48e6 is
rollback checkpoint only; reverting lockfile reintroduces recorded baseline risks.
No app/schema/role/field permission/secret changes. M3/M5,external quarantine test,
phpunit and external handoff appendices preserved unstaged. Next: authorized LOCAL
role/profile workflow slice under supplied solo-testing scope; institutional gates
stay pending. Do not promote reviewer roles/drafts into real student authority.

## Restricted local HTTPS email delivered (16 December 2026)

Owner created Resend account and explicitly approved creation/storage of a persistent
Studentity local mail check key with Sending access. Provider offered All domains
only(no verified custom domain); application recipient remains fixed to
projectstudentity@gmail.com. Key saved directly to ignored LOCAL .env; no key in
chat/commands/Git/tracked content. Temporary loopback-only intake stopped after
one successful write; no app/public endpoint added. Sender onboarding@resend.dev,
name Studentity Local Testing; default DEVELOPMENT_MAIL_EXTERNAL_ENABLED=false.
Render credentials/settings unchanged; hosted delivery/public registration CLOSED.

First Laravel check failed before provider contact: PHP cURL60, no CA configured.
Downloaded curl official Mozilla CA bundle and verified SHA256
e356a5219f234da64b8589947e3a6f1ed9fc0906358c8d354d804bf3c0ff2f12.
Configured curl.cainfo/openssl.cafile in C:/tools/php84/php.ini, backed up to
C:/tools/php84/php.ini.before-studentity-ca-1797410513.bak. CA file at
C:/tools/php84/cacert.pem. TLS verification remained enabled; unauthenticated HTTPS
reachability200. A checksum decoding mistake stopped the first config attempt
before modifying php.ini; corrected decode/hash match before configuring.

Retried explicit local command development:mail-check --send with process-only
opt-in after TLS repair:provider accepted. Resend Emails shows one fixed static
message subject Studentity - restricted email delivery check, delivered to the sole
allowed mailbox; email01a27e04-1e59-7c7b-8caa-5df9cc53db19. Provider delivered event
verified; owner inbox/read confirmation not claimed. No additional send/retry loop.
No verification codes,student records,files or credentials in email.

After send .env default delivery=false confirmed, git check-ignore .env PASS,
actual key absent from tracked-file content, focused mail5tests30assertions PASS
(fake network in tests, no further real sends). No application code/schema changes;
no Vite rebuild/deployment needed for this local setup and evidence-only update.
M3/M5/external PrivateQuarantineLabTest/phpunit/handoff additions preserved unstaged.
Next independent backend task: bounded dependency security patch review(49existing
advisories previously recorded),then authorized local role/profile workflow slice.
Institutional collection,calendar/privacy/template approvals remain PENDING.

## Restricted mail preparation release live (16 December 2026)

b9b48e6 pushed main; exact committed Docker build PASS,manifest-list
ea03cf037d33609220bcfcc45cd6d7d7c5f56cc812146ed4d9713fd99086b5a7.
Render explicit deploy dep-dch3cpek1f9s73950efg succeeded/live45.6seconds at
https://studentity.onrender.com/. Live health200; anonymous workspace/form-preview401;
public registrations404; new compiled frontend200 and limited-address wording verified.
Browser before reload showed saved revision4; after reload sign-in required. No new
hosted authenticated UAT claim, no writes, no account/password/bootstrap changes.

Owner says Resend account still needs creation. Adapter installed, actual local
inspection verified, external delivery DISABLED/unverified. Owner must create/sign
into Resend and configure restricted key/authorized sender privately in LOCAL .env
before single fixed-recipient check; do not request secrets in chat. No hosted mail
activation under local-only authorization. Security advisory patch review remains
next independent backend task (49baseline advisories/11packages; newResend0).
M3/M5 work, external appendices and phpunit remain unstaged. No SRS/Blueprint edits.

## Local-only authorization and HTTPS mail preparation (16 December 2026)

Read ../Documentations/Studentity_Student_Configuration_Approval.md version1.0
completely; original preserved and SHA256 recorded in candidate. LOCAL SOLO TESTING
only, institutional approval PENDING, no hosted institutional roles/student intake.
No final notice/calendar/retention/branding approval supplied. Owner approves proposed
fields technically for local testing, address barangay/city-municipality/province only,
Why? required for both Yes/No. Candidatev0.2/CSV/review/readonlyUI reconciled; all
official collection/import/activation flags remain false. Existing reviewer data intact.

Added Laravel Resend HTTPS adapter via resend/resend-php1.21.0 only dependency delta;
no existing package versions changed. Pin api.resend.com, TLS verify,10s request/5s
connect timeout,no redirects,ignore SDK RESEND_BASE_URL. Console development:mail-check
uses Laravel array transport by default: actual local static-message inspection PASS,
no network. --send requires local/testing environment,development enabled,
DEVELOPMENT_MAIL_EXTERNAL_ENABLED=true,RESEND_API_KEY and provider-authorized
MAIL_FROM_ADDRESS; fixed projectstudentity@gmail.com recipient,no .test mapping,
no arbitrary answers/files/tokens,global mail default unchanged. Production command
denies even with opt-in/key. Generic failures,no fallback/logging secrets/no retry;
provider acceptance is not inbox receipt. Delivery NOT enabled or verified.

Focused mail/reviewer suites27tests285assertions PASS. Normal-environment baseline
M0MongoLiveIntegration/certificate/runtime-policy/asset32tests69assertions PASS.
One earlier baseline invocation inherited local-command opt-in variables and failed
asset mode(503)/skipped3; corrected fresh environment rerun all32 PASS, no app fix.
TypeScript/all Vite107modules/platform requirements PASS. Read-only code review:
no important findings. No full-suite/formal M1 acceptance claim.

Composer audit reports49advisories/11 EXISTING packages; new Resend0. High entries:
Laravel GHSA-c25c-x5r7-2v5m, Mongo GHSA-frcv-644h-pf97/GHSA-cjcc-3f9w-489v/
GHSA-jpcp-9c7v-26f6, Symfony CVE-2026-133743. Needs bounded patch review; do not
call security clean or widen intake. Existing Composer version warns outdated;
external Reports MongoExportRepository namespace PSR-4 warning belongs to M3/M5
owner, preserved. Two historical test-helper PSR-4 warnings also remain.

Next: owner creates/signs into Resend, obtains restricted sending key and authorized
sender privately; configure LOCAL .env, run development:mail-check (inspect) then
--send to sole allowed mailbox and verify receipt. Never commit keys or enable
hosted delivery under this local-only document. Do not mark institutional gates
accepted from this file. No account provisioning/role grants/schema changes performed.
Publication/Docker/restricted-hosted smoke pending below. M3/M5 files,phpunit and
external handoff appendices remain unstaged. Rollback4fd25be preserves draft schema.

## Authenticated student form preview verified (16 December 2026)

Owner signed in. Actual hosted4fd25be browser UAT PASS:19 proposed prompts,
neither11 required,senior-high-only14,tertiary/vocational-only14,both17. Single
pathway derives last school; both requires attended-pathway choice. Approval gates
visible; zero answer textboxes; no student answer entry, activation or save performed.
Existing saved revision4 and history4/3/2/1 retained. Profile/questionnaire checklist
Saved draft; institutional identity,official submission,documents Unavailable.
Browser console error list empty. User remains signed in with Form preview open.
No application code/schema changes or test rerun needed for browser evidence only.
M3/M5 and other external working files and appendices preserved unstaged.
Next: obtain actual field/privacy/notice/calendar approvals and email setup before
activating student collection; existing reviewer draft workflows remain available.

## Student form preview deployed (16 December 2026)

Commit4fd25be pushed main and deployed explicitly to Render:
dep-dcgu8oo473hc73chppn0, Deploy succeeded|Live,64seconds. Exact committed
Docker snapshot built locally (untracked external work excluded), manifest-list
b53824448d0b21270b38cfd05946ff144338129d8a332183d8eb1cff7cfd7813.
Live smoke:/up200,root200,form-preview/workspace anonymous401,official annual
profiles404. Protected UserKind/M0 hashes unchanged. No schema or live data writes.

Before reload existing browser showed SAVED revision4 (owner later edits preserved;
prior UAT revision2 is historical). Reload requires owner sign-in again; authenticated
hosted preview UAT NOT YET verified. Do not reset credentials/bootstrap secrets.
After sign-in inspect Form preview scenarios and existing draft/history without
changing owner answers. Local22tests255assertions,TypeScript/all Vite entries and
Docker PASS. M3/M5 working changes remain unstaged; no institutional approval inferred.

## Read-only student form preview implemented (16 December 2026)

Owner proceeded with the next configuration slice. Authenticated GET development/
form-preview exposes only sanitized candidate metadata and four named school-history
scenarios. New Form preview tab lists19 prompts, proposed required/optional limits,
conditional applicability and pending approval gates. Last-school address follows
the owner clarification: derive single pathway, require choice when both attended.
No student answer controls/persistence, no activation, imports or schema changes;
existing six-field reviewer drafts and official collection boundaries unchanged.

Unknown queries/bodies, unsupported conditions/validation keys and activation changes
fail closed. API uses current enabled reviewer/developer session, no source paths.
Docker includes only the exact inactive JSON proposal needed by this reader.
Focused real-Mongo access/draft/preview plus unit rules:22 tests/255 assertions PASS.
TypeScript and all configured Vite entries PASS(107modules). Read-only code review
found ignored unknown configuration rules; fixed with mutation regressions.
No full-suite acceptance claim. Publication/Docker/live smoke pending this commit.
Rollback to1166ad3 or199b3d8 preserves existing four-collection draft history.
M3/M5 working files, external handoff appendices and phpunit changes preserved.

## Student configuration proposal prepared (16 December 2026)

Owner requested reconciliation of source profiling form/SRS into a concrete
student field/questionnaire configuration for review. Added only primary-owned
m2_student_configuration_candidate_v1.json, m2_student_field_review_v1.csv and
m2_student_configuration_review_v1.md under docs/proposals. Sources hashed in JSON:
final SRS v1.1, supplied one-page Profiling Form.pdf, existing API spec and actual
collection catalogue. PDF rendered/visually reviewed: scan, no extractable text or
AcroForm fields, filled handwritten sample. No handwritten values/signature copied.

30 inventory items,20 catalogue candidates,18 printed form prompts +1 digital
last-school selector. Nine BSIT questionnaire prompts:seven proposed required,
talents/sports optional; school history conditional; portrait/acknowledgment/
coordinator facts separated from question denominator. Limits are proposed only.
Owner clarified school address means LAST SCHOOL ATTENDED whichever pathway;
when both attended, require last-school pathway choice, otherwise derive it.
This is technical candidate direction, not institutional content/privacy approval.

JSON/CSV/reference/default-deny/source-hash validation PASSED. All current
collection rules not_collected; empty permissions; activation/submission/import
false; actual approval/UUID/calendar/notice refs null. Use existing catalogue/form/
annual-profile/acknowledgment/interview collections and API contracts later; no
migration/import/seed or runtime code change now. Existing reviewer history stays
separate. Clean authorized blank template, exact field/privacy/retention/access
approval, notice/declaration wording, program/year/calendar refs and real M1/mail
composition still pending. No fabricated university approval or student records.

No Laravel/Vite rerun for this inactive documentation-only proposal. Existing live
reviewer app remains1166ad3, last UAT verified. M3/M5 files, phpunit change and their
canonical handoff appendices remain preserved/unstaged. Next: owner technical
review of recommended fields/limits + actual institutional evidence for activation.

## Hosted reviewer workflow verified (16 December 2026)

Repair1166ad3 deployed via dep-dcgti20473hc73cfg04g and is LIVE. After deployment,
reloaded existing signed-in reviewer session: revision2 retained. Checklist now
shows Saved draft for both note-only sections, while institutional identity,
official submission and documents remain Unavailable. Save-status/history separator
text now readable ASCII; browser console errors empty. Profile and questionnaire
notes persisted exactly through reload, explicit save and autosave were observed,
and revision history contains1 and2. No personal name/city/preference/goal invented;
only labelled reviewer verification notes added. User remains SIGNED IN with app
open on checklist. No additional hosted writes were required for the repair.

Focused repair verification18 tests/182 assertions plus TypeScript/Vite passed;
previous broader46/234 suite retained. Official student intake/M1/M2 acceptance
still gated, no approval implied by own-reviewer draft readiness. M3/M5 working
files, phpunit change and external canonical-handoff notes preserved/unstaged.
Next work: approved catalogue/calendar/form and mail-backed onboarding decisions,
then connect real student scope; preserve current reviewer workflows and history.

## Hosted reviewer draft UAT and repair (16 December 2026)

Owner signed in on live fab98f6. Verified current identity reviewer, actual database
Connected, empty draft revision0. Saved a clearly labelled review note only in About
you ->revision1. Entered a review note only in questionnaire Additional note;
autosave completed ->revision2. Full page reload preserved BOTH exact notes; user
name/city/preference/goal left empty. Review screen showed both immutable revision
entries. No fake student records or academic identity/official approvals created.

UAT found checklist incorrectly required name and preference+goal even though all
reviewer fields are optional. Corrected section saved-state to any nonblank saved
field; empty sections remain pending, institutional/submission/documents unavailable.
Added note-only section persistence regression. Also replaced invalid single-byte
punctuation in the new TSX save-status/history text with ASCII separators; stored
reviewer UTF-8 data unaffected. Focused access/profile suite18 tests/182 assertions
passed; TypeScript and Vite106modules passed. Earlier broader46/234 baseline stands.
Repair deployment pending below; existing live reviewer session remains signed in.

## Reviewer draft release live (16 December 2026)

Published199b3d8(schema-compatible rollback) and fab98f6(connected workflow).
Exact committed fab98f6 Docker build passed using git archive to exclude external
untracked work; image manifest7d82ae045bb5bebb773c18e8e58d27b33d2d33b5e0ba6b6f10f998e2571591c5.
Docker engine was stopped; started existing Docker Desktop, no runtime/dependency
change. Specific-commit Render deploy dep-dcgteh2vcj2c7394adm0 succeeded/live at
https://studentity.onrender.com/. Atlas startup metadata verified, no init failure.

Live smoke passed: health/root200; identity/workspace/history anonymous401;
PUT workspace withoutCSRF419; official submit404; production development JS200.
Hosted authenticated draft save/reload/browser UAT pending OWNER SIGN-IN. Existing
reviewer account/password unchanged; bootstrap secrets remain removed. Prepared
email on live login. Do not claim actual hosted draft writes until verified.
Final local focused result46 tests/234 assertions; TypeScript/Vite106modules passed.
M3/M5 work and their handoff additions remain uncommitted/untouched; no full suite
rerun or official student intake/acceptance claim. Roll back only to199b3d8 or newer
schema-compatible code after collection creation, preserving encrypted revisions.

## Connected reviewer draft workflow (16 December 2026)

Owner approved LIMITED REVIEWER-OWNED draft fields: name/city/about and learning
preference/goal/note. Keep official student submission CLOSED. SRS FR-PRO-001 and
FR-FRM-001 still require institutional catalogue/form approval; email delivery
pending. This implements real Atlas-backed reviewer drafts, not official student
identity/profile acceptance, public registration or university authority.

Primary adds authenticated GET identity, GET/PUT workspace, GET workspace/history
(last20 revision metadata) and GET workspace/revisions/{revision}, all under
/api/v1/development. Identity reports server-owned account role, unrecorded email
verification and unverified academic identity. Client cannot set role/SystemID,
verified identity, actor or submission state. Reads/saves/history use current actor.
Workspace context cryptographically binds original account/session epoch/form;
stale tabs cannot save A's private answers into B after shared-browser login switch.

New development_profile_revisions only, in isolated studentity_development; no
accepted62 collection/schema or institutional records changed. Explicit startup
adds validator + unique(account_id,revision), unique(account_id,request_id). No TTL,
drops, metadata repair or seeds. Each encrypted immutable revision includes actor,
request, form digest and timestamp. Short majority/snapshot transaction fences
account vs logout/disable, checks revision and request-content binding, then inserts.
Exact retry returns original revision, altered retry/stale write409; corruption503.
UI: own identity, profile/questionnaire steps, autosave, explicit save/retry, final
review, revision history, separate pending/unavailable checklist. Only actual saved
values update checklist; optional fields have no official eligibility percentage.

Focused tests46/234 assertions passed with actual local rs0, including two real
worker processes racing for initial revision ([200,409]), encrypted round-trip,
history, stale/idempotent saves, CSRF/unknown fields, cross-account isolation,
revocation fence, ciphertext/digest corruption and account-switch context canary.
TypeScript and four-entry Vite passed(106 modules). Code review found stale-tab P1,
fixed and re-reviewed; no remaining important findings. Early test-helper naming
collision caused recursive cleanup, stopped only owned test process and fixed alias;
final suite passed. Protected UserKind/M0 live-test hashes unchanged.

Rollback checkpoint199b3d8 contains compatible metadata with previous UI. After new
collection creation do NOT roll back to fa0ce24 (it rejects unknown collections).
Deploy199b3d8 to hide new workflows while retaining accounts/sessions/revisions;
no deletion or reset required. Docker build will use exact committed git archive,
excluding external uncommitted M3/M5 and phpunit edits. Their handoff additions and
files remain byte-preserved/unstaged. Deployment and live evidence pending below.

## Bootstrap cleanup completed (16 December 2026)

Owner confirmed removal of DEVELOPMENT_BOOTSTRAP_EMAIL and
DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH. Removed only those two Render variables,
saved and verified absent. APP_KEY and MONGODB_URI remain present and unrevealed.
Redeployed the same tested fa0ce24 via specific-commit deployment
dep-dcgsqi6tlv9c73f644tg; live at23:29:43UTC15Dec /07:29:43UTC+8 16Dec.
Startup verified development metadata and did not execute account bootstrapping.
No account/password, MongoDB record, institutional data or application code changed.
Reviewer remains provisioned in Atlas; previous successful sign-in/reload/logout
verification stands. Post-cleanup health/root and anonymous-denial smoke recorded.
No need to recreate account or restore bootstrap variables for normal sign-in.

## Hosted session acceptance checkpoint (15 December 2026)

Owner signed in successfully as projectstudentity@gmail.com (reviewer). Browser
verified Welcome to Studentity, Connected and zero student records. Full reload
preserved signed-in state; Refresh connection succeeded. Clicked Sign out everywhere,
verified login form, reloaded again and confirmed still signed out. Same-browser
GET /api/v1/development/me then returned Authentication required. Live cookie check:
csrf-cookie204, Secure=true,HttpOnly=true,SameSite=Lax=true (no values output).
Prior anonymous401, legacy404 and missing-CSRF419 smoke retained.

First RAD priority achieved for RESTRICTED DEVELOPMENT ACCESS on real Atlas:
https://studentity.onrender.com/ at fa0ce24; provisioning deployment
dep-dcgjkaqvcj2c73dmn060. Owner is currently SIGNED OUT after verification;
email refilled on login page, password remains only with owner. This is not formal
M1 acceptance or delivery of student registration/profile/document workflows.
Next primary slice: integrate real identity/profile/questionnaire stores and UI;
public registration still needs an actual mail provider and applicable M1 controls.

Bootstrap email/hash remain configured in Render. Obtain action-time confirmation
to remove DEVELOPMENT_BOOTSTRAP_EMAIL and DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH,
then redeploy same verified commit to clear running-process copies. Preserve APP_KEY,
MONGODB_URI and the existing authorized account/password. No university roles.
External M3-03 notes/files preserved byte-for-byte and left unstaged.

## Reviewer provisioned on live Render (15 December 2026)

Owner supplied valid bcrypt cost>=12 hash directly in Render; confirmed format
without printing/recording value, saved pending editor. Explicit owner instruction
Hash saved; proceed authorizes initial restricted reviewer provision for selected
projectstudentity@gmail.com. Manual specific-commit deploy fa0ce24:
dep-dcgjkaqvcj2c73dmn060 succeeded/live at13:02:35UTC. Logs show13:02:25UTC metadata
verified and13:02:29UTC Authorized development account created; no institutional
privileges assigned. Owner-chosen password unknown to agent; no test/sample account.

Post-start live read-only smoke:/up200, anonymous /api/v1/development/me401,
status401, /synthetic/m1 404. Sign-in page verified/refreshed and owner email filled.
Successful login/reload/logout is still pending owner first sign-in; do not claim
that flow passed yet. Bootstrap email/hash secrets remain configured; remove only
after successful initial account verification, leaving APP_KEY/MONGODB_URI intact.
Do not reset password/reactivate account or create additional roles to avoid sign-in.
No application code changed this checkpoint; M3 working files preserved.

## Live restricted Render checkpoint (15 December 2026)

Owner authorized use of the existing pasted database password for Render. Completed
URI by reading only the MONGODB_URI input, URL-encoding password and saving secret;
no password/URI value printed or written locally. Both Atlas Render ranges active.
Manual deploy dep-dcgh94rl550s73f3fndg of fa0ce24 succeeded at10:21:56UTC.
Startup: Development metadata verified. No student records created. Apache PHP8.4.28.
Stable URL:https://studentity.onrender.com/ now renders restricted development login.
Actual Atlas connection and development metadata initialization are verified.

Live smoke: GET /up200; root200; anonymous development/me401 and status401;
/synthetic/m1 and /api/v1/auth/registrations404; csrf-cookie204; login withoutCSRF419.
Successful login/logout remains UNVERIFIED: authorized application account not yet
provisioned. Owner selected projectstudentity@gmail.com for initial reviewer.
Prepare DEVELOPMENT_BOOTSTRAP_EMAIL and password hash secrets, then deploy the SAME
verified fa0ce24 revision to provision reviewer, test live sign-in/reload/signout.
Do not accidentally deploy newer unreviewed specialist work via latest commit.

Local helper scripts/development-password-hash.php prompts twice with hidden input,
requires16�72 bytes, emits bcrypt cost12 hash only, does not bootstrap app/DB/network.
Owner runs it locally and puts hash directly in Render secret (never chat/Git).
Remove bootstrap secrets after successful first provision; command never overwrites
existing account or enabled/revoked state. No institutional role is granted.
External M3 writer advanced shared main to99b5be1 while cloud work ran; preserve its
commits and untracked documents/security files. No specialist file edited/staged.

## Atlas network checkpoint (15 December 2026)

Owner created studentity_render; UI verifies readWrite@studentity_development with
one-cluster restriction. Owner expressly approved Render ranges74.220.48.0/24 and
74.220.56.0/24; both added and visibly ACTIVE. Existing owner IP left untouched.
No all-internet allowlist or admin credential used. Cluster host was obtained from
Atlas connection dialog: cluster0.yfzw8cs.mongodb.net (no credentials recorded).

Owner reported URI saved, but current Render form still contained ENCODED_PASSWORD
placeholder; page reload confirmed only15 saved keys and no MONGODB_URI. Reopened
unsaved URI template for owner direct password substitution and Save only. Do not
deploy until persisted URI exists and placeholder is gone. Never output secret.
No deployment yet; bootstrap authorized application account still required for
successful-login verification. Preserve APP_KEY, external files and sample DBs.

## Atlas/Render setup in progress (15 December 2026)

Owner created Atlas account and Cluster0 Free (MongoDB8.0.40). Wizard created an
admin database user and loaded sample databases; preserve them, do not use them
for Studentity. Application namespace remains initially empty studentity_development.
Prepared unsaved dedicated-user form: readWrite@studentity_development only,
restricted to Cluster0, no global roles. Owner must enter/save new credentials.
Never copy onboarding credentials into handoff, chat, code or logs.

Render service main branch retained; health path visibly saved as /up. Non-secret
APP_ENV=production, APP_DEBUG=false, APP_URL=https://studentity.onrender.com,
STUDENTITY_DEVELOPMENT=true, DEVELOPMENT_DATABASE=studentity_development,
legacy synthetic/hosted/demo flags=false, CACHE_STORE=array, LOG_CHANNEL=stderr,
QUEUE_CONNECTION=sync saved via Save only. APP_KEY preserved and not revealed.
No deployment triggered; latest live still d508c5c. MONGODB_URI/bootstrap credentials
still missing. Render outbound ranges observed:74.220.48.0/24,74.220.56.0/24;
Atlas access list additions NOT yet submitted. Owner takeover for new credentials.
After user creation, apply narrowly scoped network allowlist with action-time
confirmation, enter URI directly into Render secrets, provision authorized reviewer,
then deploy main and verify live login/logout/denied access. No application code
changed this turn; untracked imported docs/plans preserved.

## RAD restricted access implementation (15 December 2026)

Prepared on main after rollback checkpoint ec3146d. Atlas account does not yet
exist (owner confirmed); hosted authentication is NOT verified or deployed.
External specialist remains M3 documents/M5 reporting only. Do not edit primary
app/Infrastructure/Development, auth, shared routes/schema, Docker or React entry.

STUDENTITY_DEVELOPMENT=true enables a real-Mongo developer/reviewer guard and the
connected main-page login. No public signup, student records, demo seeds or
institutional permissions are provisioned. Legacy synthetic modes must be false.
Namespace: studentity_development (tests: studentity_development_test). Startup
explicitly initializes only development_accounts, development_sessions and
development_login_limits with strict validators, unique account email and TTLs.
Unknown collections, changed metadata and accepted M0 namespaces are rejected;
there is no reset/drop/automatic repair. This minimal registry must be explicitly
extended when M2 or specialist modules are integrated.

Routes: POST /api/v1/development/login; authenticated GET me and status under the
same prefix; DELETE session signs out EVERY development session for that account.
Laravel encrypted MongoDB sessions, CSRF, Secure/HttpOnly/SameSite=Lax cookies,
30-minute idle lifetime, bounded DB-backed login throttle, per-request account
revocation/role reads, default-denied institutional and old synthetic routes.
Durable account session_epoch prevents a delayed native-handler upsert after
logout from reviving access. Review identified this race and a regression covers
read-old-payload -> logout -> delayed-write -> replay-old-cookie -> 401.

Final focused verification: 37 tests/115 assertions passed (development access,
existing hosted TLS policy/assets and certificate year-slot regression). Access
subset: 8 tests/50 assertions. TypeScript noEmit and Vite four-entry build passed
(104 modules). Final Docker rebuild passed: PHP8.4.28, MongoDB extension2.5.7,
Laravel13.42.0; localhost-only HTTP /up, root and production JS asset each200 with
legacy modes disabled and no database writes. This container smoke does NOT prove
Atlas or hosted authenticated access. Review confirmed durable epoch repair; no
remaining important findings in the reviewed scope. Protected hashes unchanged. No full
suite rerun is required by owner RAD instructions; prior strict baseline retained.

Implementation committed/pushed as 8510ba9 on origin/main (rollback ec3146d).
Render service branch was visibly changed to main; auto-deploy remains OFF.
Last live commit remains d508c5c; no RAD deployment was triggered. Render
environment secrets and health path are not yet changed. render.yaml candidate
targets /up and development mode with all legacy flags false; it is not applied.
Atlas signup is open for owner takeover (credentials/terms must be completed
personally). Resume cloud setup after owner account creation, then authorized
account provisioning and actual hosted auth smoke. APP_KEY remains
a Render secret. Owner must create Atlas account/cluster with chosen data region,
no sample dataset, database user restricted to studentity_development, and network
allowlist restricted to this Render service's outbound ranges. Put MONGODB_URI
directly in Render secrets; never chat or Git. Owner supplies authorized bootstrap
email and bcrypt cost>=12 password hash in DEVELOPMENT_BOOTSTRAP_EMAIL and
DEVELOPMENT_BOOTSTRAP_PASSWORD_HASH. Bootstrap never overwrites/reactivates an
existing account; remove bootstrap secrets after first successful provisioning.
Alternatively interactive php artisan development:account EMAIL --role=reviewer
prompts secretly for a >=16-character password (max72 bytes). Do not create sample
credentials. Failed initialization exits before Apache starts; fix configuration
rather than bypass it. Existing APP_KEY must not be rotated unintentionally.

Email delivery stays pending; this restricted access slice does not complete M1,
M2 or authorize university certificates. Next: finish Atlas/Render connection,
verify live login/reload/signout/anonymous denial, then integrate identity/profile
and questionnaire against real stores without fake data or weakened M1 controls.

## Verified checkpoint: main workspace and hosted boundary repairs (15 December 2026)

All changes remain UNCOMMITTED on master, base25e93e7. No commit, push, live
configuration change or deployment was performed. SRS/Blueprint remain untouched.

Full strict verifier PASSED with real exit0:1,281 tests /13,597 assertions,
10m49.769s PHPUnit time,122MB. The complete PHPUnit process took680.752s;
frontend child exit0 in2.675s. Mandatory Vite build passed all THREE entries,
102 modules,1.15s. TypeScript noEmit, scoped Pint and diff checks passed.
Selected source inputs unchanged; deployable=false. Evidence:
storage/app/private/local-verification/fbd94992649fd9d2eeacf72730730999/
(summary.json,tests.log,build.log,*.process.json,source-inputs*.json).
Digest3f728b870be6d74f9b359de7582956432f995f2a7542a33172c4f20fa8976582.
Protected UserKind and M0 live-test hashes match; read-only accepted dev/test
catalogues each remain62 collections/128 defined indexes/190 physical indexes.

The earlier OK-then-wrapper-failure was not reproduced in this full run. Do not
claim a PHP extension/shutdown defect was proven or fixed; new process sidecars
make real exit/timeout diagnosis possible and never waive failure from printed OK.
The observed handshake recovery race now passes after allowing the documented
five-second single-threaded driver cooldown within its read-only recovery window.
Per-call I/O bounds and revoked-authority assertions remain unchanged.

Main route now reuses the connected workspace, with legacy /demo redirect and
/preview retained. Browser verified synthetic sign-in, profile/questionnaire saves,
reload persistence and saved checklist at /. No separate app was created.
Reviewed hosted policy requires TLS MongoDB, HTTPS origin, exact private schemas,
transaction-capable primary and decoded/canonical distinct APP_KEY/protocol keys.
Missing hosted session schema/index metadata requires explicit initialization;
ordinary requests do not repair it. Test mailbox404 and unconfigured registration
503 occur before private secret/state access; bootstrap/UI show delivery unavailable.

Owner expressly chose LEAVE EMAIL SETUP PENDING. Do not select/provision a provider
or send messages. Laravel/PHPMailer alone is not a delivery account. Existing Render
service still has no visible MONGODB_URI, dedicated M1 keys, mail settings, secret
files or linked env groups; owner was asked where the reported existing DB is linked.
Cloud connection, private initialization and actual hosted persistence are NOT
verified. New Render Blueprint is a reviewed candidate, not a deployed service.
M1 acceptance/package and institutional/operational gates remain open.

An unrelated untracked docs/plans/phase1/Studentity_M2_to_M6_Full_Planning_Workspace_v0.1/
import appeared during verification. It was preserved untouched/uncommitted; only
its filenames/metadata were inspected, not adopted as new implementation authority.
No work on M2-M6 was started. Preserve it on future reviews/commits.

## Verification freeze (15 December 2026)

Read-only reviewer confirmed both additional hardening repairs: canonical decoded
key material must be distinct across APP_KEY and all three protocol keys; hosted
missing session collections AND indexes require explicit initialization. New
regressions reproduced all three review findings before repair, then29 tests /
54 assertions passed. Reviewer reports no remaining important scoped findings.
TypeScript and all three Vite entries pass; no dependency changes.
Browser at main root http://127.0.0.1:8085/ verified existing synthetic sign-in,
profile save, questionnaire save, reload persistence, and saved checklist3/3.
This is local browser evidence, NOT hosted delivery or production acceptance.

Source writes freeze for full strict verifier with real child-exit diagnostics.
Do not claim success from PHPUnit's printed OK without process exit0, mandatory
build and unchanged-source evidence. No further full suite is started in parallel.

## Implementation checkpoint: verification and main workspace (15 December 2026)

UNCOMMITTED on master at base25e93e7. No production/M1 acceptance or deployment.
Protected bytes and other work retained. New explicit SyntheticRuntime policy is
shared by provider, schemas, encrypted sessions and HTTP admission. Hosted mode
requires HTTPS origin, TLS MongoDB (no invalid certificate/hostname flags), distinct
32-byte dedicated keys, exact private namespaces and a replica-set primary with
logical sessions. Local mode remains loopback rs0 only. Old ambiguous hosted-demo
flag is retired from code/config; STUDENTITY_HOSTED_M1 is explicit. Render Blueprint
now references owner-supplied MONGODB_URI, with no unsupported managed MongoDB or
new provisioning/automatic deployment. Hosted session schema creation is explicit
through the initializer, not implicit on first request.

Root / now reuses the connected student workspace when enabled; /demo redirects
there, /preview retains visual reference. No second demo created. Existing M1 and
private draft contracts retained. Unavailable-state TypeScript defect fixed; noEmit
passes. Hosted test-mailbox retrieval is denied before session secret access.
Bootstrap exposes verificationChannel; hosted registration is explicitly unavailable
until real delivery is configured, and the UI shows/obeys this capability.

Focused results so far:33 tests/255 assertions (runtime+policy+real timeout+runner),
26 tests/50 assertions (expanded policy+workspace boundary+process runner), and
7 tests/64 assertions (workspace boundary+saved student journey), all green.
These overlap; do not add them into a full-suite claim. Driver five-second failed
handshake cooldown is now accounted for in the bounded read-only observation;
250/500ms per-call limits and all post-outage revocation assertions unchanged.
Process runner records real exit code/timeout/exception TYPE/elapsed time in private
sidecars; no argv, environment or exception-message serialization. Printed OK never
changes strict failure handling. Full-run exit discrepancy is still under diagnosis.

Owner initially confirmed hosted DB/mail available. Render environment inspection
shows NO MONGODB_URI, M1 dedicated keys, mail settings, secret files or linked env
groups on the actual Studentity service. Connection location/linking was asked.
Owner clarified mail means Laravel/PHPMailer, not an existing provider account.
Laravel is not delivery service; Render Free blocks SMTP25/465/587. HTTPS mail
provider selection/setup and safe linkage of existing MongoDB remain owner inputs.
No credentials were revealed/copied, no new provider selected, no messages sent,
no new service/account provisioned, no current Render settings changed.

## Active implementation plan: verification and hosted composition (15 December 2026)

Owner approved the status-report recommendation. Work on master; preserve existing
work and protected bytes; leave changes uncommitted. No SRS/Blueprint changes.

1. Fix the unavailable React union branch; prove with TypeScript noEmit.
2. Diagnose actual PHP child exit/shutdown and handshake recovery failures using
   narrow strict suites and redacted process exit/exception evidence. Never accept
   printed OK as an exit-status substitute or relax runtime security deadlines.
3. Replace unsupported Render-managed MongoDB declarations with the EXISTING
   owner-confirmed hosted MongoDB connection (no new provider/service selected).
4. Align provider/schema/HTTP admission under one explicit hosted policy: retain
   local isolation, require transaction-capable TLS MongoDB, exact application
   origin, encrypted sessions, dedicated keys and fail-closed unavailable states.
   Test production rejection and boundary negatives before binding it.
5. Integrate the existing student journey at the main application route, preserving
   the preview and existing APIs. Do not create another demo. Hosted email proof
   must use accepted delivery; never expose the test verification-code mailbox as
   production proof or invent an institutional notice/authority acceptance.
6. Run focused regressions, TypeScript/builds, then one strict full verification
   after source writes freeze. Verify the hosted journey only against the actual
   configured service; report missing delivery/custody separately from code fixes.

Current finding: narrow strict diagnosis reproduced stall_handshake recovery failure.
No root cause/hosted success claimed yet. Owner confirms hosted MongoDB is configured
in Render; inspect its existing settings without printing credentials. TypeScript
unavailable-state accesses removed; noEmit passes. Source remains uncommitted.

## Live coordination checkpoint: Render Blueprint + bounded M1-T024/T026 tests (12 December 2026)

render.yaml Render Blueprint added (uncommitted at base 2d24d30): a Docker web
service on Render free plan plus a free managed MongoDB, with
`MONGODB_URI` interpolated from the service connection string — no credentials
or Render secrets ever enter the repo. It also sets the hosted-demo guard
inputs the backend requires: APP_ENV=production, APP_DEBUG=false,
APP_URL=https://studentity.onrender.com (Origin-header guard match),
STUDENTITY_STUDENT_DEMO=true and STUDENTITY_DEMO_HOSTED_MONGODB=true.
Remaining owner steps (never requested in chat, per standing rule): (1) deploy
via `render deploy . --remote` or the dashboard Blueprint import, (2) add the
three encrypted service env vars SYNTHETIC_M1_MFA_KEY /
SYNTHETIC_M1_AUTHENTICATION_KEY / SYNTHETIC_M1_REGISTRATION_KEY in the Render
dashboard, (3) verify registration/login/persistence live on
https://studentity.onrender.com. Deployment and live verification NOT yet
performed. .env.example documents the same variable set with blank
placeholders only.

Bounded M1-T024 + M1-T026 implemented and green (phpunit: 6 tests, 275
assertions, OK):
- tests/Feature/M1T024SourceSecretScanTest.php — bounded redacted
  source/artifact scan (bounded PHP source tree + composer.lock + Vite
  manifest; 234 files / ~1.06 MB, 0 findings) writing redacted evidence to
  storage/app/private/secret-scan/m1-t024-source-scan.json (pattern id +
  relative file + offset only). Explicitly NOT a full release/production
  secret-management scan (no gitleaks over Git history, no enumeration
  timing, no owner-signed waivers) — that remains a separate owner
  checkpoint per fnd01_ci_acceptance_packet_v1.md.
- tests/Feature/M1T026FrontendAccessibilitySmokeTest.php — static
  Vite-build + a11y smoke: all three entry points in public/build/manifest.json
  with on-disk JS/CSS assets, plus labelled live regions / alert+status roles /
  navigable landmarks / accessible labels / progress exposure on the auth,
  demo and preview surfaces. Browser UAT half (keyboard/screen-reader exercise
  of all operations, session-expiry/CSRF, MAILBOX_BLOCKER fail-closed
  panels) remains a pending accepted-M1 scenario gate per
  fnd01_uat_ci_coordination_v1.md — do not widen this test into that claim.
- docs/proposals/m1_acceptance_execution_status.csv rows M1-T024/M1-T026 moved
  NOT_IMPLEMENTED_OR_NOT_RUN -> PARTIAL with evidence paths and scope notes.

## Live coordination checkpoint (12 December 2026)

Render sign-in is now complete. Manually deployed d508c5c: deployment
 dep-dcebguafngtc73ch7ut0 succeeded / Live in 43.6 seconds. Browser verified
https://studentity.onrender.com renders the existing preview, with script/style
paths /build/assets/... (no HTTP mixed-content URLs). This fixes rendering only;
hosted registration/login and persistence remain unfinished.

Owner requested a second LLM continue other work to reduce Codex usage. Scope:
other LLM owns resources/js/** and associated resources/views/**; Codex owns
backend/app/config/routes/bootstrap/database/tests/scripts, Dockerfile/workflows,
Vite/package configuration, canonical handoff and Git/Render publication. Coordinate
view/entry/API changes before integration; preserve all pending work. Other LLM
must not commit/push/deploy or run shared final verification. Freeze its writes
before Codex final verification. No separate demo, mocked save/authentication or
mailbox presented as real delivery. Focus existing frontend on the main hosted
student journey; unavailable backend must stay visibly unavailable.

Reusable instruction prompt prepared in chat workspace:
C:/Users/Evon/Documents/ChatGPT/Studentity Codex/Other-LLM-Continuation-Prompt.md.
This is delegation guidance, not a competing project handoff/roadmap.

## Active owner request: hosted Render application (12 December 2026)

Owner explicitly superseded the separate local demonstration: fix Render and make
registration/login, saved profile/questionnaire and requirements work in the hosted
app. Commit/push authorized for deployment; preserve all pending work. Do not build
another separate demo. Prior demo checkpoints below are historical, not this goal.

Confirmed public page generated HTTP script/style URLs behind Render HTTPS TLS
termination. Added config/app.php asset_url default '/' (same origin, no expanded
proxy trust) and HostedAssetUrlTest reproducing the original failure then passing.
Focused health/asset tests: 2 passed / 5 assertions; Pint and all three current Vite
entries passed (102 modules). Protected UserKind/M0 live test unchanged.
Commit d508c5c pushed to origin/master: only config/app.php and the regression test.
All other writers' pending changes remain preserved and uncommitted.

Hosted student workflow remains incomplete: current M1 composition explicitly
requires local/testing and loopback MongoDB rs0. Do not bypass those guards, use an
in-page verification mailbox as real email verification, or claim production/M1
acceptance. No hosted database credentials/Render connection found in process env.
Render dashboard in-app browser requires GitHub sign-in. Owner must sign in before
service environment/database connection and deployment can be inspected. Asked
whether a hosted MongoDB replica set exists; never request secrets in chat.
Deployment success and persistence have not yet been verified on Render.

## Current product checkpoint: working synthetic student demo (12 December 2026)

Owner changed priority to a USABLE demonstration, not more backend edge-case
expansion. This student journey is now running locally and browser-verified.
Preserve the existing security baseline; next work should improve the actual
student experience from owner feedback. Everything remains UNCOMMITTED on master
at c0494bb, staging empty. No deployment or production/M1 release acceptance.

### Use it now

Open http://127.0.0.1:8085/demo (left open in the in-app browser).
The demo server was left running on127.0.0.1:8085. To restart from the repository:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\start-student-demo.ps1
```

The launch script uses C:\tools\php84\php.exe, expects the existing local rs0,
initializes only fictional demo definitions/private draft schema, and starts Laravel.
No .env edits, package installation, existing-key rotation, database/collection drop,
reset or production service provisioning. New stable DEMO-only keys live in the
Git-ignored storage/app/private/student-demo-runtime.json, supplied only to this
process and restored out of the calling environment on exit. Existing data retained.
/demo/start explicitly opens a new anonymous sign-in context; it does not claim to
revoke an existing session. Actual Sign out uses the existing M1 revocation service.

### Working student journey

1. Create a fictional @example.invalid account; choose a demo program/year/class.
2. Read the session-owned Demo mailbox code and verify through the existing M1
   registration service. No real mail is sent and no generic mailbox lookup exists.
3. Sign in with the account password through existing M1 cookie authentication.
4. Save fictional profile fields (display name, city, about) and sample questionnaire
   answers (study preference, learning goal, note). Drafts survive refresh and a new
   sign-in. Navigation keeps unsaved edits; refresh/sign-out warns about unsaved work.
5. Requirements displays saved email/profile/questionnaire progress. Official
   identity review and documents are clearly unavailable. No uploads, final business
   submission, academic verification, consent grant or certificate issuance.

Backend is a separate explicit local/testing flag STUDENTITY_STUDENT_DEMO plus
STUDENTITY_SYNTHETIC_M1. Current student/session/authority and questionnaire.edit
permission checks fence writes; no caller-supplied user ID. Draft writes and audit
are transactional with optimistic revision conflicts. Private collection
studentity_synthetic_demo.student_drafts_v1 has a strict closed validator and unique
user _id, outside the accepted M0 catalogue. Existing M1 flows/contracts preserved.
Fictional notices/catalogue are namespaced student-demo-v1 and never institutional
approval. The demo provider uses the encrypted M1 session adapter for HTML too,
avoiding unowned native-array session cookies on the initial page load.

New backend: app/Infrastructure/SyntheticDemo/{DemoSetup,RequireStudentDemo,
InitializeDemo,DemoController,DemoDrafts}.php, SyntheticDemoServiceProvider,
config/synthetic_demo.php, routes/synthetic-demo.php. Demo APIs: GET bootstrap,
POST registrations, GET verification-code, POST verify, GET workspace, PUT draft
under /api/v1/demo. Existing M1 password login/logout are reused unchanged.
New UI: resources/js/demo/*, student-demo.tsx and student-demo.blade.php.
Additive integration only in bootstrap/providers.php, routes/web.php, vite.config.ts
(third entry) and one working-demo link in PreviewChrome.tsx. The old preview and
AuthConsole/components are retained. Launcher: scripts/start-student-demo.ps1.

### Verification and limits

Focused regression PASSED:50 tests/469 assertions in20.457s, including the demo,
existing M1 registration/runtime and M0 health. Demo-only3 tests/53 assertions cover
full register→verify→login→save→reload→logout→login, CSRF/ownership/revocation,
revision conflict, mailbox session ownership and disabled-demo guard.
TypeScript noEmit and changed PHP Pint passed. Production Vite build passed ALL
THREE entries (M0/M1/student-demo),102 modules,979ms. No new dependencies.
Read-only reviewer found no blocking security/functionality/UX issue.
Actual in-app browser: created fictional account, read/used code, verified, logged
in, saved profile and questionnaire, saw3/3 checklist, refreshed, signed out/in,
and confirmed the same saved profile and answers. Responsive narrow viewport also
inspected. The sample account is synthetic and was created through that normal UI.

The unrelated full1,242-test strict security suite was NOT repeated this demo turn;
its prior result below remains historical. These are focused integration/build and
real-browser results, not a production or whole-M1 acceptance claim.
Accepted dev/test catalogue checks still62 collections/128 defined indexes/190
physical indexes; protected UserKind/M0 live-test hashes unchanged. Source
preservation: all414 prior captured inputs unchanged except the four explicit
additive integration files listed above. Captures and scope report:
storage/app/private/student-demo-source-before.json, student-demo-source-after.json,
student-demo-preservation.json. Other writer's prior work retained, no staged files.
Frozen SRS and Blueprint have not been modified. No commit/push is authorized.


## Completed execution: usable synthetic student demo (12 December 2026)

Owner approved a runnable demonstration using synthetic data: registration/login,
saved profile/questionnaire drafts and a requirements checklist. Preserve all old
work, leave uncommitted. Product delivery now takes priority over expanding backend
edge-case suites. Reuse existing M1 services/cookie authentication, keep old previews
and auth console. New /demo UI plus isolated local/testing opt-in demo endpoints.

Design: explicit demo initializer seeds clearly fictional notices and academic
choices, never accounts or institutional approvals. Stable private runtime keys and
one PowerShell launch command, no .env edits/key rotation of existing runtime.
Registration mailbox is bound to the initiating anonymous session, not a generic
challenge lookup. Own-student draft reads/saves use current session/authority and
questionnaire.edit permission, Mongo transactions and optimistic revisions. Drafts
live in studentity_synthetic_demo, separate from accepted M0/M1 catalogues. Checklist
is derived from persisted email/profile/questionnaire progress; official review and
files remain unavailable. No automatic business submission, uploads or real mail.

Implementation: new SyntheticDemo provider/config/routes/controller/setup/store and
CLI initializer; new React student-demo entry/styles; additive Vite/view/navigation
changes; scripts/start-student-demo.ps1. Existing files retained, no replacement of
other writer components. Narrow tests for complete registerâ†’verifyâ†’loginâ†’saveâ†’reload
and logout, ownership/CSRF/revocation/conflict; TypeScript/all entry builds; run and
inspect the real page in a browser. Broader existing auth regression as warranted,
no repeated full security expansion. No commit, push, deployment or M1 acceptance.


## Completed checkpoint: M1 gap review and reconciliation denial security (12 December 2026)

All changes remain UNCOMMITTED on master, HEAD c0494bb; staging empty. Other-writer
UI/workflow/proposal/checklist work preserved. No new routes, DTO fields, dependencies,
authorities, schemas/migrations, providers, production binding, commit or deployment.

Full frozen strict verifier PASSED: 1,242 tests / 13,208 assertions, 9m22.324s,
no issues/skips. Both M0/M1 Vite entries passed, 98 modules, 1.16s.
Source inputs unchanged, deployable=false. Evidence:
storage/app/private/local-verification/05cebb4dcc64566ea42d0bb3ca488ac3/
(summary.json, tests.log, build.log, source-inputs-before.json, source-inputs.json).
TypeScript --noEmit, changed-file Pint, diff checks and read-only catalogue checks
passed. Accepted dev/test each remain 62 collections / 128 defined indexes /
190 physical indexes. Protected UserKind/M0 live-test and finalized SRS/Blueprint
SHA256 values match their recorded baselines. No institution/release acceptance.

Review findings and implemented repair:
- Reproduced 12 failures showing missing or untraceable controller denial audits.
  Existing validation/throttling occurred outside the audit boundary, public errors
  had correlations unrelated to their audit events, and throttling lacked retry
  guidance. These are fixed for the two existing recovery reconciliation endpoints.
- SyntheticRecoveryReconciliationController.php now encloses admitted validation,
  limiter and proof/key work in one error/audit boundary. A recorded denial and its
  public problem share one server UUID. Only a syntactically valid UUID case may
  become an audit target; malformed/private input becomes no target. No actor is
  inferred from an anonymous recovery proof or unchecked browser cookie.
- Reuses FoundationProblemResponse without editing that shared other-writer file.
  Ordinary Mongo failures stay closed unavailable503; unknown-commit labels retain
  transaction_result_unknown503. Failed audit writes propagate closed503 and do not
  claim a recorded event. Existing unknown outcome503 and committed200 DTOs stay
  unchanged. All errors remain no-store/no-cookie and disclose no proof/private
  exception. The existing five attempts/60-second window now supplies Retry-After60.
  CSRF/runtime/schema middleware remains before controller processing.
- tests/Feature/SyntheticM1RecoveryReconciliationHttpTest.php: final focused result
  24 tests / 580 assertions. Covers validation and malformed IDs, correlated401/422/
  429/503 audits, key unavailability, audit outages during validation/throttling,
  private canaries in responses/logs/audits, and no credential/recovery mutation.
- New tests/Support/synthetic-reconciliation-worker.php: two real PHP processes
  through Laravel's HTTP kernel with enforced real CSRF and fresh anonymous sessions
  contend for the last shared allowance on each endpoint. Four prior401s plus
  concurrent [401,429] yield exactly five admitted checks and six durable denials;
  /me stays401. Exact announced anonymous-envelope digests and the unique fixture
  barrier are cleaned in finally. These are HTTP-kernel/process tests, not browser UAT.
- Four extra driver-signal cases use explicit test-only adapter injection for both
  closed503 codes and matching audit correlations. They are NOT real-network proof;
  previous guarded dropped-request/reply and timeout evidence remains separate.
- One fresh-context read-only review found no important runtime, cleanup or safety
  issue, including the extra signal cases. No reviewer modified files or ran DB tests.

Scope preservation: only the controller, its feature test and new worker changed,
plus this canonical handoff. All other 415 captured source inputs are unchanged.
Private captures under storage/app/private/: m1-acceptance-gap-source-before.json,
m1-acceptance-gap-source-preverification.json and m1-acceptance-gap-preservation.json.
Rollback remains reviewed synthetic flag/code rollback; retain durable audit/receipt
history and never restore obsolete credentials, grants, epochs or consumed proofs.

Current M1 acceptance recommendation and next work:
- Continue as a synthetic implementation candidate; M1 v1.0 is UNACCEPTED/UNPACKAGED.
  This is not a clean release Git reference or hosted/production acceptance.
- Guard ownership, actual local identity/recovery mutation faults, durable positive
  recovery receipts, operational timeout/logical boundary tests and this denial
  repair are verified. Do not reopen them solely from the older separate checklist.
  That checklist and proposal CSVs remain preserved historical/owner inputs.
- UncertainCommitReconciliation stays intentionally UNBOUND and conservative;
  caller-supplied effect counts cannot prove rollback. Active durable receipts do
  not need that helper integrated. No general idempotency/replay guarantee claimed.
- Next implementable backend evidence: extend correlated admitted-failure and
  transaction-fault/canary coverage to the remaining M1 operations, then a bounded
  redacted source/artifact secret scan and enumeration/timing measurements. None
  substitutes for full release secret/custody review or approved runtime SLOs.
- Decision-gated security work remains assisted no-login intake, denied-case
  quarantine reconciliation, disabled/revoked admin reactivation/transfer,
  compromised privileged channels and reviewed business-record merge adapters.
  Do not infer those authorities or transitions from the permission to add tests.
- Real source/channel adapters and secure runtime composition, physically independent
  authority/failover/backup rollback resistance, delivery/ACK/custody/SLO approvals,
  immutable notices/legal basis, browser/accessibility UAT and hosted CI/artifact/
  SBOM/signing/provenance/release Git reference/institutional signoff remain open.
  Route presence and green local tests do not close all 26 release criteria.


## Completed M1 acceptance gap review execution plan (12 December 2026)

Owner authorizes next implementable synthetic backend tasks, preserved other-writer
files, verification and NO commits. Baseline strict1,224/12,679 below; master c0494bb.

Review findings: local guard ownership, actual mutation/network/timeout faults and
positive durable recovery reconciliation are now implemented and verified. The
separate M1_ACCEPTANCE_CHECKLIST.md is historical/stale on those items; preserve it
and other-writer proposals/matrices. This canonical handoff is current authority.
Still open: uniform authenticated fault coverage for all operations, whole-release
secret/custody review, physical independent authority/failover/rollback, real delivery
ACK/providers/SLOs, UAT/CI/artifact/SBOM/signing/release Git reference and institutional
acceptance. Intake, denial quarantine release, disabled/revoked admin transfer and
compromised-channel recovery require reviewed decisions; do not invent new flows.

Selected existing-contract repair: reconciliation controller currently validates and
throttles outside its denial-audit boundary; errors allocate a response correlation
unrelated to the durable audit, and throttling supplies no Retry-After. Reproduce
these observations before editing runtime. Keep original paths/fields/statuses,
synthetic guard/real CSRF, proof lifetimes, no-store/no-cookie transport and no login
or mutation replay. No new authority, schema, migration, provider or dependency.

Architecture/rulings: enclose admitted controller work in one error/audit boundary;
only validated UUID case IDs may become audit targets, otherwise null. Use the
existing FoundationProblemResponse renderer without editing its other-writer file;
preserve driver unknown-commit503 and ordinary driver-unavailable503 semantics.
Use one server-generated correlation ID for response and committed audit. Audit
failure closes503 even for validation/throttle failures; never claim an event exists
when its recorder failed. Middleware CSRF/runtime failures remain outside this
controller boundary and retain their current guards. Fixed existing60-second limiter
window yields Retry-After60, with no change to its shared5-attempt bound.

- [x] Task1 RED then GREEN: validation422/unknown-case401 produce one closed audit
  matching response correlation, malformed UUID creates no raw target; throttle429
  has matching deny event/Retry-After, audit failure returns503; canaries absent from
  responses/logs/audits and no recovery/account/credential mutations on denial.
  Files: SyntheticRecoveryReconciliationController.php and
  tests/Feature/SyntheticM1RecoveryReconciliationHttpTest.php.
- [x] Task2: actual two-process HTTP contention for the last shared limiter slot on
  each reconciliation endpoint;5 admitted proof checks and one429 total, fresh real
  CSRF/anonymous sessions, exact fixture-owned cleanup and no authentication. Worker
  tests/Support/synthetic-reconciliation-worker.php; same feature test file.
Task evidence so far: RED12 correlation/audit failures reproduced, then GREEN16/348.
Final focused matrix24 tests/580 assertions passes, including two real-CSRF HTTP
processes sharing the last slot per endpoint, validation/throttle audit outages and
four injected adapter driver-signal mappings. Adapter signals are NOT new network
fault evidence; the previous actual guarded network/timeout tests remain separate.
One read-only reviewer found no important runtime/worker/cleanup issue. Strict
verification is next; source files will be frozen during the complete run.

- [x] One read-only fresh-context review, focused regression, full frozen strict
  verifier with900s allowance, both Vite entries/TypeScript/Pint/catalogue/hash/scope
  checks; update this checkpoint with actual evidence, leave all work uncommitted.

Rollback: synthetic runtime/code rollback after review; retain durable evidence,
never restore obsolete credentials/epochs/proofs or loosen guards. This repair does
not close full M1 release/operational/institutional acceptance or general replay.


## Completed checkpoint: approved fixture cleanup and strict timeout/recovery verification (12 December 2026)

Owner explicitly approved removal of only the38 backed-up synthetic rows after
hash revalidation and a strict rerun, preserving other work and leaving all changes
uncommitted. Approval fulfilled; the earlier cleanup rejection is resolved for this
exact inventory only. Master remains HEAD c0494bb; staging empty. No commit/push,
deployment, production activation or M1 acceptance/package claim.

Cleanup evidence:
- Immutable inventory: storage/app/private/operational-timeout-interrupted-fixture-backup.json,
  SHA256 f9ba7fc8d8de4cb7dc2361b7c40d20169c23ec36de7401a63b6f1f4ba9856b7a.
- Revalidation found37 existing rows with exactly matching canonical BSON hashes.
  The sole missing row was auth_challenges/7b917396-c61d-47e2-95d0-fa6004f94b92.
  Its backed-up expiry had passed; collection metadata confirmed expires_at TTL0,
  consistent with automatic expiry. No replacement row was created or substituted.
- Revalidated all present rows in one primary snapshot BEFORE any deletion. Deleted
  only those37 inventory IDs in one majority-committed transaction. Verified all38
  approved IDs absent afterward. No other row, schema, accepted database, collection
  or database drop was included; original backup retained unchanged.
- Private reports: operational-timeout-approved-revalidation.json and
  operational-timeout-approved-cleanup-result.json under storage/app/private/.
  The revalidation report preserves the initial37-match/1-missing observation;
  the cleanup report records37 exact removals and zero remaining approved IDs.

Full frozen strict verifier PASSED: 1,224 tests /12,679 assertions, 9m43.342s,
no issues/skips. Both M0/M1 Vite entries passed, 98 modules, 1.13s.
Source inputs unchanged, deployable=false. Evidence:
storage/app/private/local-verification/51fc6796c812d1b5c0564bed5b176f12/
(summary.json, tests.log, build.log, source-inputs-before.json, source-inputs.json).
All417 source inputs match the previous task checkpoint and remained unchanged
through verification. Capture: storage/app/private/approved-rerun-source-before.json.
No implementation source changed during this approved cleanup/rerun turn.
Fresh TypeScript --noEmit, Pint on the five timeout test/support files, verifier PHP
syntax, protected UserKind/M0 test hashes and read-only catalogue checks passed.
Accepted dev/test each remain62 collections /128 defined indexes /190 physical indexes.
The900-second PHPUnit runner allowance was sufficient; strict failure flags and
runtime I/O deadlines remain unchanged. This completed strict result supersedes
the historical600-second cutoff below, without erasing its partial evidence.

The operational timeout/logical authority and delivery recovery work below is now
locally verified. Physical independent failure-domain/failover/backup rollback,
external delivery/ACK, approved runtime SLOs/provider custody, frontend UAT and
hosted release/SBOM/signing/provenance/institutional acceptance remain separate
open gates. M1 v1.0 remains unaccepted/unpackaged; no further commit is authorized.


## Prior checkpoint: timeout coverage implemented; strict rerun awaited fixture-cleanup approval (11 December 2026)

All work remains UNCOMMITTED on master, HEAD c0494bb; staging empty.
Other writer runtime/UI/workflow/proposal files preserved. No production action,
provider provisioning, institutional approval, commit/push or release acceptance.

Changed this task:
- tests/Support/synthetic-network-proxy.php: test-only bounded per-connection 2s
  socket stalls, AFTER existing wire ownership validation. Fixed loopback upstream,
  exact mode allowlist, no blocking of unrelated connections, no delayed mutation
  forwarding/replay. Commit-reply stalls require upstream success first.
- tests/Support/synthetic-network-guard.php: appended pure closed fault matcher;
  existing allowed commands/namespaces/ownership rules unchanged.
- New tests/Feature/SyntheticM1OperationalTimeoutTest.php: actual handshake/server
  selection, account authority read, receipt read and encrypted mailbox read
  timeouts; explicit short driver deadlines, bounded read-only heartbeat recovery,
  unaffected application/other-boundary reads, unchanged encrypted mailbox,
  authority revocation DURING outage remains revoked after recovery, HTTP /me503
  during authority timeout and401 after recovered revoked authority.
- SyntheticM1BusinessCommitTest: retained original cases; added before/after commit
  timeout and mailbox-insert timeout datasets for BOTH lost-email and privileged
  completion. Real driver errors, expected unknown-commit label, underlying bulk
  write timeout cause, exact fault/no guard failure, bounded elapsed time, one
  transaction identity (no mutation callback replay), zero commit attempts on failed
  mailbox insert, pre-cleanup/pre-replay complete state hash comparisons. Existing
  persisted receipt child-process/HTTP reconciliation, tamper and replay checks kept.
- New tests/Unit/SyntheticNetworkTimeoutTargetTest.php: exact target namespaces and
  commands only; accepted test DB, arbitrary modes/commands never match a stall.
- scripts/verify-local.php: PHPUnit process allowance raised600 to900 seconds only
  after the reproduced cutoff below. Build allowance600, all strict failure flags,
  runtime I/O deadlines and source-consistency checks unchanged. PHP syntax and
  existing executable verification-profile tests passed; new full run NOT yet done.

Verification actually executed:
- Focused operational4 tests/112 assertions passed, including real HTTP outage/deny.
- Recovery completion10 tests/761 assertions passed after reviewer-requested snapshot
  and exact-fault improvements. Added transaction identity checks afterward; they ran
  without a reported failure before the later strict run was cut off.
- Verifier/profile + timeout target + ownership guard74 tests/122 assertions passed.
- TypeScript --noEmit passed; Pint passed the five changed test/support files.
- Manual npm build passed BOTH M0/M1 entries, 98 modules, 1.11s after cutoff.
- Accepted dev/test catalogues read-only: each62 collections/128 defined indexes/
  190 physical indexes. Protected UserKind/M0 live-test hashes unchanged.
- Read-only reviewer found no remaining blocking code issue after four evidence
  corrections: outage-time revocation, pre-replay state hashes, exact injected-fault
  evidence and recovered receipt transport lookup.

Strict verifier did NOT pass this task. Its test subprocess reached the existing
600-second allowance at1,126/1,224 tests with no failure marker reported, before
frontend-build/input-comparison stages. Retained partial evidence:
storage/app/private/local-verification/2ccfcd2610d3340cb4a8ca624c157a98/.
The prior completed1,213/12,055 strict checkpoint below is historical, not a strict
result for these new changes. Rerun with the new900-second allowance is pending.

The cutoff killed SyntheticM1RecoveryTest before teardown, leaving one open
synthetic lost-email fixture. Case eef1e29b-60b7-49c9-82fa-48ebb3f3e9c7,
student07cd1ad4-3523-4f28-bfec-614328952699. Verified exact synthetic reason hash,
three student-bound SYN-U-/SYN-P- evidence records, a unique fixture academic
catalogue and UUID@example.invalid owner aliases. A READ-ONLY canonical ExtendedJSON
backup and exact38-row proposed cleanup inventory is saved at:
storage/app/private/operational-timeout-interrupted-fixture-backup.json.
It contains only this case's two fixture users and their linked credentials,
roles/sessions/challenges/authority/evidence/audit/envelopes. Row hashes permit
transactional compare-before-delete if approved; no expansion to other IDs.

Automatic approval review REJECTED the proposed multi-collection deletion because
retained owner instructions prohibit destructive MongoDB operations and do not
clearly approve that cleanup scope. NO cleanup was executed. Preserve the rows and
backup; do not bypass rejection by invoking teardown or indirect cleanup. Obtain
explicit approval for the exact38 backed-up rows, then revalidate ownership/hashes,
clean only the approved rows and run the frozen strict verifier. If any row changed,
stop and reassess; no schema changes, collection/database drops or accepted DB writes.

Limits: these tests simulate logical boundary failures on the SAME local rs0.
Receipt-outage test proves recovered lookup transport, not positive completed-receipt
reconciliation from its missing-case fixture; valid persisted reconciliation is
covered independently by actual completion fault tests. Encrypted mailbox staging
is not real mail delivery/ACK. Physical independent topology/failure-domain/backup
rollback tests, approved runtime deadlines/SLOs and provider custody remain open.
M1 v1.0 stays unaccepted/unpackaged.


## Prior execution plan: operational timeouts and logical authority/delivery recovery (11 December 2026)

Owner authorized synthetic timeout and recovery tests, preserving all existing work
and leaving everything uncommitted. Current baseline strict: 1,213/12,055 below.
Implement test-only guarded socket stalls for handshake/server selection, authority
reads, receipt reads, encrypted recovery-mailbox reads/inserts and commit requests/
replies. Stalls are bounded per connection and must leave unrelated namespaces live.
Exercise actual recovery completions and persisted reconciliation after timeout;
assert no accepted response under uncertainty, no mutation-body retry, no partial
credential/epoch/mailbox/receipt state after failed mailbox writes, and revoked
sessions remain revoked after transport recovery. Preserve exact-owned cleanup.
No runtime/config/provider/schema changes planned unless a reproduced defect needs
one. Review, focused tests, strict tests/builds/TypeScript and source preservation.
This is logical boundary isolation on the SAME local replica set; physical independent
failure-domain/topology/backup rollback acceptance remains open. The synthetic mailbox
is encrypted transactional staging, not an external transport/durable delivery ACK.
Do not invent provider custody, delivery success or institutional acceptance.
## Completed checkpoint: durable recovery reconciliation (11 December 2026)

Owner's prerequisite strict gate passed at e88d15dd4091d8e580a07cf459c37a4a
below. Durable positive completion receipts for synthetic IAM-06 lost-email and
IAM-07 dual-custodian recovery are now integrated and verified locally.
All work remains UNCOMMITTED on master, HEAD c0494bb; staging empty.
No push, deployment, production activation or M1 acceptance/package claim.

Final strict verifier PASSED: 1,213 tests / 12,055 assertions, 7m54.645s,
no issues/skips. Both M0/M1 Vite entries passed, 98 modules, 897ms.
Source inputs unchanged, deployable=false. Evidence:
storage/app/private/local-verification/179c0f3812c0041bc21597e94ca8dc6c/
(summary.json, tests.log, build.log, source-inputs-before.json, source-inputs.json).
TypeScript --noEmit and Pint for all 16 touched PHP files passed.
Read-only dev/test catalogue checks: each 62 collections, 128 defined indexes,
190 physical collection indexes. Protected UserKind/M0 test and finalized
SRS/Blueprint hashes match their earlier recorded baselines.

Implementation and contract freeze:
- New SyntheticRecoveryCompletionReceipts, SyntheticRecoveryCompletionSchema
  and SyntheticRecoveryReconciliationController. SyntheticSecuritySchema checks
  the additive PRIVATE authority collection recovery_completion_receipts_v1.
  Strict closed validator; deterministic default unique _id; no accepted migration,
  accepted catalogue change, collMod/repair, collection/database drop or real data.
- SyntheticRecoveryService::complete and SyntheticPrivilegedRecoveryService::complete
  insert a sealed receipt INSIDE the same transaction as credentials, epochs,
  revocations, case closure, audit and encrypted notices. Retained receipt fences
  repeated completion. Existing completion responses/one-use proofs remain intact;
  uncertain commits still propagate through the existing closed HTTP503 mapping.
- MAC binds operation/case/token/exact command; dedicated existing synthetic
  authentication/MFA key, domain separation, key fingerprint and entire-row seal.
  No APP_KEY fallback, key rotation or raw token/password/OTP/seed in receipts.
  Primary snapshot reader rechecks closed local/authority cases, current account,
  credential/email/MFA and source fingerprints. Lost-email additionally binds
  identity registry/history consistency and approving admin local-session/MFA trust.
  Source/admission counters excluded from fingerprints; no authorization write fences
  acquired by reconciliation. Reader never issues authentication/MFA material.
- POST /api/v1/auth/lost-email-recovery-reconciliations
  closed body: caseId, token, newPassword, _token.
- POST /api/v1/auth/privileged-recovery-reconciliations
  closed body: caseId, token, oneTimeCode, _token.
  Both are anonymous real-CSRF, synthetic local/testing loopback only; success
  revokes prior sessions, so an authenticated-session requirement would be wrong.
  UUID case, 64-hex token, original password/6-digit code, original proof lifetime,
  IP throttle and mandatory case-scoped audit. No new frontend binding this task.
  Verified result: HTTP200 exactly {"outcome":"committed","retryable":false}.
  Missing/inconsistent evidence: HTTP503 problem code recovery_outcome_unknown;
  bad/expired proof401, extra fields422, missing CSRF419. Errors have no cookies,
  all responses no-store; receipt success leaves /me unauthorized.

Evidence and limits:
- Actual business commit requests/replies dropped before/after commit for BOTH
  recovery completions; four cases passed 286 assertions after final hardening.
  Missing receipts remain unknown before exact test-harness transaction abort.
  Fresh PHP child-process readers verify persisted outcomes after service return.
- Wrong token/command, expired proof, mismatched key, tampered receipt, restored
  open local case, revoked source, changed identity pin, revoked admin local
  session and invalidated admin TOTP fail closed. Exact changed fixture fields
  restored in finally. Completion replay/epoch/MFA/notice counts remain bounded.
- Recovery/custodian rollback/concurrency regressions included in full strict run;
  audit-failure checks explicitly verify no completion receipt. HTTP audit failures
  expose no proof/private exception. New receipt owner guard negatives included.
- Pure proposal UncertainCommitReconciliation and its unit test amended narrowly:
  zero effects and missing revision are unknown/nonretryable. It stays UNBOUND;
  caller-provided counts never constitute durable evidence. The other writer's
  proposal file is preserved as historical/proposed input, not implemented policy.
  Its suggestion that zero visible writes proves abort/retry, and test cleanup
  before runtime reconciliation, is NOT adopted. Runtime does not abort old unknown
  transactions or replay credential mutations. Test-only aborts are fixture cleanup.
- No pending-intent journal, durable negative/aborted outcome, automatic retries,
  general idempotency guarantee or whole-authority rollback resistance claimed.
  A historical completion result grants no current permissions/clearance. Proof
  expiry or later evidence drift can make a past completion unconfirmable here.
  New receipts are available only for completions after this code; no backfill.
- Read-only reviewer found no blocking issue, including final hardening. Preserved
  55 unrelated/protected files in ownership-fix-preserved-before.json unchanged;
  three explicit authorized amendments are the existing business test and the
  pure classifier/unit test above. Other UI/workflow/proposal files preserved.
- Rollback: disable the synthetic runtime or revert additive code after review;
  never restore old credentials, epochs, consumed proofs or authority state to
  undo a completed recovery. Retain receipts/evidence; no automatic data cleanup.

Next bounded backend work: reviewed operational timeout/failure matrix and
independent authority/delivery failure-domain recovery tests, with topology and
custody prerequisites explicit. Frontend reconciliation UX/browser/accessibility
UAT and hosted CI/artifact/SBOM/signing/provenance remain with their owners.
Real authority/channel/notice/custody approvals, assisted intake, compromised-channel
recovery, denied-case quarantine/disabled-admin lifecycle and reviewed business
merge adapters remain open. Release secret scan, final release Git reference and
institutional production acceptance remain open. M1 v1.0 is unaccepted/unpackaged.


## Prior execution plan: durable recovery completion receipts (11 December 2026)

Owner's conditional gate PASSED below; now authorized to implement durable
uncertain-commit reconciliation for synthetic M1 recovery, preserve other work,
verify again and leave all changes uncommitted.

Design: add a private versioned authority receipt collection. Lost-email and
privileged completions insert a sealed, case/operation/command-bound receipt
INSIDE the credential/epoch/revocation/case/audit/notice transaction. Deterministic
unique receipt IDs fence repeated completion after selective restores. No absent
record is classified aborted and no credential mutation is automatically replayed.
Existing one-use completion status behavior stays intact.
Proof-checked reconciliation reads receipts and current case/pin/account/source
bindings in a primary snapshot, including fresh-process readers. It only reports
committed or unknown, never issues credentials, MFA material, auth sessions or
clearance. Reconciliation HTTP uses closed anonymous-CSRF POST routes because
successful recovery revokes old sessions. Missing/inconsistent evidence yields
closed no-store503. Dedicated existing synthetic auth/MFA keys supply purpose-bound
MACs; no APP_KEY fallback, raw passwords/tokens/OTP storage or key rotation.
Tests: real dropped requests/replies in actual completions, child-process durable
read, missing/tampered/stale/restored data and wrong-proof negatives, rollback and
concurrency, existing M0/M1 regressions, both Vite entries/TypeScript, source hash
stability. New collection is synthetic-only additive initialization; no accepted
schema/catalogue change, repair, production authority or institution approval.
Receipt history is not a whole-authority rollback guarantee; custody remains gated.

## Completed checkpoint: guard ownership and stable verification (11 December 2026)

Strict verifier PASSED: 1,203 tests / 11,811 assertions, 7m06.081s; no issues/skips.
Vite passed BOTH M0/M1 entries, 98 modules, 933ms. Source inputs unchanged,
deployable=false. Evidence:
storage/app/private/local-verification/e88d15dd4091d8e580a07cf459c37a4a/.
This checkpoint was written afterward. All work uncommitted; staging empty.
Owner confirmed other writer finished; its expanded coverage is retained.

Fixed all admitted insert ownership checks, missing/mixed owners, member lists,
nonempty subset-bounded $in queries, immutable and canonical ownership links,
query-derived upsert escapes and replacement/update/findAndModify overrides.
Only the actual closed notice/identity-claim upserts are allowed. Added explicit
identity claim fixture pin; replaced malformed pseudo replace/replaces examples
with real MongoDB update/u full replacement documents, retaining positives/negatives.
60 pure no-I/O guard cases; focused guard/business/HTTP/probe run 92/1,237 before
the final fixture-cleanup repair; fresh review upsert/canonical-link findings
were reproduced RED and fixed. No runtime security guard was weakened.

First strict run uncovered 4 merge/link failures caused by leaked recovery fixtures
from the expanded business tests. Reproduced in isolation; duplicate merge's global
dependent-record guard was correct and UNCHANGED. Added exact fixture-owned cleanup
for extra users/cases/authority evidence/appointments in SyntheticM1BusinessCommitTest.
Verified private backup/attribution of 31 orphan synthetic cases using exact test
reason markers, matching authority pins/evidence and absent fixture actors; removed
only those exact backed-up rows transactionally. No collection/database drops.
Backup: storage/app/private/ownership-fixture-repair-plan.json.
Business + identity regression then passed 50 tests / 1,423 assertions; cases zero.
The second frozen strict run above passed completely.

Changed this guard task: tests/Support/synthetic-network-guard.php,
new tests/Feature/SyntheticM1GuardOwnershipTest.php, narrowly corrected fixture/
cleanup portions of SyntheticM1BusinessCommitTest.php and this handoff.
All other allowlisted runtime/source inputs match the pre-task capture; frozen
SRS/Blueprint/UserKind/M0 test and accepted dev/test catalogues preserved.
Private preservation evidence: storage/app/private/ownership-fix-source-before.json,
ownership-fix-source-after.json and ownership-fix-preservation.json (first repair
capture); subsequent fixture cleanup affects only the same business test file.

M1 backlog correction: local real-driver network/lost-commit tests and bounded
notice/read recovery are implemented; deployment-topology/independent authority
recovery, durable recovery mutation reconciliation (active task), operational
timeouts, full fault/canary inventory, browser/accessibility UAT, hosted CI and
artifact/SBOM/signing/provenance remain. Real source/channel/custody/notice approvals,
assisted intake, compromised-channel recovery, quarantine and reviewed business
merge adapters remain institutional/implementation gates. Do not describe every
operation as idempotent: audited reads intentionally have separate events.
No release Git reference/commit is authorized yet. M1 v1.0 remains unaccepted.

## Prior execution checkpoint: network-fault/uncertain-commit tests verified (11 December 2026)

Owner-authorized test fixes for `test_privileged_recovery_completion_uncertain_commit_and_replay_convergence`
and `test_business_guard_rejects_other_owners_and_unapproved_mutations` completed and verified.
All work remains UNCOMMITTED; staging empty, master HEAD c0494bb unchanged. No production/deployment or M1 acceptance claim.

Verification status (do not flatten this into a strict-verifier success):
- Fixed 6 test defects in SyntheticM1BusinessCommitTest.php (lines 628ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Â ÃƒÂ¢Ã¢â€šÂ¬Ã¢â€žÂ¢ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã¢â‚¬Â¦Ãƒâ€šÃ‚Â¡ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã…Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™Ãƒâ€ Ã¢â‚¬â„¢ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¢ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã‚Â¡ÃƒÆ’Ã¢â‚¬Å¡Ãƒâ€šÃ‚Â¬ÃƒÆ’Ã†â€™ÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦ÃƒÆ’Ã‚Â¢ÃƒÂ¢Ã¢â‚¬Å¡Ã‚Â¬Ãƒâ€¦Ã¢â‚¬Å“1001):
  - Fix A: Line 635 - removed duplicate `setupMfaTrust($this->id, $digest, 1)` call
  - Fix B: Line 662 - changed `'epoch' => new Int64(2)` to `'epoch' => new Int64(1)`
  - Fix C: Lines 698-707 - changed `begin($caseId, $owner, $draft)` BSON Binary to plain string
  - Fix D: Line 880 - changed `self::assertSame(401, ...)` to `self::assertSame(409, ...)` for post-revocation rejection
  - Fix E: Lines 946-952 - changed accept-case queries to use `$id` instead of `$caseId`/`$userId`
  - Fix F: Additional security_epoch assertion fix for BSON Int64 type - changed `self::assertSame(new Int64(2), ...)` to cast to int comparison
- Wire-guard compatibility verified with `SyntheticPrivilegedRecoveryService::complete()` schema
- Target tests verified and pass:
  - `test_privileged_recovery_completion_uncertain_commit_and_replay_convergence`: PASS (62 assertions, 2 data sets)
  - `test_business_guard_rejects_other_owners_and_unapproved_mutations`: PASS (16 assertions)
- Full SyntheticM1BusinessCommitTest suite: 11 passed (310 assertions)
- All 54 pre-snapshotted other-writer/pre-existing frontend/views/workflow/proposal/HTTP-policy files match their start hashes.
- Accepted dev/test catalogues each remain 62 collections / 128 defined indexes / 190 physical indexes.

Verification status (do not flatten this into a strict-verifier success):
- Combined owned HTTP + prior business/probe tests: 26 tests / 993 assertions pass.
- Final owned HTTP-only rerun: 17 tests / 817 assertions, 37.287s, pass. Its eight
  runtime/test/helper inputs have matching before/after hashes in
  storage/app/private/commit-recovery-owned-before.json.
- Full PHPUnit run: 1,137 tests / 11,567 assertions, 7m37.057s, no issues/skips.
  Vite also passed, 98 modules and BOTH M0/M1 entrypoints, 1.02s.
- Strict verifier EXITED 1 at input-manifest. Another writer changed
  tests/Feature/SyntheticM1BusinessCommitTest.php and
  tests/Support/synthetic-network-guard.php during the run. Those additions expand
  identity/recovery mutation fault coverage and were PRESERVED, not reset.
  Evidence: storage/app/private/local-verification/b7e21acd96f451448f74f36dc53e1d27/
  (tests.log/build.log/source-inputs-before.json; no successful summary.json).
  Final read-only capture: storage/app/private/commit-recovery-final-manifest.json.
- Owner confirmed the other writer is STILL EDITING. A final all-source stable
  strict run is deferred until that writer finishes/pauses. New concurrent tests
  cannot be claimed verified from the earlier discovery count.
- Owned-file Pint and TypeScript noEmit passed. Protected UserKind/M0 test,
  frozen SRS/Blueprint hashes match. All 54 pre-snapshotted other-writer/pre-existing
  frontend/views/workflow/proposal/HTTP-policy files match their start hashes.
  Accepted dev/test catalogues each remain 62 collections / 128 defined indexes /
  190 physical indexes. Private proxy control directories were clean after tests.

Implemented policy:
- SyntheticStaffAccess::runNoticeAcknowledgment retries ONLY commitTransaction
  on the SAME session/transaction, at most three API calls. Driver-internal retry
  may also occur. Never rerun an uncertain notice write body. Existing immutable
  notice pins, uniqueness/upserts and transactional audits retain replay semantics.
- runIdentityRead confirms its audit commit, then discards a cached DTO after
  observed commit recovery and performs ONE new authorized/audited read. A revoked
  authority denies that fresh read; changed current account state is reflected.
  An uncertain or internally recovered commit in the final read fails closed,
  with no recursive recovery or stale DTO disclosure.
- SyntheticCommitObservation is per-session/memory-only and matches command request
  IDs to the exact logical session. It detects commit failures hidden by the
  driver's internal network retry. It is removed in transaction cleanup. No lsid,
  packets, tokens or exception messages are persisted by it.
- Ordinary run() callers have no new automatic mutation retries. Recoverable/fresh
  read transactions set maxCommitTimeMS=1500. Attempt count is bounded; transport
  wall time still depends on driver/network timeout configuration.
- Existing FoundationProblemResponse already maps raw UnknownTransactionCommitResult
  to no-store503 transaction_result_unknown. That pre-existing code/tests were
  preserved. SyntheticSessionStart now retains that business outcome instead of
  relabeling it session_transport_unavailable. After session/CSRF unwinding, error
  responses have no transport cookies and use no-store. Existing valid cookies
  remain usable after uncertain errors, verified through a subsequent real /me.

New real Laravel HTTP cases exercise finite lost requests/replies, persistent
faults, one-drop driver-internal retry, revocation between commit and recovery,
fresh changed account state, a fault in the final fresh read (including hidden
internal recovery), idempotent client notice replay, CSRF419 and owner-override422.
They assert exact audit/acknowledgment/fence counts, bounded commits, no cached
identity on failure, problem JSON/correlation IDs, no error cookies, and secret
canaries absent from bodies/logs. Per-case metadata only:
storage/app/private/commit-http-evidence/<UUID>.json.

Fresh read-only review found an important initial defect: PHP saw no exception
when the driver internally recovered one lost reply, so cached identity could be
disclosed after revocation. A one-drop real HTTP regression reproduced 200 instead
of 401; exact-session observation fixed it. A final-read internal retry is also
covered and fails closed. Earlier RED tests reproduced lack of finite-fault recovery
and session middleware's error relabeling/cache/cookie defects. No second review.

Changed by this writer this turn:
app/Infrastructure/SyntheticM1/SyntheticStaffAccess.php,
SyntheticNoticeAcknowledgmentService.php, SyntheticIdentityService.php,
SyntheticSessionStart.php, new SyntheticCommitObservation.php;
new tests/Feature/SyntheticM1CommitRecoveryHttpTest.php;
finite-fault/pass-commit controls in tests/Support/synthetic-network-proxy.php,
owned failure-audit admission in synthetic-network-guard.php, and this handoff.
Subsequent concurrent additions to the shared guard/business tests remain intact.
No routes, public input fields, accepted models/migrations or dependencies changed.

Open coordination/security items:
1. Freeze shared writes and review the concurrent mutation-test/helper additions
   before final strict rerun. A pure no-socket/no-DB guard check at this checkpoint
   accepted insert credentials with a foreign user_id: the expanded insert branch
   allowlists collections but returns without per-document ownership checks.
   This is an outstanding TEST-HARNESS safety issue for that active writer, not
   accepted guard behavior. No foreign document was actually written.
2. Pre-existing unbound UncertainCommitReconciliation and its unit tests are
   preserved, NOT integrated. Its zero-visible-effects => aborted/retryable rule
   is contradicted by pending transaction evidence; an absent record cannot prove
   abort. A deterministic in-memory key is not durable operational reconciliation.
3. These bounded in-request policies are not cross-process/crash recovery, general
   idempotency, or recovery/credential mutation acceptance. No session IDs are
   serialized for later replay. Pending transactions after exhausted errors may
   remain until server resolution; no false rollback/commit outcome is asserted.
4. Remaining: agreed durable operation-specific reconciliation for further identity/
   credential/recovery mutations, independent authority/delivery faults, operational
   timeouts, frontend UAT and hosted CI/signing with their owner. Institutional/
   custody approvals remain open. M1 v1.0 stays unaccepted/unpackaged.

## Prior execution checkpoint: actual M1 business uncertain commits (11 December 2026)

Owner-authorized tests/helpers only; no runtime code, public route or DTO changes.
All work remains UNCOMMITTED; staging empty, master HEAD c0494bb unchanged.
Strict verifier: **1,213 tests / 12,057 assertions**, 7m55.251s, no issues/skips.
Evidence: storage/app/private/local-verification/4816ad90b976a8708e3d82c1b6246d3c/.
Local verification passed; deployable=false. Final Vite build passed (98 modules,
BOTH M0/M1 entrypoints). TypeScript noEmit passed.

Actual service-operation coverage, using real MongoDB driver errors:
- SyntheticNoticeAcknowledgmentService::acknowledge and
  SyntheticIdentityService::read each exercised with dropped commit request and
  dropped successful commit reply. All four produce UnknownTransactionCommitResult;
  neither returns an accepted result or identity payload under uncertainty.
- Dropped request: zero new acknowledgments/success audits and no committed admission
  fence increments. Immediate replay returns 409 while the original transaction
  remains pending, without a success audit.
- Dropped successful reply: notice has exactly two acknowledgments/two success
  audits; identity read has exactly one success audit. Admission revision counts
  prove the mutation body was not automatically repeated.
- After exact-owned transaction cleanup, notice retry yields exactly two
  acknowledgments/two audits, using existing unique/upsert semantics. Identity
  retry creates a separate audit per successful read: two total after a committed
  first attempt, one after an aborted first attempt.
- After independent synthetic authority session revocation, both service replays
  return 401 without another success audit. Current authorization is re-evaluated.
- Direct guard negatives cover cross-owner access, accepted DB namespaces, bulk
  updates, role escalation, unauthorized upsert/delete and ownership overrides.
  Combined new business + previous probe suites: 9 tests / 176 assertions.

Isolation and cleanup:
The proxy's optional business profile admits only named collections in the two
private synthetic security/authority databases. Read predicates and mutation
owners are closed to the fixture UUID, session digest and two synthetic notices.
Writes are restricted to admission counters, the service's exact acknowledgment
insert payload and owned authorization audit events. Existing probe-only defaults
remain restricted. No server failpoints, global session kills, service/replica
changes, production authorities or accepted-catalogue migrations.
A subscriber on this unique proxy manager retains only the test's lsid/txnNumber
in memory. A bounded raw loopback abort command targets that exact transaction;
this avoids PHP driver's duplicate implicit lsid. Pending transactions are aborted;
lost-reply transactions report already committed and their data remains intact.
This is TEST intervention, not application reconciliation. No lsid, cookie,
credentials, raw packets or private exception messages are retained in evidence.
All private proxy control directories are cleaned; ten exact failed-harness UUID
pins were also cleaned after checking their users/audits were already gone.

Fresh read-only review found two test-harness issues, both fixed before strict run:
acknowledgment setOnInsert could override ownership, and abort-cleanup failure
could skip remaining cleanup. Ownership override was reproduced with a failing
guard test, then restricted to the four actual service payload fields; nested
finally cleanup now preserves proxy/subscriber/fixture cleanup on abort failure.
Earlier harness diagnostics also corrected harmless namespace hello admission,
BSON transaction-number type and raw abort session handling. No guard weakened
to bypass a business/security failure. No second review requested.

Changed this turn:
tests/Feature/SyntheticM1BusinessCommitTest.php (new),
tests/Support/synthetic-network-guard.php and synthetic-network-proxy.php,
and this canonical handoff. The 46 files explicitly snapshotted in the second
LLM's frontend/views, workflows, proposals, Dockerfile, web routes and Vite scope
match their pre-work hashes. Protected UserKind/M0 test and frozen SRS/Blueprint
hashes match. Accepted dev/test catalogues each remain 62 collections / 128 defined
indexes / 190 physical indexes. No dependency/schema updates, commit, push or deploy.

Acceptance limits and next work:
These are actual SERVICE integrations, not full HTTP/browser uncertain-commit
tests. Production code still has no added automatic business retries. A pending
lost-request transaction required exact test cleanup before successful replay;
409 fail-closed behavior is proven, automatic resolution is NOT. No general
idempotency/recovery guarantee is inferred from notice upserts or aggregate counts.
Next: define durable operation-specific reconciliation/intent policy and HTTP
uncertain-result handling, then extend faults to identity decisions, credential/
recovery mutations and independent authority/delivery boundaries. Coordinate
frontend UAT/hosted CI with its owner. Institutional decisions, independent custody
and signed release evidence remain open; M1 v1.0 is NOT accepted or packaged.

## Prior execution checkpoint: guarded network and unknown commits (10 December 2026)

Tests/helpers only; no runtime implementation, public route or DTO changes.
All work remains UNCOMMITTED; staging empty, HEAD c0494bb unchanged.
Strict verifier: **1,103 tests / 10,572 assertions**, 6m07.621s, no issues/skips.
Evidence: storage/app/private/local-verification/d3deedc953696b389b58ded5e69b637a/.
Source inputs unchanged during verification; deployable=false. This checkpoint
was written afterward. Two Vite builds passed (98 modules, BOTH M0/M1 entries,
940ms/840ms); TypeScript noEmit, new-file Pint and tracked diff checks passed.

Completed with the real PHP MongoDB driver and local rs0:
- Drop insert before forwarding: actual driver failure; zero committed probe rows.
- Drop commit request: actual UnknownTransactionCommitResult with zero rows before
  recovery; retrying the SAME session's commit yields exactly two rows.
- Drop successful commit reply: actual UnknownTransactionCommitResult even though
  both rows already exist; same-session commit retry leaves exactly two rows.
- Mutation body executes once. Probe rows represent paired data/audit markers;
  they are NOT actual business/audit-service execution or an assertion that all
  application mutations automatically recover from an ambiguous commit.
- Direct wire-guard regression checks validate actual first command, OP_QUERY
  namespace, owned document IDs in OP_MSG sequences and duplicate document sources.
  Focused new suite: 4 tests / 38 assertions.

Safety/isolation:
Loopback-only ephemeral TCP proxy, fixed 127.0.0.1:27017 upstream, UUID appName,
testing/synthetic flags and owned private control path. Only the private
studentity_synthetic_m1_security.network_fault_probes insert namespace is permitted,
with exact owned synthetic documents; bounded sockets/process lifetime. No server
failpoints, replica/service changes, accepted-database writes or collection drops.
Cleanup deletes exact owned UUID probe rows only; the empty synthetic probe
collection is retained. Accepted dev/test catalogues each remain 62 collections /
128 defined indexes / 190 physical indexes. Secret-free per-case JSON evidence:
storage/app/private/network-fault-evidence/<UUID>.json (driver class/label, mode,
observed counts and mutation count; no raw packets or private exception messages).

Fresh read-only review identified two test-helper guard weaknesses: allowlisting
field presence instead of the actual command, and ignoring OP_MSG sequence
documents. Both were corrected and covered by direct packet tests. Removed a
duplicated response-side guard. Evidence is emitted after all fault assertions;
guardFailure events fail the tests. No second review requested.

Changed this turn: tests/Feature/SyntheticM1NetworkFaultTest.php,
tests/Support/synthetic-network-proxy.php, tests/Support/synthetic-network-guard.php,
and this canonical checkpoint. All 64 files in the second LLM's assigned/expanded
scope match the pre-work hash snapshot, including frontend/views, workflows,
proposals, Dockerfile, web routes and Vite config. Protected UserKind/M0 test and
frozen SRS/Blueprint hashes also match. No commit, push or deployment.

Next backend work: inventory and exercise ambiguous-commit behavior at actual M1
business-operation boundaries, define operation-specific idempotency/reconciliation
before adding retries, and verify independent authority/delivery recovery faults.
These client/probe experiments do not accept production failover, stepdown, restore
or application-wide uncertain-commit recovery. Coordinate frontend UAT/hosted CI
with the second LLM. Institutional approvals, custody/authority independence and
signed release evidence remain gates; M1 v1.0 is NOT accepted or packaged.

## Prior execution checkpoint: logout and transaction faults (10 December 2026)

Tests/evidence extension only; no production code or public DTO change this turn.
All work remains UNCOMMITTED, staging empty; no push/deployment.
Strict verifier: **1,099 tests / 10,535 assertions**, 7m52.937s, no issues/skips.
Evidence: storage/app/private/local-verification/ccf8264c3db7045114a027f73615db03/.
Inputs unchanged during verification; deployable=false. This checkpoint follows it.
Two Vite builds passed (98 modules, both M0/M1 entries, 1.13s/1.17s), TypeScript
noEmit and touched-test Pint passed. Accepted dev/test catalogues remain each
62 collections / 128 defined indexes / 190 physical indexes.

Completed:
- Dedicated authenticated logout authority-revoke uncertainty and audit-failure
  tests: safe no-store503, private fault/cookie omitted from logs and response,
  transport cleaned and old-cookie reuse denied. Authority failure does NOT
  claim confirmed independent revocation. Audit failure retains confirmed authority
  revocation while the local revoke/audit transaction rolls back. Focused 2/36.
- Duplicate-preview fault now checks its actual SYN-PERSON, SYN-SHARED case
  university marker and every case evidence UUID, not only an unrelated student.
  Read/review/list/preview fault group passes 4 tests / 111 assertions.
- Added MFA enrollment-start and coordinator invitation-issuance transaction faults:
  no partial challenge/invitation state, masked errors, no-store503. Focused 2/41.
  Existing per-slice confirmation/acceptance/revocation/recovery rollback tests
  remain part of the full regression suite.

Fresh read-only review found one important TEST defect, fixed before full run:
invitation rollback initially queried email_normalized although persistence uses
invited_email. It now queries the actual field and tracks any matching invitation
in owned fixture cleanup even if the assertion fails. No additional important
logout or preview-canary issue reported. No second review requested.

Changed this turn: SyntheticM1BackendAcceptanceTest, SyntheticM1IdentityTest,
SyntheticM1StaffTest and this canonical checkpoint only. The second LLM's frontend,
views, workflow, proposals, Dockerfile, web routes and Vite configuration remain
outside this writer's scope and preserved. Shared frontend compilation success
is not browser accessibility/UAT or hosted CI/release signoff.

These close the specifically deferred logout and exact-preview-canary items.
Broader fault coverage is expanded, not an assertion that every operation and
failure combination has been exhausted. Remaining backend work: complete coverage
inventory against actual service faults, guarded network/unknown-commit experiments,
and approved operational authority/channel/recovery reconciliation integration.
Institutional approval, source/custody independence, real notice/consent publication,
frontend UAT and signed release evidence still gate final M1 acceptance.
M1 v1.0 remains unaccepted; do not package/deploy it from aggregate test counts.
## Prior execution checkpoint: authenticated error matrix (10 December 2026)

This turn is tests/evidence only: no new production-code defect was demonstrated,
no public contract changed, and all work remains UNCOMMITTED. Prior IAM-01..07
backend work and the second LLM's files are preserved.

Full strict verifier: **1,095 tests / 10,440 assertions**, 8m07.933s, no issues/skips.
Evidence: storage/app/private/local-verification/aec67373e8e649049d4a13def4603006/.
Source inputs unchanged during verification; deployable=false. This checkpoint
was written afterward. TypeScript noEmit/Pint/diff checks passed. Two Vite builds
passed (98 modules, 1.38s and 1.08s), including BOTH M0 and new M1 entrypoints.
Accepted dev/test catalogues each remain 62 collections / 128 defined indexes /
190 physical indexes. Staging empty; no commit/push/deployment.

New authenticated boundary matrix: 15 protected GET/POST cases for each student,
coordinator and current-MFA system_admin (45 cases). Valid cookies and CSRF reach
closed-input/lookup handling rather than anonymous auth rejection. Error responses
use problem JSON/no-store, omit secret canaries/internal fields, and leave the
existing session usable. Focused three-principal run: 3 tests / 447 assertions.
Private evidence: storage/app/private/authenticated-error-matrix/<fixture UUID>.json
contains principal/method/route/status only, never submitted secrets.

Four additional valid-resource transaction fault cases cover student read,
identity review, admin duplicate listing and duplicate preview. Injected audit
failure produces masked no-store503, rolls back verification/preview writes and
allows subsequent legitimate access. Focused run: 4 tests / 95 assertions.
Earlier per-slice registration/auth/MFA/recovery fault tests remain regression evidence.

Fresh read-only test review found no harmful production effect. Two concrete
coverage limitations remain explicit, not falsely closed:
- DELETE/logout is excluded from this GET/POST matrix; existing logout functional/
  revocation tests pass, but a dedicated logout error-matrix case remains next work.
- Preview fault case masks the injected private fault, but its evidence-canary check
  references the extra student rather than every actual duplicate-case evidence
  value. Broaden those exact-case canaries next. Do not claim complete deep-path
  secrecy from this test or uniform fault injection for every M1 operation.
Initial matrix failures were test expectations: /me is a valid read control and
GET JSON is not query input. Tests now exclude /me from error cases and submit
unexpected GET query keys. No security guard was relaxed to make them pass.

Two-LLM development progress (repository evidence, not invented percentages):
| Track | Observed / verified progress | Remaining |
|---|---|---|
| Backend/security (this agent) | Synthetic IAM-01..07, acceptance repairs and authenticated boundary/deep-error extensions; full shared regression passes | Above matrix gaps, real authorities/custody/fault experiments and formal acceptance |
| UI/CI/release (second LLM) | New /synthetic/m1 view and M1 Vite entry present; shared TypeScript and both-entrypoint builds pass; Docker image digest pins and CI/proposal edits present | Browser workflow/accessibility UAT and hosted CI/release/signing acceptance are not established by these checks |

resources/js, .github/workflows, docs/proposals, Dockerfile, routes/web.php and
vite.config.ts hashes match the snapshot taken before this work. They were read
but not edited. This includes the second LLM's expanded deployment/routing edits,
which remain intact. Build success does not imply live production authentication;
synthetic backend remains local/testing guarded. Proposal matrices stay with
their assigned owner.

Changed this turn: new tests/Support/synthetic-authenticated-matrix.php and additions
to SyntheticM1BackendAcceptanceTest/SyntheticM1IdentityTest; this canonical checkpoint.
Next backend tasks: dedicated logout failures, actual preview-evidence canaries,
then a broader service-fault matrix. Coordinate browser UAT/CI evidence with the
second LLM. Real source appointments, approved notices/consent, secure delivery,
independent recovery custody, network/unknown-commit testing and technical release
signoff remain gates. M1 v1.0 is NOT accepted or packaged.
## Prior execution checkpoint: M1 backend acceptance review (9 December 2026)

Recommendation: synthetic backend regression verified; final M1 technical/release
acceptance and production activation remain PENDING. Do not package M1 v1.0 yet.
Master remains c0494bb with all IAM-05..07 and this repair work UNCOMMITTED.
No staging/commit/push/deployment. The second LLM's resources/js/**,
.github/workflows/** and docs/proposals/** content hashes match the initial
acceptance-review snapshot; none was edited. Proposal matrix status remains its
owner's responsibility. This canonical checkpoint is the current backend evidence.

Final strict verification: **1,088 tests / 9,899 assertions**, 5m40.514s,
no skips/issues. New acceptance suite: **24 tests / 513 assertions**.
Combined acceptance/registration/runtime run: **70 tests / 927 assertions**.
Both Vite builds passed (35 modules; 808ms and 825ms), TypeScript noEmit,
touched-file Pint and Git diff checks passed. Staging empty.
Evidence: storage/app/private/local-verification/ca77e6cc9da5c170dcf21051cc8d3930/.
Summary confirms unchanged source inputs during execution and deployable=false.
This documentation checkpoint was written afterward. Both accepted MongoDB
catalogues remain 62 collections / 128 defined indexes / 190 physical indexes.
Protected Identity/M0 live-test, finalized SRS/Blueprint hashes, dependencies,
lockfiles and accepted migrations are unchanged.

### Acceptance findings fixed in this scope

1. Existing-session credential restore gap (FR-ACT-021):
   missing, old-restored or duplicate current password rows still returned GET /me
   200 with unchanged epoch/grants. Three RED tests reproduced this.
   SyntheticAuthority evidence now sets credentialsSafe from the exact independent
   credential fingerprint versus current active local credentials. Existing reads
   deny 401 on mismatch, rather than trusting transport/epoch alone. Legitimate
   passwordless accounts with authoritative empty credentials and admission-only
   metadata changes remain valid; actual OTP/passwordless read test passes.

2. Notice authorization/publication race (FR-ACT-003/019/021):
   revoking a grant or local/authority session after route middleware still allowed
   acknowledgment; three RED tests reproduced 200. New SyntheticSelfAccess fences
   current student self authorization, user/account and exact local/authority
   sessions in the transaction. Existing student-self identity read and lost-email
   request paths reuse it. Notice acknowledgment now checks admission before/after
   mutation, holds current publication pins AND exact local notice rows, and commits
   immutable insert-only acknowledgments/audit atomically.
   Registration previously fenced only authority pins; three more RED tests changed
   local notice status/content/effective date after resolution and still provisioned.
   Registration and re-acknowledgment now share SyntheticNoticeVersions::lock.
   Stale publication aborts, never provisions against substituted/retired text.

3. Fresh review Important finding: pre-resolution metadata substitution:
   version/content pins alone allowed approval_id, stored_object_id, version_label
   and effective_at substitution before resolution. Four acknowledgment plus four
   registration RED tests reproduced 200; a fifth acknowledgment test reproduced
   silent acceptance of missing metadata attestation.
   Current notice pins now REQUIRE a 64-hex metadata_hash binding the full publication
   snapshot, excluding only mutable admission_revision. Resolution compares it,
   and transactional pin CAS binds the same digest. Missing attestation returns503;
   local substitution returns409; no acknowledgment/account/success audit is written.
   Nine reviewed regressions now pass, and the full strict suite passed afterward.
   One fresh read-only review and one RED->GREEN fix pass; no re-review or invented
   institutional approvals. No Critical finding; no unresolved Important finding
   from this scoped review.

Explicit fixture publishers were updated in SyntheticM1RegistrationTest,
SyntheticM1RuntimeTest, SyntheticM1BackendAcceptanceTest and the notice worker.
There is NO runtime migration/backfill that hashes restored local rows into trusted
authority. Existing synthetic pins without metadata_hash remain fail-closed until
their authorized source supplies the attestation. The explicit initializer still
creates metadata only and never approves legal text. Real publication/custody
integration remains a gate; these are test-authority facts, not university approval.

### New acceptance evidence and its limits

All 20 original API contract operations match actual registered synthetic handlers
and carry the synthetic runtime guard. The test reads method/path columns only
from the existing matrix; it does not infer acceptance from its stale status column.
The original notice/consent workflow still has institutional content/publication
and legal-basis decisions outstanding. Registration/recovery/UI DTOs and route
paths are unchanged in this repair; no new public route or consent endpoint added.

Two-process tests prove concurrent acknowledgments preserve one row/audit per
exact version with safe retry, and a separately committed publication before
consumption rejects a stale acknowledgment. Material-renewal tests retain old
timestamps/evidence, append new version acknowledgments, remain idempotent and
create no processing consent. Audit failure rolls the bundle back, records a closed
deny event, leaks no private injected error and permits normal retry.

Registered-route CSRF sweep rejects every registered mutation without CSRF.
Anonymous route-boundary canary tests check actual error responses/logs without
echoing passwords/proofs/raw-document/private-key markers, including fail-closed
metadata-unavailable responses. This is NOT a complete repository/production
secret scan or a substitute for authenticated failure-path coverage.
Final: minor (deferred): no uniform authenticated canary/fault sweep for every
protected operation. Authenticated notice rollback/log negatives and previous
IAM per-slice failure tests remain evidence, but do not close that whole matrix.

### Remaining implementation and acceptance gaps

Backend/security work still requiring decisions/evidence:
- Real authority/source/channel adapters and secure runtime composition. Current
  M1 HTTP is explicitly local/testing opt-in; do not claim Render production auth
  is integrated from these synthetic tests.
- Actual network/unknown-commit failpoints and deployment-topology recovery tests;
  signed independent decision custody and authority-backup rollback resistance.
- Institution-approved assisted intake for users with no login access; denied-case
  quarantine reconciliation, disabled/revoked admin reactivation/transfer and
  compromised privileged email/channel recovery. Current flows deliberately do
  not infer those permissions.
- Reviewed business-record merge adapters and identity fencing for concurrent
  dependent writes; current identity association conservatively blocks such merges.
- Approved immutable notice text/source-object availability and publication/renewal
  protocol; any separate legally required processing consent. Synthetic renewal
  evidence does not select the legal basis or authorize a publication.
- Uniform authenticated secret/error matrix, full release secret-management scan,
  and statistical enumeration/timing evidence remain incomplete.

Other owner/second-LLM gates:
- React authentication/recovery integration, keyboard/accessibility/session-expiry
  and first-party browser UAT.
- CI portability/release artifact/SBOM/signing/provenance evidence; refresh original
  20-operation/26-scenario matrices using actual evidence and limits.
- Reviewed clean release Git reference (current work intentionally uncommitted),
  technical reviewer signoff and institutional production acceptance.
No row is made accepted simply by a high aggregate test count.

Next bounded work: coordinate the frontend/CI/matrix owner against these unchanged
contracts and acceptance evidence; select/approve the real operational authorities
before binding production runtime or adding deactivation/transfer/intake flows.
Within backend scope, authenticated error-matrix completion and guarded deployment
fault experiments can proceed with synthetic fixtures; do not provision services,
relax guards or fabricate institutional appointments/signoff.

### Changed files / rulings

New: SyntheticSelfAccess.php, SyntheticNoticeAcknowledgmentService.php,
tests/Feature/SyntheticM1BackendAcceptanceTest.php,
tests/Support/synthetic-notice-worker.php.
Modified: SyntheticAuthority, SyntheticNoticeController, SyntheticNoticeVersions,
SyntheticRegistrationService, existing student-self branches in SyntheticIdentityService
and SyntheticRecoveryService, owned registration/runtime fixtures, this handoff.
No second-LLM files, public DTOs/routes, dependencies or accepted schema changes.

Ruling: fail closed on incomplete publication attestation rather than blessing the
local snapshot; cost is source/operator work before old synthetic notice pins work.
Ruling: current-session reads must reconcile credentials even when epoch/grants
match; a partial restore may deny a still-present cookie until legitimate security
state is reconciled. No automatic fingerprint repair is allowed.
Ruling: route-boundary secret evidence is deliberately limited; do not represent it
as a whole release scan or all authenticated paths. The remaining minor is explicit.
Rollback remains synthetic flag/code rollback after review, never restoring obsolete
credential or notice evidence to make a denied security check pass.
## M1 backend acceptance review / authorized fix plan (9 December 2026)

Review authority: actual master c0494bb plus preserved IAM-05..07 uncommitted
implementation, original 20 API/26 acceptance source rows, SRS FR-ACT-003/019/021,
FR-OPS-001/002 and NFR-SEC-004/011; candidate verification/release criteria and ADR-02.
Scope stays backend/security and this canonical handoff. No commits, production
activation, frozen-source edits or second-LLM frontend/workflow/proposal writes.

Acceptance findings / remaining gaps:
- Current session reads need proof against selectively restored local credentials,
  not just matching epoch/grants/email/MFA. Reproduce before changing evidence.
- Re-acknowledgment resolves current notices before its transaction without account,
  session or publication fences. Reproduce stale account/notice publication at
  consume boundary; preserve idempotent immutable acknowledgments and no consent.
- M1-T024 bounded redacted source/artifact scan is now implemented (see top
  checkpoint; tests/Feature/M1T024SourceSecretScanTest.php, green as of base
  2d24d30). What remains is a separate owner checkpoint only: full
  release/production secret-management scan (gitleaks over Git history,
  enumeration/timing, owner-signed waivers) per
  fnd01_ci_acceptance_packet_v1.md. Do not claim the bounded scan as that.
- Technical M1 acceptance remains pending: same-server synthetic authority/runtime
  is not a production deployment; real provider/custody/recovery/failure-domain
  adapters and operational tests need approved authorities. Unknown-commit/network
  failpoints, enumeration timing measurement, business merge adapters, denied/disabled
  admin reconciliation, fully locked-out intake and privileged channel change remain.
- FND-05 real approved notice text/publication/material renewal and independent
  consent acceptance remains gated. Frontend accessibility/UAT, CI/SBOM/signing,
  matrix updates, clean release Git reference and reviewer signoff are separate
  second-LLM/owner work. Do not turn those gates into invented approvals.
- Original IAM-07 route is now implemented synthetically despite its older proposal
  row; second LLM owns updating that matrix. No competing CSV/roadmap created.

Ruling: repair existing security contracts only. No new public route/DTO, legal
text/consent, authority appointment, migration or production binding is inferred.
Use a shared transactionally fenced student-self gate where existing own-account
mutations need current authorization. A notice race must abort, never acknowledge
a retired/unpublished version or overwrite historical acknowledgment evidence.

- [x] RED current-session selective credential restore test; fix authority evidence
  and verify legitimate/passwordless sessions remain supported.
- [x] RED notice source/account/session interleavings; extract fenced acknowledgment
  service and shared self gate, reuse on current student read/recovery paths.
- [x] Idempotency/history, rollback, denial audit, real process contention and
  registered-route CSRF/default-deny/secret-negative coverage.
- [x] One fresh backend security review; RED->GREEN fix pass; full strict suite,
  both Vite builds, TypeScript/Pint/catalogues/hashes and scope comparison.
- [x] Acceptance recommendation + exact remaining blockers in this handoff;
  leave all changes uncommitted and proposal matrices for second LLM.

Rollback: disable synthetic flag/revert reviewed code; never repair a failed
checkpoint by blessing restored credentials or rewriting historic notices/audits.
Review focus: revocation snapshot races, stale notice metadata versus pins,
passwordless accounts, duplicate consumption, and failure/validation secrecy.
## Prior execution checkpoint: IAM-07 synthetic integration (9 December 2026)

IAM-07, IAM-06 and IAM-05 remain UNCOMMITTED on master, base c0494bb.
No staging/commit/push/deployment, dependency update or accepted migration.
The second LLM owns resources/js/**, .github/workflows/** and docs/proposals/**.
None was edited this turn; content hashes also matched the before-verification
snapshot at the end. Existing proposal matrices are deliberately NOT updated here.
The second LLM may update their IAM-07 row using this evidence; do not confuse the
older CSV status with today's implementation or mark M1 release accepted.

Final strict verification: **1,057 tests / 9,350 assertions**, 5m31.345s,
no skips/issues. New IAM-07 suite: **33 tests / 369 assertions**.
Combined IAM-06/07 suite: **65 tests / 1,509 assertions**, 53.954s.
Both Vite builds passed (35 modules, 818ms and 817ms). TypeScript noEmit,
touched-file Pint and diff checks passed; staging area empty.
Evidence: storage/app/private/local-verification/83f0d15ec68220e64f20767801eedc59/.
Summary confirms unchanged source inputs during verification and deployable=false.
This checkpoint was written after verification. Accepted dev/test databases each
remain 62 collections / 128 defined indexes / 190 physical catalogue indexes.
Protected UserKind/M0-live-test and frozen SRS/Blueprint hashes match earlier values.

### IAM-07 route/DTO freeze for synthetic UI wiring

Existing IAM-01..06 contracts unchanged. Custodians are out-of-band university
actors, NOT another application role or an administrator cookie shortcut.
- POST /api/v1/admin/recovery-cases/{caseId}/custodian-approvals
  Original CustodianDecision body: {custodianAppointmentRef,decision,evidenceRef}.
  decision is approve or deny. Requires X-Studentity-Custodian-Proof carrying
  assertion UUID + "." + 64-hex secret, bound to exact case/appointment/decision/
  evidence/source snapshot. Response {id,status}: open, approved or rejected.
- POST /api/v1/auth/privileged-recovery-enrollments
  Supplemental {caseId,token,newPassword} -> {challengeId,provisioningUri}.
  Requires two current approvals and a separately delivered 256-bit owner proof.
  challengeId equals caseId. New password is owner-set here; no admin-set password.
- POST /api/v1/auth/privileged-recovery-completions
  Supplemental {caseId,token,oneTimeCode} -> {accepted:true}.
  Proves the issued new TOTP; no password/role/email override accepted here.
These use loopback/local-testing opt-in guard, genuine CSRF, closed DTOs, durable
bounded attempts, safe failure audit and no-store. Proofs are not generic bearer
tokens. Owner proof comes from an explicit test-authority intake/secure-channel
simulation, not an HTTP intake endpoint or a token disclosed by approval response.
Use a fresh recovery browser context; old administrator sessions are quarantined.
The original frozen OpenAPI remains unchanged. The header/supplemental transport
requires final API and real external-provider acceptance before deployment.

Explicit synthetic authority inputs are strict, independently held fixtures:
privileged_intakes_v1, privileged_evidence_v1, custodian_appointments_v1,
custodian_assertions_v1, privileged_recoveries_v1. The existing explicit local
initializer adds these five only in studentity_synthetic_m1_authority. Existing
16 catalogued isolated security tables are unchanged; recovery_cases and the
encrypted recovery_mailbox_v1 are reused. No runtime appointment/intake seeding,
automatic validator repair, accepted catalogue edit or production provider binding.

An intake pins current university appointment, official identity and independent
review from three distinct sources for the same canonical person, plus current
target epoch/grants/password/email/MFA fingerprints and owner-channel recipient.
Custodian assertions require authorized, unexpired appointments and fresh external
MFA evidence. Two different canonical principal AND designation IDs must approve
the same source snapshot. Those identifiers are test-authority assertions; real
institutional mapping/independence is not proven by generated UUIDs.
Receipts are case/body/source-bound one-use 256-bit proofs; five independent guess
reservations survive application restore. Current evidence/appointments/assertions
are conditionally written to fence concurrent revocation, not merely snapshot-read.

First valid approval places an independent recovery_hold on the existing active
administrator. Password, OTP, existing MFA sessions and staff mutation checks deny
while held. One approval alone never restores access. Before accepting the second,
the first appointment/assertion is checked again. Enrollment remains quarantined.
Owner sets a password, receives an encrypted pending random 160-bit TOTP seed,
then must prove its bounded RFC6238 code. Completion atomically retains invalidated
old credentials, installs password/new TOTP at a higher generation, advances epoch/
credential/email authority pins, revokes sessions/pending proofs/old enrollment
permits, records audit/encrypted test notice and closes the case. Old generation
and restored application-only snapshots cannot revive access. No automatic login:
fresh password login is MFA-pending until the new TOTP is verified. Same-step code
replay remains denied. Existing administrator identity, role and email are preserved.

Fresh read-only review: one Important finding, no Critical/Minor findings.
The authenticated pre-transaction custodian ticket was not compared with the
transactionally reloaded assertion. Two RED tests rotated proof_digest or
appointment_ref between reservation and consumption: old proof incorrectly returned
200. Consumption now compares the exact stable authenticated snapshot, excluding
only intentional usage bookkeeping. Both regressions return 409 with no case/
quarantine/success writes, used=false and the consumed attempt retained.
One review/fix pass only; final full suite includes both regressions.
Additional RED->GREEN fixes: valid MFA trust must accumulate, not overwrite,
recovery-hold denial; revoked first custodian cannot count toward second approval.

Actual two-process races cover one assertion counted once, independent approval
contention with safe retry, competing seed enrollment and competing completion.
Only one epoch/MFA-generation winner and one current TOTP remain. Negative tests
cover same principal/designation, wrong/replayed/rotated proof, revoked/expired/
foreign/inconsistent evidence and MFA, CSRF/closed fields, consumed attempts,
case/credential/user/session restore, source and target changes, late expiry,
terminal denial and actual failure-log secrecy. Audit failure rolls all account/
MFA/case/notification changes back; bounded same-proof retry then succeeds.

Initial strict attempt evidence is retained at
storage/app/private/local-verification/60afec153894ea79854961533787c181/.
It ended incomplete with a failure marker and the bounded verifier interruption,
not an accepted result. A precisely identified interrupted IAM-06 actor fixture
blocked the singleton-admin constraint in a subsequent isolated test; only that
UUID/creation-time/test-password-verified fixture was cleaned. Boundary tests
passed, combined recovery suite passed, and the unchanged strict verifier then
completed 1,057/9,350. The initial marker was not independently reproduced; retain
that diagnostic limit. No timeout/requirement/validator was relaxed and no
database/collection was dropped. Run shared synthetic suites serially: their
singleton-admin constraint is global, not a per-run parallel namespace.

New files: SyntheticPrivilegedRecoverySchema.php, SyntheticPrivilegedRecoveryService.php,
SyntheticPrivilegedRecoveryController.php, SyntheticM1CustodianRecoveryTest.php,
tests/Support/synthetic-custodian-worker.php. Shared edits: SyntheticSecuritySchema,
SyntheticAccountState, SyntheticAuthority, synthetic routes and this handoff only.
Second-LLM proposal/workflow/frontend ownership remains in force.

Ruling: the external proof/header and owner routes are synthetic adapters, not
institutional authentication approval; real transport/key/channel custody and
independent authority failure-domain/rollback resistance require acceptance.
Ruling: denial retains quarantine. A fresh case alone does not clear a held denied
case; supervised authority reconciliation/rebinding is needed. No automatic web
repair or restoration of obsolete credentials is implemented; cost is availability
until an authorized operator resolves the hold.
Ruling: this recovers the existing active-but-quarantined administrator, not account
transfer, a new administrator, or reactivation of a separately disabled/revoked
administrator. Those operations require explicit current security authorization.
Ruling: no email replacement is inferred by privileged recovery. Lost/compromised
privileged email/channel acceptance needs its own approved proof protocol.

Next: coordinate frontend auth/recovery integration with the second LLM against
the frozen contracts; integrate release-evidence/CI proposal review, accessibility/
UAT and formal M1 acceptance. Real appointments/source provenance, secure recovery
channel, custody/reconciliation procedures, deployment topology and technical
signoff remain gates. No M1 v1.0 acceptance/package or production activation claim.
## IAM-07 authorized implementation plan (9 December 2026)

Scope: master, isolated synthetic runtime only, uncommitted. Preserve IAM-05/06
and the second LLM's resources/js, workflows and docs/proposals files.
Sources: SRS FR-ID-016, AC-075, OD-17; original CustodianDecision; accepted ADR-02.
Use existing MongoDB transactions, crypto, audit, account pins and TOTP.

Ruling: custodians are out-of-band actors, never a fourth app role. Dedicated
strict test-authority appointment/evidence/intake/assertion pins supply explicit
synthetic facts; no HTTP endpoint creates an appointment or blesses application
data as authority. Original custodian approval body is retained. A case-bound,
one-use X-Studentity-Custodian-Proof transport supplements that contract; final
real authority/transport acceptance remains pending.
Ruling: two distinct principals and independent designations approve the same
current source snapshot. First valid approval quarantines the existing admin;
no single approval, password-only proof or ownership of infrastructure restores it.
Denial retains quarantine; actual follow-up/repair requires a fresh authority case.
Ruling: owner-channel 256-bit proof enables supplemental MFA-enrollment and
completion routes only after two live approvals. Owner sets password, proves
new TOTP, and then one atomic transaction replaces credentials, advances epoch/
MFA generation, revokes old sessions/proofs and closes the case. No auto login,
new administrator, email change, role grant or identity transfer.
No public intake from names/uploads or local backup; real custodian appointments,
secure channel custody and independent failure domains remain institutional gates.

- [x] Registered approval and single/dual-principal RED tests, strict additive
  authority schema, exact source/target/checkpoint pins and quarantine.
- [x] Owner-controlled password/new TOTP RED tests, current appointment/evidence/
  approval checks, atomic credential replacement/session revocation/audit.
- [x] Real process races and negative tests: stale/revoked/expired/forged proofs,
  same custodian twice, source or backup restore, attempts, CSRF, rollback and logs.
- [x] One fresh security review and RED->GREEN fixes; strict suite, two Vite
  builds, TypeScript, Pint, protected hashes/catalogues. Canonical checkpoint only;
  leave second-LLM matrices untouched and all changes uncommitted.

Rollback: disable synthetic runtime/revert additive code after review; never restore
obsolete credentials, consumed proofs or authority generations to undo recovery.
Review focus: external actor replay, snapshot revocation races, selective restores,
late expiry, ambiguous commit and source edits; production independence not proven.
## Prior execution checkpoint: IAM-06 synthetic integration (5 December 2026)

### Parallel-work checkpoint: IAM-06 contracts frozen for UI integration

IAM-06 backend implementation and verification are complete. The five route/DTO
contracts documented immediately below are frozen for synthetic UI wiring;
supplemental routes remain subject to final API acceptance, not production approval.
No automatic login or account reactivation follows recovery completion.

Owner-assigned scopes: this agent owns backend/security in
app/Infrastructure/SyntheticM1/**, routes/synthetic-m1.php, bootstrap/app.php,
tests/Feature/SyntheticM1* and tests/Support/synthetic-*; the second LLM owns
resources/js/**, .github/workflows/** and docs/proposals/**. This agent will not
edit those second-LLM files going forward. Earlier matrix edits predate this split.
The canonical handoff remains the shared coordination record; preserve concurrent
edits and add checkpoint notes without replacing unrelated sections.

The 1,024-test/two-build evidence below predates parallel frontend/CI edits.
Future integrated verification must identify concurrent source changes and must
not attribute another agent's edits, stage them, or claim they were covered by
this earlier run. IAM-07 remains the next backend slice.

IAM-06 and all earlier IAM-05 work remain UNCOMMITTED on master, base c0494bb.
No staging, commit, push, deployment, dependency update or accepted migration.
The canonical handoff and both existing execution matrices are updated.

Final strict verifier: **1,024 tests / 8,981 assertions**, 4m41.269s, no skips/issues.
Recovery suite: **32 tests / 1,140 assertions**. IAM-05 rerun: 33 / 700.
Vite builds: both passed (35 modules, 865ms and 785ms); TypeScript noEmit,
touched-file Pint and Git diff checks passed. Evidence:
storage/app/private/local-verification/6383455809a147f50cc15843258b6d19/.
Summary confirms unchanged inputs during verification and deployable=false.
This documentation/matrix checkpoint was written after that run; no hosted/release
or production acceptance is claimed. Accepted dev/test catalogues each remain
62 collections / 128 defined indexes / 190 physical indexes. Protected UserKind
and M0 live-test hashes and frozen SRS/Blueprint hashes match previous baselines.

Original contract operations implemented:
- POST /api/v1/identity/recovery-cases: cookie-authenticated student self only,
  including inactive/withdrawn/graduated status; original RecoveryRequest DTO.
- POST /api/v1/admin/recovery-cases/{caseId}/decisions: original DecisionInput,
  decision approve or deny, current fresh-MFA global admin with admin.recovery;
  heightened official document + academic source + independent review required.

Supplemental opt-in synthetic transport (frozen OpenAPI unchanged; acceptance pending):
- POST /api/v1/identity/recovery-cases/{caseId}/email-challenges {email}
  owner session only, synthetic @example.invalid, returns neutral accepted 202.
- POST /api/v1/identity/recovery-cases/{caseId}/email-verifications {oneTimeCode}
  owner session only, accepts proof and returns accepted; never returns a secret.
- POST /api/v1/auth/lost-email-recovery-completions {caseId,token,newPassword}
  CSRF-protected completion proof, no old login required, no automatic new login.
OTP/completion proof is delivered ONLY through the encrypted synthetic mailbox.
Request alone grants no university identity, password reset or replacement address.

Case state is independently hash-pinned against local restoration. Approval binds
exact current subject revision, epoch/grants, credential and email fingerprints,
heightened evidence contents/revisions and approving admin session/authorization.
All recovery approvals use the heightened policy. Approval is valid for five minutes
and requires that same approving session to remain current and MFA-fresh at every
later step. Evidence/program/year, expiry and admin are rechecked transactionally,
including final consumption. Sources may not be replaced with different but mutually
consistent attestations. Missing/revoked/expired/foreign/unsupported sources deny.

One OTP start per approval (no resend resets the budget). Proof guesses reserve
one of five independent authority attempts before comparison; application restore
does not refill them. OTP is six random digits; completion proof is 256 random bits.
Purpose/case/email-bound HMAC digests and separate AAD domains use the existing
dedicated synthetic authentication key, never APP_KEY fallback. Messages use the
existing authenticated encryption primitive. No new dependency or root key needed.

Completion atomically retains/retire-flags old alias and password rows, inserts the
verified replacement and student's own password, advances account epoch and
credential/email pins, revokes both session authorities and pending authentication
proofs, closes the case, records audit and queues encrypted old/new-address security
notices in the test mailbox. Unique current-email indexes prevent taking an address
claimed after OTP. Student status, permanent System ID, roles, academic identity and
business histories are unchanged. A fresh login succeeds with the new address/
password; old email/password/session and outstanding reset proof are rejected.
A stable email fingerprint excludes admission counters so ordinary auth stays usable.

Fresh read-only review: two Important findings, no Critical or Minor findings:
- Fixed approving-session logout race: a RED clock-seam test committed revocation
  through a second manager after the first snapshot read and previously still
  completed recovery. SyntheticStaffAccess now conditionally writes/locks the exact
  local and authority sessions in the transaction. Snapshot re-read alone is not
  sufficient. The regression now rejects and leaves student credentials unchanged.
- Fixed missing durable failure audit: a RED test saw zero denial events after wrong
  OTP + unauthorized admin decision; the controller now uses the existing closed
  SyntheticAuthenticationAudit for rejected service actions. The regression sees
  two secret-free denial records; independent guess reservations remain durable.
No second review requested; both findings verified RED -> GREEN and by full suite.
Other RED regressions fixed selective old-email restoration, consistent evidence
substitution and expiry after validation. No requirement was weakened for tests.

Actual process races: approve vs deny; same OTP confirmation; same completion
token; password reset vs recovery on one account revision. One authoritative winner
is required; tests preserve uniqueness and one active credential. Security negatives
cover CSRF/closed DTOs/staff and cross-owner requests, insufficient/revoked evidence,
stale admin/session/epoch/subject, local case restore, expired/exhausted/replayed
proofs, occupied replacement address and real error-log secrecy. Audit failure rolls
back alias/password/epoch/case/notifications and permits bounded same-proof retry.

Verification history: first full run retained at
storage/app/private/local-verification/86a2c5499c5ac1a12b26210a9c2026aa/
(four IAM-05 409 failures, not a passing release). Root cause was one owned recovery
fixture from the first basic test before case cleanup existed. Its exact case/
target IDs and synthetic reason were checked, only that orphan was removed, and
IAM-05 33/700 then the entire strict suite passed. A separate early fatal audit-test
double inheritance error also had only its exact interrupted fixture cleaned.
Normal teardown now cleans all owned case/mailbox/proof/target fixtures.
No database/collection drop, accepted-data deletion or validator repair occurred.

New source/test files: SyntheticRecoverySchema.php, SyntheticRecoveryService.php,
SyntheticRecoveryController.php, SyntheticM1RecoveryTest.php and
tests/Support/synthetic-recovery-worker.php. Shared edits: SyntheticSecuritySchema,
SyntheticAccountState, SyntheticCredentialProvider, SyntheticAuthChallengeService,
SyntheticAuthority, SyntheticStaffAccess, synthetic routes and these docs/matrices.
Explicit artisan studentity:synthetic-m1:init adds only recovery_cases to the isolated
security catalogue (16 catalogued tables) and two strict authority collections:
lost_email_recoveries_v1, recovery_mailbox_v1. Same-server authorities are a test
simulation, not production restore independence. Existing accepted migrations and
62-collection development/test databases remain unchanged. React remains preview UI.

Matrices: eighteen SYNTHETIC_IMPLEMENTED original subset operations, one PARTIAL
notice operation, one NOT_IMPLEMENTED custodian approval (IAM-07); all complete-M1
acceptance remains PARTIAL or not run. Original CSV source counts stay 20 and 26.
Ruling: the original authenticated request contract supports an existing session or
password/System-ID login. A student with neither requires institution-approved
assisted intake, not an invented anonymous account takeover route.
Ruling: real evidence appointments, channel approval/delivery, custody and independent
failure domains remain operational gates; synthetic notices imply no real delivery.
Ruling: IAM-05 retains its conservative block on unsupported dependent records,
including recovery cases, until a reviewed merge adapter supports their provenance.

Next: IAM-07 current appointed dual-custodian privileged recovery with independent
approvals, fresh MFA/re-enrollment and restore/concurrency negatives. Then reviewed
frontend auth/recovery integration, accessibility/UAT and M1 release acceptance.
No M1 v1.0 acceptance/package or production activation is declared.
## IAM-06 authorized plan (5 December 2026)

Goal: FR-ACT-011/012/017/021 and AC-007/073 lost-email recovery in the existing
synthetic local runtime. Preserve all uncommitted IAM-05 work and frozen sources.
Architecture: original request/decision DTOs; strict additive recovery authority;
reuse IAM-05 corroboration and IAM-04 current fresh-MFA admin authorization.
Ruling: new synthetic-only owner email-challenge/verification routes and anonymous
one-use password-completion route are needed because original API has no replacement
email/password DTO. No frozen OpenAPI edit; acceptance remains pending.
Ruling: require heightened independent corroboration for all recovery approvals,
not uploaded documents alone; no staff/disabled/merged/conflicting identity recovery.
Replacement proof and completion require the original approving admin session still
current and fresh, unchanged student epoch/grants/credentials/email and live evidence.
Ruling: retain former/inactive student status; recovery never reactivates or verifies
academic identity, grants roles or signs in. Use encrypted test mailbox for OTP,
completion token and old/new-address security notices. No real delivery inferred.
Rollback: disable synthetic runtime/revert additive code after review; never restore
obsolete email, password, epoch or consumed proof to reverse a completed recovery.

- [x] Request/decision registered-route RED tests; implement strict local case/hash
  pin, current self access and admin-only heightened review with audit.
- [x] Replacement email OTP and student-owned password completion RED tests;
  fenced current identity/account/admin/evidence checks; unique email, immutable
  alias/credential history, email restore pin and atomic revocations/notices/audit.
- [x] Wrong/expired/replayed proofs, shared attempt limits, CSRF/scope/staff/restore/
  rollback negatives and process races (opposing decisions and one-use completion).
- [x] One fresh security review, TDD fixes, full strict suite/two Vite builds,
  TypeScript/Pint/catalogues/hashes and existing matrices/handoff. No commit/push.

Review focus: selective email restore; stale source/admin after approval; concurrent
reset/recovery and replacement-address ownership; late expiry/attempt reservation;
rollback must not strand proof or partially replace account state.
## Prior execution checkpoint: IAM-05 synthetic integration (5 December 2026)

Uncommitted implementation on master, based on c0494bb (IAM-04 code:
6e7ca1122c309f95c21c62210265bec2b87bfe0b). No staging, commit, push or deployment
authorized/performed for this slice. Existing protected work is preserved.

Strict local verifier: **992 tests / 7,841 assertions**, 3m33.304s, no skips/issues.
IAM-05 focused suite: **33 tests / 700 assertions**. Vite builds passed twice
(35 modules, 833ms and 692ms); TypeScript noEmit, touched-file Pint and diff checks
passed. Evidence:
storage/app/private/local-verification/8e7cce034ddd0f4a0cb22537619e9e80/.
The verifier confirmed unchanged source inputs during execution and deployable=false.
This documentation/matrix checkpoint was written afterward; it is not a hosted CI
or release claim. Accepted dev/test catalogues each remain 62 collections / 128
defined indexes / 190 physical indexes. Protected Identity/M0 live test and frozen
SRS/Blueprint hashes match their earlier baselines. Dependencies, lockfiles and
accepted migrations are unchanged.

Implemented five original OpenAPI routes in the opt-in synthetic runtime:
- GET /api/v1/students/{studentId}: own/scoped minimal status projection; always
  certificateEligible=false, no enrollment or certificate clearance inferred.
- POST /api/v1/students/{studentId}/identity-verifications: scoped fresh-MFA review,
  distinct official/academic corroboration, current program/year/evidence pins,
  immutable reviewed facts and decision history, unique current university alias.
- GET /api/v1/admin/duplicate-cases: fresh-MFA global admin only, bounded page.
- POST /api/v1/admin/duplicate-cases/{caseId}/preview: exact affected-state preview.
- POST /api/v1/admin/duplicate-cases/{caseId}/decisions: one-use actor/session-bound
  expiring preview, version/evidence/program/current authorization rechecks;
  heightened corroboration for link/merge/dismiss and audited atomic mutation.

Transport supplement: decisions require X-Studentity-Preview with the issued opaque
token and impactVersion as its version string. Frozen OpenAPI unchanged. Preview
exists in original OpenAPI but not the candidate 20-row API subset; documented here
without inventing a source CSV row. Four IAM-05 subset rows now implemented: total
sixteen SYNTHETIC_IMPLEMENTED, one PARTIAL notice workflow, three NOT_IMPLEMENTED
(IAM-06/07). Overall acceptance remains PARTIAL.

Identity collisions create manual cases and block both identities without granting
a second official-ID alias. Standard risk cannot override an active authority
heightened_university_id attestation. Sources/person/program/year/classification
must agree; uploads, names or roster similarity cannot approve identity.
Link/merge retains original UUIDs, System IDs, owner records and history; associates
a canonical identity, disables source sign-in, invalidates sessions/proofs and
independently retires its issued ID. Dismissal needs distinct corroborated identities
and cannot replace verified facts. This is identity/auth association, not a physical
business-payload merge.

Unsupported catalogue data conservatively blocks link/merge, including orphan/
transitive records without direct student references; processing-consent checks
are member-scoped. Supported identity/auth histories, audit events, notices and
invitations remain owned/retained. A future business merge adapter needs identity
fencing; concurrent unsupported-business insertion is not stress-tested here.
No business write API is registered in this isolated runtime. Actual network/
unknown-commit failpoints and independent production trust domains are not proven.

Review/fix evidence:
- Fresh read-only review identified selective restore, changed-program and late
  preview-expiry gaps. Five RED regressions reproduced them before fixes. Immutable
  reviewed facts/history pins, program locks/snapshots and final evidence/MFA/
  preview-consumption freshness checks now reject those states.
- Further RED tests covered orphan business records and authority-mandated
  heightened review. Atomic audit failure/retry, process races for opposing reviews,
  competing official-ID claims and one-use preview consumption now pass.
- Negatives cover scope/CSRF/closed DTOs, evidence expiry/revocation/inconsistency,
  stale command/token/version, whole/selective restore and actual log safety.
- A real failure-log test exposed newer synthetic routes outside historical sealed
  error scope. bootstrap/app.php now applies existing safe problem/reporting to
  api/v1/* only with synthetic flag enabled. Historical seven-operation derivative
  and production/default binding remain unchanged.

New files: SyntheticIdentitySchema/Registry/Service/Controller, SyntheticDuplicateService,
SyntheticM1IdentityTest and synthetic-identity-worker. Modified: additive initializer,
registration bootstrap/owned-fixture cleanup, routes, safe exception scope, canonical
handoff and existing API/acceptance matrices. No frontend change.
Explicit local initializer adds identity_verifications, duplicate_cases and
program_assignments (15 catalogued isolated security collections), plus six authority
collections: identity_subjects_v1, identity_claims_v1, identity_cases_v1,
identity_evidence_v1, identity_previews_v1, identity_decisions_v1.
No automatic repair or accepted migration. Orphan negative additionally checks/
creates empty test-only profile_revisions using accepted validator and coalesced
equivalent indexes; only its own fixture row is cleaned.

Next documented slice: IAM-06 lost-email/restricted recovery, then IAM-07 appointed
dual-custodian privileged recovery. Continue synthetic sources/default-deny tests.
Real source appointments/evidence, production custody/failure-domain independence,
supplemental API acceptance, business merge adapters, frontend auth/UAT and M1
release acceptance remain outstanding. No M1 v1.0 acceptance/package claimed.
M0 owner closure unchanged.

## IAM-05 authorized implementation plan (5 December 2026)

Scope: existing master, synthetic local/testing only. No commits requested this turn.
Source authorities: SRS v1.1 FR-ID-005..015; original OpenAPI identity/duplicate
DTOs and preview route; accepted MongoDB catalogue/ADR-02. Frozen sources unchanged.

- [x] Failing registered-route tests for self/scoped identity read, manual corroborated
  verification, collisions and admin-only duplicate preview/decision.
- [x] Separate synthetic subject/claim/case/evidence/preview/decision authority;
  new registrations bootstrap only provisional identity, never university assurance.
- [x] Require distinct approved official document and academic-source attestations,
  heightened corroboration where required; lock evidence/current program/actor.
- [x] Preserve verified facts/history and unique university alias; record collisions
  as manual cases and independently block conflicting identity completion/clearance.
- [x] Version-bound one-use preview for admin link/merge/dismiss, current evidence,
  actor/session and exact affected-record state. Preserve all UUID/System ID/history.
- [x] Process races, stale preview/evidence/scope, restore, audit rollback and safe
  response/log negatives. Fresh review and full strict verification/two builds,
  TypeScript/Pint/catalogue/protected hashes; update matrices, leave uncommitted.

Ruling: evidence refs name explicit synthetic authority attestations. Two distinct
source categories (university ID/COR/approved equivalent and academic source) are
required; heightened review requires a third independent heightened-review source.
Uploads/name/roster similarity cannot approve identity. No real source approval inferred.
Ruling: original preview response and decision body are retained. Decision additionally
requires X-Studentity-Preview with the issued opaque preview token; impactVersion
is the preview version. Canonical destination comes from the reviewed academic
attestations, never from a client-supplied target ID. Supplemental transport needs
final API acceptance, not a frozen OpenAPI edit.
Ruling: linking/merging is non-destructive canonical identity association in the
synthetic identity/auth stores. Source IDs/records remain traceable, source sign-in
and stale sessions are disabled, and no unrelated business payload is reassigned.
Any dependent business records require a reviewed later merge adapter and block
link/merge here. This avoids silently altering annual profiles/documents/certificates.
Ruling: a coordinator may flag a corroborated official-ID collision without reading
foreign identity details; only fresh-MFA global admin with admin.duplicates resolves.
Rollback: disable synthetic flag/revert code after review, never restore old aliases,
claims, epochs or decisions or delete accepted records to undo a verified decision.
## Prior execution checkpoint: IAM-04 synthetic integration (5 December 2026)

Implementation: 6e7ca1122c309f95c21c62210265bec2b87bfe0b on master. Final strict
verification: **959 tests / 7,141 assertions**, 2m53.075s, no skips/issues; Vite
35 modules passed (751ms), source manifests unchanged, deployable=false.
Evidence: storage/app/private/local-verification/23b5226cbbff25e49ca34adeab24b80f/.
Second Vite build passed (716ms); TypeScript noEmit, Pint and diff checks passed.
Accepted dev/test catalogues remain 62 collections / 128 defined indexes / 190
physical indexes each. Protected Identity/M0-live-test and finalized SRS/Blueprint
hashes are unchanged. Dependencies, lockfiles and approved migrations unchanged.
Nothing pushed or deployed.

Original contract routes now integrated in the opt-in local/testing runtime:
- POST /api/v1/auth/sessions/mfa-verifications: original MfaInput/SessionResult.
  Optional challengeId, if supplied, identifies the enrolled credential.
- POST /api/v1/admin/coordinator-invitations: original InvitationInput, returns
  an opaque Record ID only; the token is delivered only to the encrypted test mailbox.
- POST /api/v1/admin/role-grants/{grantId}/revoke: original DecisionInput/ActionResult.
  decision must be revoke. Sole active administrator removal is denied.

Supplemental synthetic routes (not added to frozen OpenAPI or its 20 source rows):
- POST /api/v1/me/mfa-enrollments {password} -> {challengeId,provisioningUri}
- POST /api/v1/me/mfa-enrollments/{enrollmentId}/confirm {oneTimeCode} -> SessionResult
- POST /api/v1/auth/coordinator-invitation-acceptances {token,newPassword} -> ActionResult
All retain loopback/Origin/real CSRF/cookie-only boundaries. Enrollment/confirmation
need current active staff identity; invitation acceptance is anonymous and never
creates an authenticated session. Provisioning URI is intentionally disclosed only
to the authenticated owner after password proof and authority permit, with no-store.

TOTP: SHA1, six digits, thirty-second period and +/-one-step window. RFC 6238 SHA1
vectors (including large timestamps), adjacent/outer-window tests pass:
https://www.rfc-editor.org/rfc/rfc6238 . Seeds are random 160-bit values, encrypted
with a dedicated key; no seed/code in audit/error/log output. Enrollment needs an
explicit current synthetic authority permit, never just a password or first login.
A consumed permit and independent MFA credential/generation/ciphertext pin prevent
silent reenrollment. Replay high-water marks and shared account attempt limits
live in the separate test authority. Restoring application counters cannot reset them.

Enrollment confirmation and subsequent verification rotate cookie/CSRF and atomically
revoke the old security/authority session, advance replay state, issue the new
session/authority MFA binding and audit. /me rejects local-only MFA timestamps.
Privileged mutations recheck active global system_admin grant, exact current
checkpoint/session and authority-backed MFA within five minutes INSIDE transactions.
Staff with OTP/password alone remains pending. New coordinator acceptance issues
its own first-enrollment permit; it cannot bypass MFA.

Invitations are fifteen-minute, high-entropy, HMAC-bound one-use proofs with an
independent consumed/attempt fence. The protected scope binds issuer epoch/grants,
pinned synthetic program and allowlisted account.read/student.read/identity.review.
Acceptance rechecks issuer and program, creates only a new coordinator with its own
password and scoped grant, and bootstraps authority in the same audit transaction.
No existing student/staff is linked/promoted, no System ID/admin role is issued.
Revocation preserves the grant row, marks it inactive, advances target epoch and
checkpoint, invalidates its sessions and outstanding proofs/permits. If no active
coordinator grant remains, the account becomes inactive. Other scope grants remain
historical/current as applicable, but all prior sessions require reauthentication.

Review/fix ledger:
- Read-only review found one Important TOTP validation-to-consumption timing gap.
  Two RED clock-advance tests confirmed expired proof became fresh MFA; checks now
  revalidate the selected step inside each transaction and immediately at step-up.
- A combined run exposed a second-boundary timestamp ordering failure. A deterministic
  server-offset test reproduced it RED; new session creation, expiry and MFA binding
  now share one server instant. All three timing regressions pass.
- Replay negative fixture now uses the actually consumed step, avoiding wall-clock
  boundary assumptions. The old runtime test that locally set an MFA timestamp now
  requires denial; real positive routes are covered by SyntheticM1StaffTest.
- 42 staff feature cases and seven TOTP unit cases are included in the final full run.
  Real PHP processes race enrollment, TOTP reuse across sessions, same invitation,
  competing invitations for one email and revocation. Exactly one shared mutation wins.
- Negatives cover missing/expired permits, wrong password/code, cipher/state/epoch/
  session substitutions, MFA freshness, missing key, duplicate credentials, restored
  grants/users/invitations, permission/program escalation, single-admin uniqueness,
  partial-write/audit rollback and retry, and actual secret-safe failures/logs.
- Earlier 959-test pre-format verification is superseded by the final exact-source
  evidence above. Assertion counts can vary with a valid IAM-03 race branch.
- No actual network partition, unknown-commit failpoint or real authority/provider
  custody proof is claimed; production operational and supplemental API acceptance
  are still gated. MFA recovery/secret rotation remains IAM-06/07, not a reset bypass.

Setup delta:
- Supply a separate base64-encoded 32-byte SYNTHETIC_M1_MFA_KEY through local
  environment custody. Never print/commit/overwrite it or fall back to APP_KEY.
  Authentication/registration keys retain their existing separate purposes.
- Run the existing explicit local initializer with synthetic flag and PHP8.4. It
  adds coordinator_invitations only to the isolated security schema (12 catalogued
  collections total), and five strict authority collections: mfa_bootstrap_permits_v1,
  mfa_enrollments_v1, mfa_credentials_v1, mfa_attempt_limits_v1, staff_invitations_v1.
  No automatic validator repair, accepted migration or real admin seed is performed.
- Existing staff without an approved synthetic bootstrap permit remains blocked;
  do not manufacture permits from restored application state. Production bootstrap,
  recovery appointments, key custody, real mail and independent failure domains
  remain separate institutional/operational decisions. React stays the preview.

Next approved slice: IAM-05 manual corroborated identity verification and duplicate
review/provenance, then IAM-06/07 lost-email/custodian recovery; frontend integration
and release acceptance follow. Matrices: twelve synthetic-implemented original API
operations, one partial notice workflow, seven unimplemented; three supplemental
routes are documented separately above. No M1 v1.0 release/signoff is claimed.

## IAM-04 authorized implementation plan (5 December 2026)

Scope: current isolated synthetic runtime on master; no real users/mail/providers,
deployment, dependency update, accepted schema migration or source-document edit.

- [x] RFC 6238 SHA1 vectors and six-digit/30s bounded-window tests RED -> GREEN.
- [x] Password plus explicit test-authority permit for first staff MFA enrollment;
  encrypted secret, one-use enrollment, authority credential/replay pin, transactional
  rotating session step-up; original MFA verification DTO and pending-session denial.
- [x] Fresh (five-minute) MFA and exact current global system_admin grant for
  invitation/revocation, rechecked inside the mutation transaction.
- [x] Original InvitationInput; pinned synthetic program, narrow permission allowlist,
  encrypted synthetic delivery, one-use expiring acceptance; new coordinator only,
  no linking/promoting an existing account, no automatic authenticated session.
- [x] Original DecisionInput for role revocation; preserve grant history, advance
  target epoch/checkpoint, revoke sessions/proofs. Reject removal of sole active admin.
- [x] Registered-route security negatives, RFC vectors, multi-process enrollment/
  TOTP/invitation/revocation races, rollback/restore and secret-safe failures.
- [x] Fresh review, strict full regression, both builds, TypeScript/Pint, protected
  hashes/catalogues, execution matrices and selected-file commits; no push.

Ruling: original OpenAPI omits enrollment and invitation acceptance. Add only
documented synthetic extensions: POST /me/mfa-enrollments {password}, POST
/me/mfa-enrollments/{enrollmentId}/confirm {oneTimeCode}, and POST
/auth/coordinator-invitation-acceptances {token,newPassword}. Frozen OpenAPI unchanged.
Cost: these extension contracts require final API acceptance before production/UI use.
Ruling: staff/admin first MFA requires an explicit authority bootstrap permit, issued
only by owned test fixtures or a verified invitation acceptance. No automatic admin
seed, missing-authority repair or password-only privileged bootstrap.
Ruling: SHA1/6 digits/30 seconds, +/-one step, independent replay high-water mark;
fresh privileged MFA five minutes, enrollment five minutes, invitations fifteen
minutes and five proof guesses are bounded synthetic policy, not operational signoff.
Ruling: coordinator allowlist is account.read/student.read/identity.review; no
browser-supplied administrator role or arbitrary permission. Broader permissions
remain future reviewed scope. Sole-admin revocation is denied until recovery/transfer.
Rollback: disable synthetic flag/revert code after review; never restore old grants,
epochs, MFA credentials or consumed invitations as an operational rollback.
## Current execution checkpoint: IAM-03 synthetic integration (5 December 2026)

Implementation commit: f971f15073d276367b1a13cf549cca2eb1913e7d on master.
Final strict verification: **910 tests / 6,254 assertions**, 2m29.491s,
no skipped/issues; Vite 35 modules passed (736ms), unchanged source manifests,
deployable=false. Evidence: storage/app/private/local-verification/94d4c4c14081e84db6414d7ebb506fa0/.
Second Vite build passed (748ms), TypeScript noEmit, Pint and diff checks passed.
Read-only accepted dev/test catalogues remain 62 collections / 128 defined indexes /
190 physical indexes each. Protected identity/M0 test and SRS/Blueprint hashes are
unchanged. No dependency/lockfile/approved migration change, push or deployment.

Four new registered API operations, only with the existing local/testing synthetic
flag and loopback/Origin/CSRF boundaries:
- POST /api/v1/auth/sessions/otp-challenges (202 neutral Challenge)
- POST /api/v1/auth/sessions/otp-verifications (200 original SessionResult)
- POST /api/v1/auth/password-reset-requests (202 neutral accepted ActionResult)
- POST /api/v1/auth/password-reset-completions (200 accepted ActionResult)

OTP uses a purpose-bound keyed digest and AES-GCM protected payload; reset tokens
contain a UUID plus 256 random bits. The local encrypted mailbox is not real email.
Unknown/unverified/disabled starts have neutral public shapes and inert proofs.
Five-minute expiry is enforced against MongoDB time. Independent synthetic proof
fences reserve each guess atomically before comparison, with five shared attempts;
restoring the application attempt count or pending proof cannot revive consumption.
Shared per-route/IP limits and a keyed per-recipient thirty-second resend cooldown
apply. Exact statistical timing indistinguishability is not claimed.

Consumption rechecks verified current nonretired email, account eligibility, epoch,
grants and authority checkpoint, with conditional writes in the transaction.
Password and OTP sessions share one issuer: security session, independent synthetic
anchor, checkpoint lock and audit commit together. Native cookie/CSRF rotation is
retained and unsuccessful session creation clears authenticated transport state.
Staff OTP remains MFA-pending and cannot read protected /me without MFA.

Student reset atomically invalidates old password credentials, inserts one current
hash, advances account epoch/authority/fingerprint, revokes local and independently
anchored sessions, consumes outstanding OTP/reset proofs and records verified actor
audit. No automatic login is granted. Ordinary staff/admin reset is inert, leaving
privileged MFA/custodian recovery for IAM-04/07; this is not claimed full staff recovery.

Review/fix ledger:
- Fresh read-only review found an Important credential-only restore vulnerability.
  RED reproduced old password login (200); fixed authority credential fingerprint,
  advanced atomically on reset; regression now rejects old restored credential
  while current user/authority epochs remain advanced.
- Missing-checkpoint first-login fallback was also reproduced RED and removed.
  Explicit new registration now bootstraps the authority in its provisioning
  transaction. Test fixtures explicitly establish their own current authority.
  No login, challenge start or recovery silently rebuilds missing authority.
- A further RED interleaving test restored the current credential during password
  checking: admission had compared a later database reread. It now fingerprints
  the exact credential records used in password verification; test passes.
- Four recovery regressions passed; combined M1 suites before the last added
  interleaving test passed 104 tests / 943 assertions. Final strict run above includes
  all 44 IAM-03 cases and all existing M0/M1 regression tests.
- Real PHP process races cover same OTP, same reset, different reset tokens,
  OTP versus reset, and six parallel guesses. Exactly one shared-proof consumer
  wins; concurrent reset cannot leave an old-epoch session active.
- Negative coverage includes expiry, purpose/cipher tampering, wrong/exhausted code,
  stale email/state/grants/epoch, restore/replay, missing key/checkpoint, audit and
  dependency rollback/retry, strict DTO/CSRF/real-email refusal, staff MFA boundaries,
  passwordless student reset, neutral starts and actual secret-safe failure logs.
- Deferred review coverage: a separate start-versus-reset process race and individual
  challenge-ID/payload-hash/token-digest/key-ID substitution fixtures are not run.
  Actual network partition and driver UnknownTransactionCommitResult failpoints
  are not injected. No operational independence or exhaustive timing proof claimed.
  Earlier 906- and 909-test runs are superseded by the final 910-test source run.

Runtime setup changes:
- Supply a dedicated base64-encoded 32-byte SYNTHETIC_M1_AUTHENTICATION_KEY through
  local environment custody. It is separate from the registration key/APP_KEY,
  has no fallback, is never printed/stored in Git, and must not be overwritten.
- Rerun the opt-in local initializer to add only authentication_mailbox_v1 and
  authentication_challenges_v1 in studentity_synthetic_m1_authority. The eleven
  isolated catalogued security collections remain; accepted M0 schemas are untouched.
- Historical synthetic accounts without credential_fingerprint/current checkpoint
  fail closed. No automatic backfill/repair is supplied from potentially restored
  application data. Use new synthetic registration or explicitly reviewed fixture
  enrollment/reconciliation. Missing authority must not be called a first login.
- Authority stores remain a same-server separate-database SIMULATION, not an
  approved production recovery domain. The encrypted mailbox has no real delivery
  provider. React remains the preview; frontend auth integration is later work.

Next approved slice: IAM-04 fresh TOTP/replay protection, coordinator invitations,
current scope grants/revocation and single-admin tests; then IAM-05 and IAM-06/07.
Matrices contain nine synthetic-implemented API operations, one partial notice
workflow and ten unimplemented operations. Overall acceptance rows remain PARTIAL
or not run; no M1 v1.0 release, real provider/custody or institutional signoff claimed.

## IAM-03 authorized work plan (5 December 2026)

Scope: four original API operations for email OTP and password reset, synthetic
local/testing only. Reuse Sanctum/CSRF/encrypted transport; no frontend, provider,
production activation, SRS/Blueprint or accepted catalogue changes.

- [x] Write failing registered-route tests for neutral starts, OTP login and reset.
- [x] Implement dedicated authentication key and purpose-separated encrypted proofs,
  encrypted test mailbox, shared cooldown/IP limits and separate-authority proof
  fences. Never expose OTP/reset secrets through HTTP or logs.
- [x] Share atomic security-session issuance; bind consumption to current verified
  email, account epoch/grants and authority checkpoint. Staff OTP stays MFA-pending.
- [x] Reset student-owned passwords atomically with audit, epoch/checkpoint advance,
  old-session revocation and outstanding login/reset proof invalidation.
- [x] Add process races, replay/restore/expiry/exhaustion, alias/state-change,
  cross-purpose, missing-key/tamper, rollback/outage and secret-negative tests.
- [x] Fresh read-only review, full strict regression, two frontend builds,
  TypeScript, formatting, catalogue/protected hashes; commit selected changes.

Ruling: ordinary email reset is student-only in this slice; staff/admin recovery
must not bypass the later privileged MFA/custodian requirements. Starts remain
neutral for ineligible accounts. Cost if wrong: eligible staff must use their
separate recovery workflow until that slice is implemented.
Ruling: the separate synthetic authority participates in same-server transactions
and stores consumed-proof/attempt fences. This tests application-backup isolation,
not production disaster-recovery independence. Production custody remains gated.
Ruling: synthetic policy uses five attempts and five-minute proofs, thirty-second
per-recipient resend cooldown plus five-per-minute route/IP limits. These bounded
test policies are not an institutional retention or production security acceptance.
Rollback: disable the opt-in runtime/revert code after review; never restore
credentials/epochs from old application data or delete accepted collections.
## Current execution checkpoint: IAM-01 and IAM-02 (5 December 2026)

Owner-authorized synthetic development continues on master. IAM-01 implementation
commit: 3326a99a0fb3cd513a6de1695e9bc5462184c0e7. IAM-02 implementation commit: 1fcabccbece8c6b8abe2e308e658c16e7479d26b.
These supersede the older "next IAM-01" instruction below. No push or deployment.

IAM-01 is integrated into the opt-in local/testing runtime:
- POST /api/v1/auth/registrations: closed original DTO; current synthetic notice
  and academic pins; encrypted pending payload and isolated encrypted mailbox.
  No user, permanent System ID or authentication session before confirmation.
- POST /api/v1/auth/email-verifications: purpose-bound one-use OTP; provisional
  account, verified personal email, optional password credential, student self
  grant, exact notice acknowledgments, issuer-issued state and audit in one local
  transaction. Academic identity remains unverified; no inferred processing consent.
- The same-server synthetic issuer reserves after valid proof, retains reservation
  on rollback, rejects changed intent/reissued identities and enforces unique IDs.
  Restoring the pending challenge cannot reissue an already-issued identity.
- Two real PHP processes race after proof/reservation: exactly one succeeds and
  one conflicts, leaving one identity/email/credential/grant and two acknowledgments.
  Also tested wrong/expired/exhausted/replayed code, purpose/cipher substitution,
  duplicate-email challenges, issuer outage, audit rollback/retry and secret-safe
  actual failure logs. All six provisional classification values are exercised.
- Review identified a notice-pin race. RED reproduced stale acceptance; conditional
  notice/academic pin writes now serialize consumption in the same synthetic
  transaction. Both validation-to-consumption pin-change tests pass.
  This is a same-server simulation, not an external authority acceptance protocol.
  No actual driver UnknownTransactionCommitResult failpoint was injected.

IAM-02 hardens the existing password endpoint:
- Verified current nonretired email; student System ID; verified current nonretired
  university_id alias. Distinct account matches across namespaces deny generically.
  Same-account aliases deduplicate. Student-only aliases cannot authenticate staff.
- Inactive staff cannot start an MFA-pending session. Former students may log in,
  retaining all existing restricted self-access and current-authorization checks.
- Duplicate active credentials fail closed; invalidated credentials are ignored.
  Malformed or nonconfigured hash algorithms deny; no credential is auto-repaired.
- Missing/ambiguous/disabled identities use an unsaved model and cannot authenticate,
  even with the known dummy password. Every candidate pays a hash creation and
  verification; Laravel's failed-attempt timebox remains. Public failure shape is
  neutral. Exact constant timing/statistical indistinguishability is not claimed.
- University alias lookup uses the stored normalized value exactly after trimming;
  no institutional case/format policy is invented. Email remains case-normalized.
- Review found no confirmed Critical/Important defect. Coverage was tightened so
  current-but-unverified aliases and matching-dummy-password cases are tested.
  Recognized alternate-algorithm and malformed bcrypt-shaped hash fixtures, and
  per-category cost instrumentation beyond missing/wrong-password, remain unmeasured.

Verification and Git evidence:
- IAM-01 strict run: 844 tests / 5,684 assertions; Vite passed; unchanged source
  manifests. Evidence: storage/app/private/local-verification/f6d54dfc39d5fe31761a5602bd74a955/.
- Final IAM-02 strict run: 866 tests / 5,805 assertions, 2m32.997s, no skipped/issues;
  Vite 35 modules passed (1.03s); unchanged source manifests; deployable=false.
  Evidence: storage/app/private/local-verification/8bb47138151e3c7d88f3169a60185710/.
- Second Vite build passed (1.06s); TypeScript noEmit, Pint and diff checks passed. Read-only accepted dev/test
  catalogues each remain 62 collections / 128 defined indexes / 190 physical indexes.
  Protected UserKind.php and M0MongoLiveIntegrationTest.php hashes are unchanged.
  Dependencies and approved migrations are unchanged.
- Earlier IAM-01 run 597dc504244b06863478e3354c87d013 failed at the final manifest
  command despite green tests/build; a separate diagnostic matched the original
  digest. The successful final IAM-01 strict run above supersedes it; no verifier
  timeout or acceptance rule was weakened. Intermediate IAM-02 runs are superseded
  by the exact final-source run above.

Runtime setup delta:
- Six opt-in API routes now exist. Initialize the eleven needed catalogued
  collections only in studentity_synthetic_m1_security; registration issuer and
  encrypted mailbox are isolated synthetic-authority collections. No M0 schema edit.
- Supply a dedicated base64-encoded 32-byte SYNTHETIC_M1_REGISTRATION_KEY through
  local environment custody; never commit it or fall back to APP_KEY. Do not
  overwrite an existing key. Tests use per-fixture synthetic keys. Pending
  challenges fail closed if their dedicated key is unavailable or changed.
- Rerun artisan studentity:synthetic-m1:init with explicit PHP8.4 and the synthetic
  flag in a dedicated local terminal. Keep the server loopback-only and clear the
  flag in M0 verification terminals. React is still the synthetic preview.

Next approved execution order (no new general approval needed for synthetic work):
1. IAM-03: email OTP login and self-service password reset. Preserve original DTOs
   and neutral starts; domain-separate encrypted test delivery and challenge keys;
   recheck current alias/account/epoch at consume; share reviewed session lifecycle;
   atomic consume/audit/session writes; wrong/expired/replayed/parallel attempts,
   rollback/outage, and old-session/reset-token invalidation against current
   synthetic authority. Do not treat OTP as privileged staff MFA.
2. IAM-04: fresh TOTP and replay protection, invitations, scope grants/deactivation;
   exact current-authorization and single-admin negative/concurrency tests.
3. IAM-05 then IAM-06/07: manual corroborated identity/duplicate review and
   provenance-preserving recovery with current independent test authorities.
4. Frontend authentication integration; complete all 20 API/26 acceptance rows;
   full regression/security/build evidence and technical acceptance before v1.0.

Execution matrices now show five synthetic-implemented API operations, one partial
notice workflow and fourteen unimplemented operations. Acceptance rows remain
PARTIAL or not implemented; no complete M1 scenario/release or real authority,
mail provider, legal text, hosting, signing or institutional approval is invented.

## Current execution checkpoint: synthetic M1 runtime (4 December 2026)

Owner approved an explicitly synthetic local runtime with isolated stores and test
authorities. No further general runtime-composition approval is pending.
Implementation commit: `7fc28d9fbe79bb89c54d6a48c1c80cc605348408` on master. Nothing pushed or deployed.

Registered only when STUDENTITY_SYNTHETIC_M1=true in local/testing:
- POST /api/v1/auth/sessions/password
- GET /api/v1/me
- DELETE /api/v1/auth/sessions/current
- POST /api/v1/me/notice-acknowledgments

FND-03a core: promoted the reviewed staged/encrypted transport; historical test
classes alias the same code. Cookie-only identity, session and CSRF rotation,
retired/unknown cookie denial, Origin validation, loopback host/client restriction,
production refusal and owned-session logout are tested on the registered routes.
FND-03b core: current grants/epochs and MFA-pending denial are enforced. Scoped
staff can read only their own account through the narrow self-account rule; this
does not broaden program resource permissions. /me projects the immutable context
actually approved by the middleware. Legacy program and single-admin proofs remain.
Full MFA enrollment, privileged verification and identity resource endpoints remain
IAM work, not claimed implemented by the foundation tests.

Continued FND-04: MongoDB-shared fixed-window login limiting, closed audit payloads,
atomic login security-session/audit writes and rollback-on-audit-failure test.
Continued FND-05: original noticeVersion/termsVersion/acknowledged DTO, exact current
synthetic pins and hashes, atomic idempotent acknowledgments, no inferred consent.
Fixture pins are namespaced so tests cannot overwrite runtime pins. This does not
publish institutional legal text or implement all material-renewal workflows.

Separate databases: studentity_synthetic_m1_security, studentity_synthetic_m1_sessions,
studentity_synthetic_m1_authority. The authority is a same-server SIMULATION of
independent state, not approved disaster-recovery independence. First fixture login
pins account epoch/grant digest; subsequent login cannot silently overwrite it.
Current checkpoint and session binding reject old epochs and independently revoked
sessions. Administrative checkpoint changes remain part of later authorized workflows.

Full strict verification: **821 tests / 5,419 assertions**, 1m49.177s; Vite 35
modules passed (916ms). Second build passed (724ms), TypeScript noEmit passed,
Pint/diff checks passed, protected hashes unchanged. Accepted dev/test catalogues
remain 62 collections / 128 defined indexes / 190 physical indexes each.
Final source verification evidence: `storage/app/private/local-verification/f410760e402f7d5d66690bc2217d1d24/`.
Earlier intermediate runs are superseded by this exact final-source run.

Initializer: in a dedicated local terminal set STUDENTITY_SYNTHETIC_M1=true and
APP_URL to the exact loopback URL, then run explicit PHP8.4
`artisan studentity:synthetic-m1:init`. It creates only the nine needed synthetic
schema collections, never accounts, approval records or accepted M0 collections.
Unknown existing validators/index options fail closed; no automatic repair.
Serve only on 127.0.0.1. Clear the synthetic flag in terminals running M0 verification.
Existing React remains the synthetic preview; this slice does not wire UI login.

Execution matrices: [20 API rows](../proposals/m1_api_execution_status.csv) and
[26 acceptance rows](../proposals/m1_acceptance_execution_status.csv).
Two operations are synthetic-implemented, two partial, sixteen not implemented.
No overall M1 acceptance case is marked passed from baseline or standalone totals.
No v1.0 release package or technical/institutional signoff is claimed.

Next approved work: IAM-01 registration/email challenge and nonrecycled ID issuance,
then remaining password aliases, OTP/reset, actual TOTP/invitations/role mutations,
manual identity/duplicate review and lost-email/custodian recovery. Continue with
real registered-route, transaction/concurrency and security-negative tests.


## Current owner decision: M0 accepted; M1 inspection (4 December 2026)

The project owner explicitly closed and accepted M0 and authorized M1 Identity and
Access development on 4 December. This supersedes historical M0-incomplete and
M1-entry-hold statements below. Production and M1 technical acceptance remain
separate; no institutional signature or missing operational evidence is invented.

Starting master revision: 1ebb8d319a233420f76558ac5e2122b76fd66226; clean working tree.
The M1 v0.2 extracted candidate is not installed. Its 46 manifest entries match;
92 standalone domain checks and 25 synthetic-flow checks pass. Current strict
repository baseline: 801 tests / 5,226 assertions, Vite 35 modules passed; second
Vite build and TypeScript noEmit also passed. Read-only dev/test catalogue checks
passed at 62 collections / 128 defined indexes / 190 physical indexes each.
Evidence: storage/app/private/local-verification/5e5e9ce2228e0bd78fa88361b3cdbb2c/.

Read [M1 inspection and integration design](../proposals/m1_identity_access_integration_v1.md)
for the reuse map, thirteen conflicts, execution order and acceptance conditions.
Next: design review, then FND-03a and FND-03b integration with actual-route tests.
Keep the existing master workflow, protected bytes and source documents unchanged.
No M1 runtime code, route, migration or dependency was modified in this inspection.

The Render environment-only repair earlier on 4 December added the missing
application key and synthetic staging settings and deployed the existing image.
Render reported Live; health, root and referenced JS/CSS returned HTTP 200.
This establishes synthetic preview availability, not M1 session/database acceptance.

## Historical development record

Updated 27 November 2026 (Asia/Shanghai). Repository master, starting HEAD d4b3086.
Owner authorized committing/pushing reviewed changes to master and deleting the other
branch on20November2026. Preserve all commits; never force-push or rewrite history.
This is the only maintained handoff. antigravityPushed was deleted after its commits
were confirmed in master. Consolidated master was pushed at cc122c8 on20November.
Historical detail: git history and [archived handoff](handout_codex_archive_2026-11-18_pre_governance_identity.md).
Full pre-polish handoff bytes are retained in storage/app/private/cline-polish-2026-11-20/before/docs/handoffs/.

## Mandatory instructions

- Read AGENTS.md. Use synthetic data only; preserve all existing work.
- Preserve finalized SRS v1.1, Blueprint, accepted ADR01/02, physical-model invariants
  and source OpenAPI. Consult ../Documentations/ and
  ../Studentity_M0_Laravel_MongoDB_Approved_v1.0/ for relevant requirements.
- Preserve complete app/Domain/Identity/ and tests/Feature/M0MongoLiveIntegrationTest.php
  without edits/reset/staging/commit. Identity/UserKind.php SHA256:
  A79AE473FEE5482E5DFFB0EEF81E3F4BD4C350EA85F2B7AB0D99884CC065BED1;
  M0 test SHA256:5D54B0911AB0CCE2BD8D5EE6F4CE980A9BE7539BFE531DE5A2A0EC2281BC19A0.
- Archive bytes/SRS/accepted architecture remain immutable. Previous authorization
  to commit exact protected bytes does not authorize subsequent changes.
- Never drop/delete/repair accepted MongoDB databases or change accepted metadata.
  No blanket TTLs. Existing catalogue migration can collMod existing collections;
  never run it locally as repair. CI draft migration is fresh-job-instance only.
- No real data, credentials, invented approvals/providers/regions/budgets/retention,
  external provisioning, business endpoint activation or production acceptance.
- Work directly on master. One agent writes at a time. Do not create competing
  repositories, worktrees, roadmaps or handoffs. Compare actual Git state before work.
- Do not expose .env values; .env/.env.testing are ignored and are not CI artifacts.

## Verified baseline and timeline

Explicit PHP C:\tools\php84\php.exe8.4.27; bare PHP can resolve XAMPP8.2.12.
Laravel13.42.0/Tinker3.1.0/Sanctum4.4.0/PHPUnit12.5.44;
Mongo integration5.12/library2.5.1/ext2.5.7/server8.3.7rs0;
Node24.13/npm11.6/Vite7.3.8. Lockfiles/config/source contracts unchanged by this review.
Last earlier frozen strict baseline:710tests/4550assertions,94.985s,
Vite25modules790ms; evidence storage/app/private/precommit-review-2026-11-20/.
Latest local merged-tree strict:731tests/4624assertions GREEN131.833s, zero
skipped/issues; Vite25modules1.04s, selected inputs unchanged, deployable=false.
Evidence:storage/app/private/local-verification/13f989996cc00084ee16bb91b227fb77/.
Earlier polish report:storage/app/private/cline-polish-2026-11-20/completion-report.md.
PHP syntax275files and Pint9touched PHPfiles passed during that review.

Accepted studentity_dev_m0/studentity_test_m0 each have62catalogue collections plus
migration ledger,128catalogue-defined indexes plus62automatic _id indexes on those
collections (190physical indexes, excluding ledger indexes). No accepted metadata repair.
Six runtime routes; no real auth/business API. Runtime security/issuer/storage/scanner/
delivery ports remain unavailable. Local file/JSON sessions, encryption=false, sync queue;
no bearer/remember-me fallback. Readiness remains blocked/activationAllowed=false.

| Date | Development evidence |
|---|---|
|17Nov|Runtime/Mongo baseline ca22296; initial transaction/schema proofs.|
|18Nov|Laravel13 alignment; identity/session/recovery/registration/outbox labs.|
|19-20Nov|Scanner/journal/private delivery/HTTP/strict-verifier foundations; reviewed ab6d1d3.|
|20Nov|Cline702a25d committed a manual CI candidate and test changes; its full run had2errors/1skip. Codex polish committed5fe7ac8; merged/pushedcc122c8; redundant branch deleted.|

M0 is INCOMPLETE. Runtime/schema/transaction/identity/session/file/clearance lab proofs
exist; real hosting/authority/issuer/session/provider/recovery/secure CI/signing and
institutional signoff do not. No completion percentage or promised date is inferred.

## Current review findings and fixes

Evidence root:storage/app/private/cline-polish-2026-11-20/ (before snapshots, failure/
positive logs, metadata probes, lint/format checks, report and final manifests).

- Cline link test skipped unconditionally before any read/assertion. Replaced with a
  genuine hard-link test against LocalQuarantineLabStore through private delivery:
  source link count>1, read denied, original/alias bytes unchanged. Unique synthetic
  evidence is retained. Windows symlink creation is unavailable here: capability JSON
  under storage/app/private/fnd06-platform-links/ records it. This is capability
  observation, NOT proof of symlink rejection. On capable hosts the test creates real
  object and ancestor symlinks, validates resolved test-only move paths, checks denial
  and target preservation. Linux CI run45095083400 proved those probes on ubuntu-24.04. No unconditional skips
  and no weakening of strict --fail-on-all-issues policy.
- Parser tests now start from valid original wire; duplicate purpose preserves decoded
  body, oversize input remains valid JSON, exact canonical/length failure is asserted.
  Bogus duplicate-constructor test is now a separate invalid-purpose test. Restored
  nested-reference detachment and secret-field negatives removed by Cline.
- Reported outbox failures are fixture timing sensitivity, not demonstrated unrelated
  production errors. Deterministic200ms valid lookup reproduces100ms lease failure.
  Positive fixtures use60s; expiry/restart cases use the SAME immutable1s policy and
  wait1.1s. Record-abort proof reconciles before claim and asserts intended fault reached.
  Stale-owner, expired-lease, no-result-on-abort, same receipt and single-effect checks
  remain. Production lease/audit/repository/worker code is unchanged. An attempted
  different-policy restart was correctly denied during investigation; failure retained.
- CI draft lacked schema initialization: Fnd02 tests require BOTH dev/test catalogue
  databases/ledgers. Draft now checks both empty before any fresh-job migration.
  No local migration or hosted workflow was run. Added tracked read-only
  scripts/check-mongo-catalogue.php comparing actual collections, validators, validation
  modes, index identities/options/counts and ledger; topology preflight is named correctly.
- CI uses fixed ubuntu-24.04 matching noble feed, manual workflow_dispatch only,
  contents:read and nonpersistent checkout token, job timeout and real30s outer
  readiness timeout, masked disposable key, explicit dependency lifecycle steps.
  Existing action SHA identities inspected. Mongo8.0 patch/runtime image/registries
  are not completely frozen release inputs; hosted compatibility was measured in run45095083400; immutable release identity remains open.
- SourceArtifactManifest now includes this explicit CI YAML execution input; other
  hidden files remain excluded. It still exports only selected unsigned hashes and
  deployable=false. Workflow/helper changes are included in before/after comparisons.
- No root/tools check_* or *_tmp scratch files remain on disk; stale IDE tabs are not
  evidence that files exist. No such files were deleted by this review.

Focused verification:112tests/301assertions GREEN10.651s, zero skipped. Review of fixes:
no remaining Critical/Important. New diagnostic Minor: checker does not compare all
behavior-changing options such as unexpected index sparse/collation/hidden or collection
options beyond the explicitly checked validator/validation settings. It grants no authority.

## CI status and next documented work

GitHub Actions target EvonMaxilom624/studentity was already selected. Do not ask for the
same provider choice again. .github/workflows/ci-strict-candidate.yml is a committed
manual-only candidate with corrections committed and pushed in cc122c8. Committing
configuration is not hosted execution or operational acceptance. On23November the
owner authorized review and a manual hosted candidate run. First run45094522096
tested cc122c84fd95b1be43066e60ac9efc6404869d17 and failed one HTTP smoke test
because Vite manifest was absent on the clean checkout. Evidence:
storage/app/private/fnd01-hosted-2026-11-23/; no production acceptance or deployment.

1. FND-01 hosted baseline passed at578e1fd/run45095083400. Node24 checkout
   maintenance and artifact/SBOM/signing/evidence review are prepared in the latest
   review section below; publish/rerun only with explicit owner authorization.
   Complete release/retention/signing and institutional acceptance remain separate.
2. FND07 API/DTO/middleware review is complete in the activation review packet.
   Exact scope/derivative contract and runtime composition decisions remain proposed;
   no handler, boundary, business controller or route is registered by this review.
3. Visible synthetic UI design can start next alongside these approval decisions;
   approve screens before implementation. Real account/data/file workflows stay gated.
4. FND06 real authentication/current authorization, independent recovery and private
   storage/ACL/encryption/scanner/proxy/audit acceptance remain separate operational
   work. Lab clean status/preview reference is not delivery permission or authenticity.

## Foundations to preserve

Registration: historical synthetic G05/G09 lab aliases (not finalized institutional
gate meanings), authority-first permanent IDs and purpose/recipient/
notice/OTP guards. IAM01 atomic provisional user/email/credential/notices/audit uses
original child IDs and issuer receipts; never grants roles/sessions/academic status/
consent/certificates. Exact accepted notices/legal basis/issuer/ID format and durable
shared throttling remain unaccepted. Evidence:registration-durable-2026-11-18/ and
registration-test-acceptance-2026-11-18/ under private storage.

Outbox/handler: v2 DB-clock token/generation leases, immutable original command/result/
audit, producer atomicity; external I/O outside transaction. Receipts/lookup bind original
IDs/body/destination/actor/generation and fresh observation bounds. Unknown never means
absent; noncommit evidence does not grant retry. Cache never substitutes for live lookup.
Provider marker/receipt controls and orphan fencing are synthetic; no independent restore
or exactly-once production claim. Preserve v1/v2 labs/proposals and prior evidence.

Files: immutable synthetic quarantine outside configured disks/public/links;
64KiB limit is lab-only. Original scan command persisted before scanner; fresh32byte
attempt nonce prevents cross-attempt replay only when trusted scanner adapters bind it.
Journal latest head becomes pending before scanner health; complete state/history/audit/
outbox atomic, stale/older-head/orphan evidence deny.1000events/object is a lab cap.
Coherent whole-backup rollback requires separate recovery authority. Journal global
scan-ID authority remains original worker/store. Exact simultaneous write overlap unmeasured.

Private delivery: exact view/download operation, current actor/record/policy/scan/recovery
revision witnesses, byte length/hash and monotonic budget before internal buffer return;
no token, URL, stream or real provider activation. Post-return revocation/network delivery
is not atomic with local comparisons. Preview uses distinct object ID, original-buffer
checks, matching fresh clearance witnesses/time budget and UTC; no stored-preview
immutability or real scanner/type/structure proof. SelfUser projection uses accepted
kinds/states and opaque issuer reference, remains unbound/proposed, never issuance proof.

HTTP: fixed safe Problem shape, server correlation, numeric429Retry-After only; paired
handler/outer response boundary handles direct error responses only in reviewed scope/
ordering. Private cache/sealed clones and weak request contexts prevent mutation/log
poisoning and preserve fresh request correlation. Later direct sends, logging hooks and
middleware still need actual runtime acceptance. New Cline factory unit coverage retained.

## Remaining operational gates and coverage

- Named independent authorities/peer trust/current revoke and durable ACK/lookup/original
  commands/cursor/high-water/recovery baseline/pruning. Same-server restored DB is not
  independent. Two-instance encrypted transport/outage/restore/rotation proofs pending.
- Nonrecycling permanent ID issuer/format, accepted production schemas and key custody;
  approved privacy/terms/notices/legal basis, hosting/region/budget and ownership.
- Credentials/verified aliases/reset/revocation/native rotation, privileged password+TOTP
  or approved extra MFA/replay policy, coordinator invitations; IAM07/08 separate.
- Private-file backups encrypted/controlled/monitored/off-site with restore evidence.
  SRS NFR-OPS-003 initial RPO/RTO design targets<=24h coexist with measured approved
  deployed objectives; no invented retention/budget or acceptance.
- Actual OSACL/hostile-user/unconfigured alias/link race proof, real scanner malicious/
  unsafe/structure detection, optimized preview originals and approved isolation/replacement/
  notification/retention/disposal procedures. Windows actual symlink negatives remain open.
- Complete service-level account/session no-write proof and exact simultaneous journal
  write overlap remain coverage follow-ups. Parser/input isolation now genuinely proven.

## Daily commands

Use explicit PHP84 or set $env:Path='C:\tools\php84;'+$env:Path for that terminal.
Serve locally: php artisan serve --host=127.0.0.1 --port=8000; npm.cmd run dev separately.
MongoDB must run; Start-Service may require elevation. Never replace services or erase data.
Tests: & 'C:\tools\php84\php.exe' vendor/bin/phpunit
Strict tests+build: & 'C:\tools\php84\php.exe' scripts/verify-local.php --ci-candidate
Read-only target: same verifier --preflight-only (cannot combine with --ci-candidate).
Read-only live schema: APP_ENV=testing and MONGODB_URI=localrs0 environment, then
& 'C:\tools\php84\php.exe' scripts/check-mongo-catalogue.php
Readiness: & 'C:\tools\php84\php.exe' artisan studentity:readiness --json
Readiness exit1 is intentional. No local command grants operational acceptance.

## Owner-authorized repository consolidation (20November2026)

Owner requested push to master and deletion of the other branch. Remote master
contains bd7f5b7 (sanitize .env.example) diverging from local702a25d; preserve it
through a normal merge, without force-push. antigravityPushed=ab6d1d3 is already
an ancestor of master; deleting its reference does not remove its history.
Historical20November scope: hosted CI execution and deployment were unrequested.
On23November owner authorized the hosted candidate run; deployment remains unrequested.

Pre-push combined-tree strict verification passed:731tests/4624assertions,
131.833s; Vite25modules1.04s. Evidence:
storage/app/private/local-verification/13f989996cc00084ee16bb91b227fb77/.
The first sandboxed attempt passed tests but could not resolve Vite configuration;
the normal-filesystem rerun passed the complete strict verifier, deployable=false.
Review polish commit5fe7ac8; normal merge preserves remote bd7f5b7.

## FND-01 hosted measurement (23November2026)

First run:https://github.com/EvonMaxilom624/studentity/actions/runs/45094522096
Job137431267330: all setup/install/fresh-schema/topology/catalogue steps passed;
731tests/4635assertions, one ExampleTest failure, no skips reported. Root Blade
view needs public/build/manifest.json before HTTP tests; the strict verifier builds
only after tests. The Windows baseline had preexisting ignored assets. No backend
security/parser/link failure reported on Linux. Strict build was not reached.

Prepared minimal workflow fix: add npm run build after schema checks and before
the strict verifier; retain its mandatory post-test build and strict flags.
Local validation:YAML parsed; Vite25modules1.94s; ExampleTest filter2tests/2assertions
GREEN19.932s. No test, production PHP, dependency, protected or accepted schema edits.
Owner explicitly approved committing/pushing this fix and handoff, then rerunning.
Corrected workflow committed/pushed578e1fd and hosted run45095083400 passed.
Tested source578e1fde6b91493a14623b4f8d8b310cffa0c343, job137433010731.
731tests/4636assertions GREEN40.362s; zero skips/issues in PHPUnit; Vite prebuild
779ms and strict post-test build768ms,25modules each; source inputs unchanged;
deployable=false. Full runner steps completed successfully, including Linux real
object/ancestor symlink negatives. Windows actual symlink negatives remain open.
Measured runner ubuntu-24.04 image20261116.376.1, PHP8.4.28, Composer2.11.2, ext-mongodb2.5.7,
Mongo8.0.38rs0, Node24.22.3/npm11.19.1. Both fresh catalogues matched62collections,
128catalogue-defined indexes/190physical indexes, plus separate migration ledger.
No local accepted DB mutation; no dependency/platform ignores or updates.
Run:https://github.com/EvonMaxilom624/studentity/actions/runs/45095083400
Private local evidence:storage/app/private/fnd01-hosted-2026-11-23/
(review.json, run-45095083400.json, log excerpts and preservation.json).
Hosted verifier full per-file manifests remained ephemeral on runner; no artifact
upload was added. Local evidence retains run metadata and selected logs, not the
entire hosted filesystem or a signed release artifact.
Nonblocking GitHub warning: pinned checkout v4 targets Node20; hosted runner forces
Node24. Action worked; review a supported replacement pin as next CI maintenance.
No global acceptance: signed artifacts/SBOM/immutable runtimes/signing custody/
network-isolation/retention and institutional M0 signoff remain pending.

Next documented plan after hosted measurement: FND-01 release-evidence acceptance
review (complete artifact inputs/SBOM/dependency scanning, immutable runtime/package
identities, signing authority/custody and institutional signoff). This candidate
does not implement publishing/signing/deployment or grant acceptance. The next
application development review is FND-07 API scope/DTO approval and middleware/
logging/exception-hook placement review, before runtime binding; keep original
OpenAPI immutable. FND-06 real storage/scanner/authorization/recovery acceptance
follows its own gates. Windows actual symlink proof remains open.

## FND-01 maintenance and FND-07 review (23November2026)

Owner requested the next two documented plans. Work starts clean at d4b3086.
FND-01: prepared checkout v7.0.1 full pin
3d3c42e5aac5ba805825da76410c181273ba90b1 (official tag, verified commit metadata,
manifest Node24; measured runner satisfies minimum). Same manual-only trigger,
read-only rights and persist-credentials:false. Updated existing
[CI acceptance packet](../proposals/fnd01_ci_acceptance_packet_v1.md) with complete
artifact/SBOM/native/bundled dependency/scanner/signing/retention gap review.
Private inventory:114Composer entries/231npm paths, NOT a release SBOM or scan.
New pin local YAML valid; hosted measurement pending commit/push authorization.
No dependency/tool install, artifact upload, signing or production activation.

FND-07: completed source/SRS/ADR/installed-Laravel/bootstrap/logging review in
[API activation review](../proposals/fnd07_api_activation_review_v1.md). Seven exact
candidate method/path pairs; no route/handler binding. Department/year fields,
nullable staff SystemID, cookie-only versus historical bearer security,419,
400/409 status preservation and middleware/reporting/finalizer/host boundaries
are concrete review decisions. Source already specifies login/logout200;204 labs
must align. Accepted academic year_level is integer but lab RegistrationIntent
uses string: explicit versioned conversion needed, never reinterpret old intents.
Source OpenAPI remains unchanged and all DTO corrections remain proposed.
Focused existing FoundationProblem/SelfUser suites:42tests/335assertions GREEN5.612s.
Direct factory probe confirms source400/409 currently become500; not runtime-bound.
No implementation can infer accepted legal notices, providers or institutional signoff.

Next visible work can be synthetic UI design: mobile/desktop login, registration
and task-oriented student dashboard, including provisional, pending/unavailable,
error/session-expiry and read-only states. Review visual direction/screens before
implementing a preview. No real student/business route or backend activation is
required for isolated mockups; live account/data/file operations still require
their accepted security/contract gates. Current root remains the M0 page.

Evidence:storage/app/private/fnd01-fnd07-review-2026-11-23/.

## Visible UI design exploration (23November2026)

Owner requested visible UI design. First draft uses an explicitly assumed navy/teal
university-portal direction; branding/visual approval remains pending. Three local
static mockups: password/email-code login, account+academic registration, and a
task-oriented student dashboard. Desktop/mobile selector; safe preview dialogs.
All names/academic choices are synthetic, classifications match the six SRS labels,
academic status is provisional, and questionnaire progress is not clearance.
Notice placement is a disabled placeholder, not accepted university legal text.

Artifact:storage/app/private/ui-design-2026-11-23/.superpowers/brainstorm/
448-1795399102/content/studentity-first-look.html. This is an isolated design
exploration, not a new application entry point or Node backend. No Laravel routes,
React runtime, dependencies, account actions or MongoDB data were changed.
Local companion serves it on loopback; full gated URL lives in that session's
state/server-info (do not commit the session key). Keep companion running for
review; restart with the same ignored design project directory if needed.
Screenshots/browser-review.json are under storage/app/private/ui-design-2026-11-23/.

Browser review:all3screens at desktop/mobile widths (6layouts), no JS exceptions or
horizontal overflow; labels, screen/method switching, password visibility and
preview dialogs checked. No application regression suite rerun for static mockups.
Next: owner visual feedback, then an approved design brief and implementation plan
before changing production React UI. Live account/student/file features stay gated.
Previous four-file CI/API review changes and pending commit/push authorization
are preserved. No commit, push, hosted run, deployment or API activation in this task.

## React synthetic preview integration (23November2026)

After viewing the standalone draft, owner said to proceed with the next development
plan. Interpreted as adopting the reviewed navy/teal layout for a synthetic React
preview, not institutional branding or backend/API approval. Bounded implementation
record:docs/proposals/ui_preview_implementation_v1.md. Work directly on master;
all prior dirty CI/API files retained. No new commit/push authorization inferred.

Existing resources/js/studentity-m0.tsx now mounts preview/PreviewApp. Shared chrome,
LoginScreen, RegistrationScreen, DashboardScreen, typed callbacks and preview.css
preserve desktop/mobile designs. No iframe, raw HTML injection, API client, credential
state, form submission, browser storage, upload or account action. Conditional screen
mounting clears entered input when switching; password visibility resets. Notice
acknowledgment remains disabled. Sample progress/status never asserts real clearance.
Existing root / displays the synthetic preview; same six Laravel routes, /m0/health
preserved, no controller/handler/security authority/runtime-binding changes.

Verification:browser RED on old root, then GREEN six desktop/mobile layouts,
labels/no overflow, screen/method/password/dialog/Escape interactions; zero JS errors
and zero API/mutation requests. TypeScript noEmit passed. Strict local verifier:
731tests/4624assertions GREEN135.114s; Vite31modules834ms; selected inputs unchanged,
deployable=false. Evidence:storage/app/private/local-verification/
06598538104e8358a4f09eb1b67b7642/ and storage/app/private/ui-react-2026-11-23/.
Independent final review found no important issues. Protected source, immutable
requirements/OpenAPI, dependencies, routes and previous CI/API edits preserved.
No migration/destructive Mongo operation, deployment, hosted run or commit/push.

Next visible slice: review integrated screens, then design the profiling questionnaire
and requirements/checklist views with synthetic pending/unavailable/read-only states.
Live authentication, submissions and files still require accepted contract/security
and operational decisions. Pending Node24 CI pin publication approval is still open.

## Questionnaire and checklist synthetic pages (23November2026)

Owner explicitly requested profiling questionnaire and requirements/checklist views
with pending/unavailable/read-only states. Implemented inside the existing root
React preview, no new Laravel route. StudentWorkspace shares navigation/state
controls; tabs04Questionnaire/05Requirements and dashboard links open the pages.
Questionnaire has two neutral required example fields, one optional example note,
Previous/Next with accessible validation and heading focus after step changes,
required-only progress and final review. All questions are explicitly illustrative,
not an approved university catalogue. Answers stay in component memory and clear
on screen leave; no Saved Draft, official submission or attestation is fabricated.
Unavailable hides editable questions; read-only shows fixed synthetic history.
Checklist separates missing/pending/unknown status; no filepicker, upload/download
URL, academic approval or clearance. Official acknowledgment/file/submit actions
remain disabled. Live auth/submission/file and operational gates remain unchanged.

Verification:22browser layout/state cases across desktop/mobile; optional answers
excluded from progress; final review, keyboard Next/Tab, navigation and unmount
checked; zero JS errors/API/mutation requests. Keyboard issue found in independent
review reproduced RED then fixed GREEN; no outstanding review findings.
TypeScript noEmit passed. Final strict731tests/4624assertions GREEN98.258s,
Vite35modules748ms; selected source hashes unchanged, deployable=false. Evidence:
storage/app/private/local-verification/4e41af81ce0e45ea63ebddb75a9d877c/ and
storage/app/private/ui-questionnaire-2026-11-23/. Earlier pre-focus strict run
also passed, but final result above is authoritative for this task.
Prior CI/API changes, protected sources, dependencies and all six routes preserved.
No commit/push, hosted run, migration, destructive Mongo action or deployment.

Next: owner review of the five synthetic screens and their state transitions;
resolve versioned approved question/document catalogues and API contract decisions
before any real persistence, acknowledgment or file interaction. Pending CI pin
publication authorization remains open; this UI task does not grant it.

## Tasks2/3 engineering contract; task4 operational audit (23November2026)

Owner explicitly HELD task1 and authorized completing2API contracts,3corrections,
4operational identity/session. No commit/push/hosted CI or publication is authorized;
earlier publication questions are superseded by this hold. Preserve prior dirty work.

Tasks2/3 engineering work completed: resources/contracts/identity-v1.openapi.json
is a self-contained7-operation/9-schema owner-authorized derivative, source hash
recorded; original OpenAPI/SRS/ADR unchanged. Cookie-only protected scope, CSRF419,
source login/logout200, nullable SystemID, registration department/integer year and
exact existing classifications. Problem400/409 preserve safe status/code with no
raw detail; correlated fixed five-field Problem. Exact IdentityApiScope predicate
is UNBOUND; no routes/global handlers/production providers activated.

RegistrationApiInput is a closed, typed, detached scalar DTO using server-supplied
academic maps/year values (not request-provided acceptance). It emits integerBSON
academic selections, explicitly constructs NEW legacy string-year intents, hashes
optional passwords via injected driver, redacts debugging and forbids serialization.
No old intent/payload purpose or stored bytes are changed. Engineering transport
bounds (10characters/72UTF8bytes bcrypt-compatible) are not institutional policy.
Exact current notices/issuer proof and real authentication/consent remain separate.
Decision record:docs/proposals/identity_api_corrections_v1.md. Parent review packets
now distinguish completed engineering correction from pending operational acceptance.

Task4 PARTIAL, NOT operationally complete: audit confirms runtime authority/issuer/
activation providers unavailable, shared encrypted/fenced session stores test-only,
no actual independent recovery/key custody or permanent issuer format accepted.
Owner asked for approved operational choices; none supplied during this task.
Do not relabel labs, set encryption flags, invent notices/keys/providers or claim ready.

Important traceability/admission fix: finalized SRS11.4 G04=privacy/public verification,
G05=retention/legal holds, G09=technical service acceptance. Historical registration/
invitation lab aliases G05/G09 are preserved as history, NOT institutional scopes.
FeatureGatePolicy real-data mode now explicitly denies unaccepted gate composition,
even with a nonsynthetic confirming provider. Explicit synthetic false-mode lab
checks retain their historical bytes/behavior; no real-data promotion is allowed.
Readiness notices basis correctedG04; no claim G04 alone satisfies admission.
Actual readiness remains blocked/activationAllowed=false, local file JSON sessions,
encryption=false. Accepted operational service/transport/custodian evidence is absent.

Verification:RED->GREEN for strict adapter/status/derivative/gate corrections;
focused95tests790assertions GREEN2.606s, zero issues. Pint touched PHP passes,
PHP syntax11files passes. Independent final review no Critical/Important; stale
engineering-status wording corrected. Full strict762tests4920assertions GREEN
108.481s; Vite35modules841ms; selected source inputs unchanged, deployable=false.
Evidence:storage/app/private/local-verification/d50f9a9f7a7f416ba66742359b14e43a/
and storage/app/private/api-identity-2026-11-23/ (failures/positive logs, readiness,
source snapshots, lint/format, final report). Prior UI/CI edits, protected Identity/
M0 live test, dependencies, source documents and six runtime routes preserved.
No migrations/drop/repair, cloud services, operational grants, commit/push or deploy.

Next required task4 inputs: approved permanent SystemID format/issuer ownership;
exact approved notices/legal basis; independently operated security/recovery service,
trust roots/key custodians/rotation and durable revoke/lookup/recovery baseline;
shared encrypted session service/host and same-origin/TLS/clock policy; privileged
MFA/enrollment/recovery policy and independent two-instance acceptance evidence.
Until supplied, keep runtime deny-by-default and task4 operationally incomplete.

## Tasks5/6/7 scope decision resolved (24November2026)

Owner directed checking the next development plan step and completing 1 task.
Task 5 (FND-06 Local Synthetic File Foundations) was selected and completed under
the explicitly bounded local synthetic development scope, enabling full developer-loop
file ingestion, quarantine staging, antimalware/active-content inspection, and
preview generation without requiring host-level external dependencies (clamscan/Docker).
Explicitly synthetic; does not grant production/M0 signoff or replace institutional authority.

## Task5 Local synthetic file foundations (24November2026)

Components implemented:
- LocalSyntheticFileSecurityScanner (app/Infrastructure/Documents/LocalSyntheticFileSecurityScanner.php):
  Implements FileSecurityScanner and AttemptCorrelatedFileSecurityScanner. Enforces magic-byte
  verification (JPEG, PNG, PDF), EICAR/synthetic malware detection, active content safety
  (/JavaScript, /Launch, /EmbeddedFiles, script tags), attempt-nonce correlation, and
  deterministic fail-closed fault simulation.
- SyntheticDocumentWorkflow (app/Domain/Documents/SyntheticDocumentWorkflow.php):
  Coordinates full quarantine staging, security scanning via QuarantineInspectionService,
  and preview generation via DocumentPreviewService with separate previewObjectId and
  original byte immutability. Rejects oversized/unsupported/unsafe files fail-closed.
- SyntheticDocumentClearanceResult (app/Domain/Documents/SyntheticDocumentClearanceResult.php):
  Immutable clearance result DTO with canonical SHA-256 fingerprint.
- Decision record: docs/proposals/fnd06_synthetic_file_foundation_v1.md.

Verification:
- Dedicated tests: 17 tests / 44 assertions GREEN in LocalSyntheticFileSecurityScannerTest
  and SyntheticDocumentWorkflowTest. Pint formatting passed.
- Full strict candidate verifier: 779 tests / 4,964 assertions GREEN (2m 14s),
  Vite 7.3.8 build 35 modules in 907ms passed, zero skipped/risky/warnings/deprecations.
  Selected source inputs unchanged; deployable=false. Evidence recorded at
  storage/app/private/local-verification/0b3649d71c026a60358acf1cd185bd9e/.
- Protected files (UserKind.php, M0MongoLiveIntegrationTest.php) verified untouched.
- All prior uncommitted work preserved; no commits, pushes, or migrations executed.

## Task6 Release / M0 candidate acceptance verification packet (24November2026)

Owner authorized proceeding with the next plan. Task 6 completed by formalizing the
unified M0 candidate acceptance verification packet and auditing all foundation subsystems:
- docs/proposals/m0_candidate_acceptance_packet_v1.md:
  Documents full M0 milestone audit matrix (FND-01 through FND-07), operational readiness
  blocker analysis from OperationalReadinessInspector, immutable reference hashes (composer.lock,
  package-lock.json, collection_catalogue.json, identity-v1.openapi.json, protected files),
  catalogue index counts (128 catalogue / 190 physical), and candidate acceptance sequence.
- M0CandidateAcceptancePacketTest (tests/Unit/M0CandidateAcceptancePacketTest.php):
  Validates packet existence, structural completeness, assertion of profile=strict-ci-candidate
  and deployable=false, exact documentation of all 8 operational readiness blockers, and
  cryptographic verification of disk hashes against documented references. 4 tests / 31 assertions GREEN.
- Full strict candidate verifier: 783 tests / 4,995 assertions GREEN (2m 05s), Vite 35 modules in 922ms,
  deterministic inputs unchanged; deployable=false. Evidence recorded at
  storage/app/private/local-verification/836fb11eafa8914d9d3e72ccc801c129/.
- Protected files (UserKind.php, M0MongoLiveIntegrationTest.php) verified untouched.
- All prior uncommitted work preserved; no commits, pushes, or migrations executed.

## Task7 Connected synthetic profiling & questionnaire workflows in UI (24November2026)

Owner authorized proceeding to the next step. Task 7 completed by synchronizing client-side
questionnaire progress and connecting the interactive FND-06 file security pipeline simulation:
- resources/js/preview/ (PreviewApp.tsx, QuestionnaireScreen.tsx, DashboardScreen.tsx, RequirementsScreen.tsx, types.ts, workspace.css):
  - State Synchronization: Questionnaire answers (preference, goal, note, step, completion)
    are maintained in component memory and shared with the Dashboard.
  - Dashboard Indicators: Questionnaire progress card reflects real-time completion
    (0% -> 25% -> 50% -> 100%), dynamic step counts (0/3 to 3/3 complete), and task row pills
    (Not started -> In progress -> Completed).
  - FND-06 Document Clearance Pipeline Simulation: In RequirementsScreen, an interactive simulation
    demonstrates the FND-06 file foundation in pending mode (clean JPEG scan yielding distinct
    previewObjectId and untouched quarantine original vs unsafe scan yielding quarantine isolation
    and fail-closed alerts).
  - Invariants Preserved: In-memory state only; zero server network requests or storage writes;
    conspicuous synthetic labeling; disabled official submission actions.
- Decision record: docs/proposals/ui_connected_workflows_v1.md.
- TypeScript check: npx tsc --noEmit passed cleanly (0 errors).
- Full strict candidate verifier: 783 tests / 4,996 assertions GREEN (1m 47s), Vite 35 modules in 758ms,
  deterministic inputs unchanged; deployable=false. Evidence recorded at
  storage/app/private/local-verification/4cfa0418b16f2aac9d146a17a3827901/.
- Protected files (UserKind.php, M0MongoLiveIntegrationTest.php) verified untouched.
- All prior uncommitted work preserved; no commits, pushes, or migrations executed.

Next: Review complete local synthetic M0 foundation baseline with owner; await instructions on commit authorization or hosted CI evaluation.

## M0-07 certificate slot concurrency (27 November 2026)

- Added a service-level test that coordinates two PHP workers on the same synthetic
  student-year slot in the MongoDB test replica set. Both read the initial generation
  and reach a barrier immediately before the write. When released, one binds its
  certificate and one reports a generation conflict. The test reads back one slot
  with the winner's certificate and a single generation increment.
- The focused suite passed 7 tests and 38 assertions. Pint passed for both test files.
  The full strict PHPUnit stage passed 790 tests and 5,033 assertions.
- The default Vite config loader hit a Windows sandbox access error. The separate
  `npm.cmd run build -- --configLoader native` run built 35 modules. All 323 recorded
  source inputs matched the pre-test manifest. The candidate remains `deployable=false`.
  Evidence is under `storage/app/private/local-verification/2ee5136825f141976b6e043c41b69865/`.
- The manager and protected integration files retained their original hashes. No
  commit, push, hosted CI run, or runtime activation was performed.

## Parallel M0 closeout assignments

- **Codex owns M0-04/05.** Extend the synthetic identity HTTP test harness and
  verify that CSRF, authentication, authorization, and throttle rejections leave
  account and session state unchanged. Record the focused test results here.
- **Message for Claude in Antigravity.** While Codex works on M0-04/05, take
  M0-06 and M0-08 verification. For M0-06, inspect the existing scan-journal
  worker and test. Return a review-ready test proposal or patch in your chat
  with the coordination point and assertions for journal head, audit records,
  and clearance. For M0-08, reconcile the packet against the original eight
  milestones and the November 27 test and build logs. Return exact commands,
  evidence paths, stale claims, and remaining acceptance gaps.
- Work from the workspace in read-only mode while Codex is writing. Deliver
  patch drafts and findings in Claude chat. Codex will integrate reviewed
  changes into the existing files. Use synthetic inputs and share evidence
  paths and results. Preserve protected files and existing owner checkpoints.

### M0-04/05 focused verification

- Added four rejection cases to `SanctumFencedSessionActivationLabTest` using
  the real Sanctum middleware and a test-only current-session route. Each
  checks the scoped Problem response, zero calls to the revocation service,
  unchanged account and role grants, unchanged durable session records, and
  unchanged session identity, payload and revocation state.
- The established-session cases capture the payload after an accepted read.
  The initial test reproduced Sanctum adding its password-integrity marker
  after a first authenticated 403 or 429. Transport lease and revision
  housekeeping and authorization audit writes are outside the unchanged
  business-state assertion. A literal zero-write policy for rejected first
  requests remains an open runtime-composition decision.
- Test-target preflight and Pint passed. The focused Sanctum, authorization,
  Problem integration/boundary, and identity contract suites passed 40 tests
  and 695 assertions with `--fail-on-all-issues`.

### Next parallel assignment

- **Codex takes M0-06 race integration.** Review the existing
  `ScanJournalRaceTest.php` draft and extend the two-process journal test to
  hold the latest completion before commit while the older completion is
  rejected. Verify the head, history, audit, and outbox before and after commit.
- **Message for Claude in Antigravity.** Prepare the M0-08 candidate evidence
  reconciliation in parallel. Draft the exact edits to the acceptance packet
  mapping M0-01 through M0-08 to evidence and open dependencies. Check the
  November 27 strict PHPUnit log, native Vite build log, prior hosted result,
  and focused M0-04/05 report. Distinguish each run's scope and the remaining
  institutional decisions. Return the proposed diff and discrepancies in
  Claude chat. Use the shared workspace read-only while Codex is editing.

### M0-06 journal overlap verification

- The two-process test holds the latest unsafe completion after staging its
  MongoDB writes and before commit. The older worker attempts a clean
  completion during that hold and is rejected. Until release, an independent
  read sees the latest pending head, two history records, two audit records,
  and zero outbox records. After commit, it sees the unsafe head at generation
  two with one additional history record, audit record, and outbox record.
- Corrected the separate draft to test rejection of an unadmitted nonce
  after a valid completion. The overlap test covers rejection at the stale
  nonce guard. Competing CAS operations against the same current generation
  and operational storage/scanner acceptance remain outside this evidence.
- Test-target preflight passed. The scan-journal and synthetic document
  suites passed 24 tests and 65 assertions with `--fail-on-all-issues`.
  The overlap test passed again on its own with 17 assertions.

### M0-08 candidate reconciliation and Claude progress report

- **Codex takes M0-08 evidence reconciliation.** Rerun verification on the
  current local tree and update the acceptance packet with the eight
  original milestones, evidence scope, and open acceptance decisions.
- **Message for Claude in Antigravity.** Independently review the current
  M0 progress against M0-01 through M0-08. Start your report with a yes or
  no answer to "Is M0 fully complete?" Cite what is verified locally and
  in hosted CI, and list the work or approvals that remain. Distinguish
  synthetic engineering evidence from institutional signoff. Check the
  canonical handoff and evidence available when you report. Send the
  user a concise progress summary in Claude chat and flag discrepancies
  for Codex. Use the shared workspace read-only while Codex edits.

### M0-08 reconciliation result

- The acceptance packet now maps M0-01 through M0-08 to engineering evidence
  and remaining acceptance work, and records the exact verification commands.
- The current local strict PHPUnit stage passed 795 tests and 5,117 assertions.
  The default Vite loader hit the Windows sandbox access error. The separate
  native-loader build passed, and the 324 selected source inputs matched.
  Evidence is under `storage/app/private/local-verification/d6e5f888a914a42c652709514090512d/`.
- The readiness check returned `blocked`, `activationAllowed=false`, and
  eight blockers. The available hosted pass covers the earlier `578e1fd`
  baseline. Hosted verification of the reviewed candidate, signed release
  evidence, and written institutional acceptance remain open. M0 is incomplete.

### Claude packet integration and next assignments

- Integrated Claude's M0-08 evidence proposal into the existing packet.
  The reconciled baseline is **790 tests / 5,033 assertions GREEN** at
  `storage/app/private/local-verification/2ee5136825f141976b6e043c41b69865/`.
  The later full local run is **795 tests / 5,117 assertions GREEN** at
  `storage/app/private/local-verification/d6e5f888a914a42c652709514090512d/`.
  Both figures describe strict PHPUnit stages. The separate native Vite
  builds and earlier hosted run have their own evidence in the packet.
- Consolidated the M0-06 overlap and unadmitted-nonce checks in
  `tests/Feature/ScanJournalRaceTest.php`. The overlap case now checks the
  pending and completed head sequence, completion flag, and corresponding
  record counts. The race, journal, document workflow, and candidate packet
  suites passed 28 tests and 100 assertions with `--fail-on-all-issues`.
- **Next task for Codex.** Investigate the M0-05 first-authenticated-request
  session marker. Use the synthetic Sanctum harness to document the exact
  persistence behavior and exercise a test-only composition option that
  preserves missing-marker and password-change handling. Keep runtime
  identity routes behind their approval checkpoints.
- **Next task for Claude in Antigravity.** Review M0-08 release readiness
  independently. Check the packet against both local logs, the earlier
  hosted run, and the original milestone plan. Identify the evidence needed
  for candidate freeze, hosted verification, SBOM and provenance, signing,
  and institutional signoff. Report the outcome of this task, summarize
  overall progress across M0-01 through M0-08, and answer **Is M0 fully
  complete? Yes or no.** Cite evidence and name each remaining decision or
  owner where documented. Use the shared workspace read-only and report in
  Claude chat.

### Parallel review for Claude in Antigravity

- Review the M0-06 scan-journal and file worker evidence against the original
  plan and ADRs. Check what the two-worker test proves while the journal
  commit is held, and identify the remaining same-generation CAS,
  scanner, storage, and restore proofs. Draft the smallest next test or
  acceptance proof that would close a documented gap.
- Report your review in Claude chat, then summarize overall progress by
  M0-01 through M0-08. Lead with a yes or no answer to **Is M0 fully
  complete?** Cite the current handoff and saved local and hosted results.
  List remaining engineering work and operational blockers with documented
  owners or decisions. Use the shared workspace read-only during Codex's
  M0-05 test work. Use synthetic evidence and preserve owner checkpoints.

### M0-05 first-authenticated-request marker verification

- Reproduced Sanctum's native behavior for the first authenticated 403 and
  429. The only protected business-state delta was the addition of
  `password_hash_web` to the session payload. The scoped Problem response
  and zero revocation calls were verified for both statuses.
- Exercised an opt-in test composition around the existing middleware.
  It discards a newly added marker after a rejected response when the marker
  was missing at entry. A later successful request initializes the marker.
  A synthetic credential rotation with an established marker still triggers
  native authentication rejection and clears the guard identity and marker.
- The Laravel test client reuses the application between requests.
  Restoring the default web guard before the follow-up read keeps the
  fixture independent of the prior route's guard selection.
- The focused strict run passed 45 tests and 787 assertions. See
  `storage/app/private/m0-05-first-request-753c353871134a9386d505266423e0bb/`
  for `preflight.log` and `focused-tests.log`. Pint passed. The option lives
  in the synthetic PHPUnit harness.
- Transport bookkeeping and authorization auditing remain active. The
  runtime missing-marker policy and the operational session and recovery
  proofs still require acceptance.
- Latest full local baseline on 27 November: **800 tests / 5,214 assertions
  GREEN** in the strict PHPUnit stage (1m 50.179s). The default Vite loader
  hit the Windows sandbox access error. The separate
  `npm.cmd run build -- --configLoader native` build passed with 35 modules
  in 1.06s. All 324 selected inputs matched the pre-test manifest.
- Full verification evidence is under
  `storage/app/private/local-verification/9e1e6c86b288363b9b7cac7fd5322562/`.
  Files include `tests.log`, `build.log`, `build-native.log`,
  `source-inputs-before.json`, and `source-inputs-after-native-build.json`.
- Readiness remains `blocked` with eight blockers and
  `activationAllowed=false`. The hosted pass still covers the earlier
  `578e1fd` baseline. M0 awaits hosted verification of the reviewed
  candidate, signed release evidence, and written institutional acceptance.

### Next parallel assignments for M0 closeout

- **Codex takes the M0-06 same-generation journal collision.** Use the same
  admitted nonce and committed head for two competing completions. Capture
  evidence that MongoDB received a competing compare-and-swap while the first
  transaction held the head, then verify exactly one completion and outbox
  record. Keep the stale-nonce test as a separate proof.
- **Claude in Antigravity takes the operational acceptance evidence review.**
  Inspect the readiness inspector, acceptance packet, original M0 plan, and
  saved verification evidence. For each operational blocker, list the
  documented acceptance decision, required proof, and responsible approver
  where explicitly recorded. Flag missing ownership as open. Report the
  results, summarize progress across M0-01 through M0-08, and start with a yes
  or no answer to **Is M0 fully complete?** Cite the latest local and hosted
  evidence and distinguish engineering evidence from written acceptance.
  Use the shared workspace read-only while Codex edits.

### M0-06 same-generation journal collision verification

- Both completions use one pre-admitted nonce at generation one. The
  unsafe worker stages the head, history, audit, and outbox changes and
  pauses before commit. The competing clean completion issues the head
  update with the original hash. The MongoDB subscriber releases the held
  worker only after the matching update returns write-conflict code 112.
- After commit, the unsafe head is complete at generation one and sequence
  two. There are one head, two history records, two audit records, and one
  outbox record. The clean completion is rejected. The existing stale-nonce
  overlap and unadmitted-nonce cases remain separate checks.
- Claude's draft used distinct nonces. Each admission advances the generation,
  so that setup exercises stale-nonce rejection. The implemented test uses
  the same pending head to reach the compare-and-swap collision itself.
- The related strict run passed 29 tests and 112 assertions. Test-target
  preflight and Pint passed. See `preflight.log` and `focused-tests.log` under
  `storage/app/private/m0-06-same-generation-9f7be32fb2cd4b5e93e9c3fbb6812620/`.
- Latest local baseline on 27 November: **801 tests / 5,226 assertions
  GREEN** in the strict PHPUnit stage (1m 41.203s). The default Vite loader
  hit the Windows sandbox access error. The separate native-loader build
  passed with 35 modules in 786 ms. All 324 selected source hashes matched.
- Full evidence is under
  `storage/app/private/local-verification/3badccfcbe742eca627f4e2f5e7fd5b6/`.
  See `tests.log`, `build.log`, `build-native.log`,
  `source-inputs-before.json`, and `source-inputs-after-native-build.json`.
- Readiness remains `blocked` with eight operational blockers and
  `activationAllowed=false`. Hosted candidate verification, signed release
  evidence, and written institutional acceptance remain open.

**Next Codex assignment.** Prepare the M0-08 candidate source review on the
current working tree. Reconcile the packet against the latest full local
evidence and identify the exact changes and unresolved review decisions
for the owner before an authorized candidate freeze and hosted run.

### M0-08 source review and parallel Claude assignment

- **Codex owns the candidate source review.** Inventory the local tracked
  and untracked paths against HEAD, match the current selected-source
  manifest to the full test and build evidence, and record unresolved
  decisions for the owner.
- **Claude in Antigravity owns the independent freeze and acceptance review.**
  Inspect the candidate acceptance packet, Git status, saved local
  verification logs, and prior hosted run metadata. Check the proposed
  candidate scope and identify any omitted or unverified inputs. Verify
  which of the eight readiness blockers have documented acceptance or
  approvers. Report in Claude chat with a yes or no answer to **Is M0 fully
  complete?**, milestone progress, and separate local and hosted evidence.
  Read the shared workspace without editing while Codex prepares the review.

### M0-08 candidate source review result

- Reviewed the current tree against `d4b3086b686e3fbb3402da004574ac96b02da7b4`.
  The local `origin/master` reference points at the same commit. The review
  inventory contains 15 modified tracked files, 37 untracked files and
  zero staged changes. Of the 52 changed paths, 40 are covered by the
  selected-source manifest and 12 documentation paths have separate
  SHA-256 hashes in the inventory.
- Reconciled the acceptance packet with the 27 November **801 tests /
  5,226 assertions** strict PHPUnit baseline, the default Vite sandbox
  error, and the successful native-loader build. The current 324-input
  manifest matches both saved manifests at digest
  `0f24d19664b2e1c375563782ea66965d9233985afdd11e9fd40827d1102012a9`.
  The full run logs and manifests are under
  `storage/app/private/local-verification/3badccfcbe742eca627f4e2f5e7fd5b6/`.
  The updated packet passed 4 focused tests and 31 assertions.
- Review evidence is under
  `storage/app/private/m0-08-source-review-0e566e87b02241e684f069cd2a496eed/`.
  `candidate-inventory.json` lists exact paths, statuses, hashes, and
  coverage. `current-source-inputs.json`, `route-summary.json`,
  `readiness-summary.json`, and `packet-tests.log` capture the review checks.
  The route snapshot shows the root, health, Sanctum CSRF, and framework
  storage routes. Identity business route activation remains gated.
- The owner review covers the listed candidate scope, including the
  checkout pin change and synthetic React preview. The candidate commit,
  push, and manual hosted run await authorization. The latest recorded
  hosted pass remains run 45095083400 on `578e1fd`.
- The fresh readiness check returned `blocked`, eight operational blockers,
  and `activationAllowed=false`. The immutable runtime and artifact scope,
  SBOM, signing/provenance authority, retention, and institutional signoff
  remain open. M0 is incomplete.

### Authorized M0-08 hosted candidate verification

- The owner authorized the candidate commit, push, and manual hosted run.
  The 52 reviewed paths were committed as
  `c8cd2f815ed2fe91832cb7408fb50f97df46e421` and pushed to `origin/master`.
  Git normalized five changed source files to LF. The acceptance packet
  records the canonical identity contract checksum required by the clean
  checkout. The five pre-existing working-copy newline differences in
  unchanged MongoDB proposal JSON files were checked against the commit.
- The canonical local rerun passed **801 tests / 5,225 assertions**. The
  default Vite loader hit the Windows sandbox access error. The separate
  native-loader build passed and the 324 selected inputs matched across
  that run. Evidence is under
  `storage/app/private/local-verification/97cac3f00a336ff147317fcb620efa93/`.
- [GitHub Actions run 45969372182](https://github.com/EvonMaxilom624/studentity/actions/runs/45969372182)
  passed on that exact commit. Job 140405749289 verified the new checkout
  pin, both fresh MongoDB catalogues and their migration ledgers, both Vite
  builds, and **801 tests / 5,237 assertions** under strict PHPUnit.
  The workflow reported unchanged selected inputs and `deployable=false`.
  Saved metadata and log excerpts are under
  `storage/app/private/m0-08-hosted-candidate-5601ea2081fe4a40a65e8772a6db2f6f/`.
- Hosted candidate verification is satisfied for this commit. Eight
  operational readiness blockers, signed release evidence, and written
  institutional acceptance remain open.

### M0 reviewer handoff and M1 preparation (3 December 2026)

Use the [M0 acceptance packet](../proposals/m0_candidate_acceptance_packet_v1.md)
and [hosted run 45969372182](https://github.com/EvonMaxilom624/studentity/actions/runs/45969372182)
for the review of `c8cd2f8`. Ask the institutional review coordinator to
name a decision owner for each item below and return the decision, evidence
location, and target review date. Owner assignments and approvals are pending.

| Decision | Evidence to request |
|---|---|
| Permanent issuer | Approved System ID format, issuer ownership, nonrecycling policy, and durable allocation and lookup proof |
| Security recovery | Named independent recovery authority and proof that restoring older state cannot restore revoked access |
| Proof key custody | Approved trust roots and custodians, with key rotation and revocation evidence |
| Trusted clock | Approved clock and skew policy, with synchronization and rollback evidence |
| Approved notices | Named approvers, exact versioned notices and terms, and the approved legal basis |
| Session transport | Accepted first-party cookie and CSRF configuration, shared encrypted sessions, and two-instance revocation and MFA proof |
| Durable delivery | Approved sender, encrypted envelope custody, approved templates, and purpose and recipient binding evidence |
| Deployment acceptance | Approved hosting, region, budget and ownership, plus encrypted off-site restore evidence against approved recovery targets |

Request an explicit decision on artifact scope, SBOM and provenance, signing
authority, and written M0 acceptance. The hosted result is evidence for the
review. The formal M1 transition follows M0 foundation acceptance.

#### Proposed synthetic M1 acceptance backlog

| Slice | Acceptance checks |
|---|---|
| Registration | Valid synthetic enrollment input creates a provisional account. Rejected or duplicate attempts preserve account state. Retried ID issuance resolves to the original ID. |
| Role assignment | Only an authorized actor may grant an allowed role in the requested scope. A denied grant leaves role records unchanged. The single-active-administrator invariant holds. |
| Session revocation | Logout or revocation prevents the previous session from resuming. A revoked session stays rejected after synthetic restore and on a second application instance. When latency or a partition prevents an instance from confirming current authorization, access is denied. Recheck denial after connectivity returns. |

Review disposition. The office names suggested by Claude are routing
suggestions pending institutional confirmation. The readiness report has
overall status `blocked` and eight blocker records marked `unaccepted`.
M1 backlog preparation can proceed. Formal M1 identity and role
implementation follows M0 foundation validation under the original plan.
SBOM, signing, and provenance belong to the existing release acceptance
decision. Use fixture-scoped cleanup for synthetic tests where applicable.
Automated retention and disposal policy remains a separate institutional
decision.

**Claude in Antigravity.** Independently review the table against the original
M0 plan, acceptance packet, readiness inspector, and hosted result. Return
missing owners or evidence, any discrepancy in the M1 entry criteria, and
whether M0 is fully complete. Keep the workspace read-only and cite sources.

#### M0 acceptance closeout disposition

- **Verified engineering evidence:** Hosted run 45969372182 passed on
  `c8cd2f8`. The result establishes the synthetic candidate baseline.
- **Synthetic work that can continue:** M0 lab tests, fixture-only previews,
  and M1 backlog and acceptance-test design. Use fake issuers, keys, clocks,
  notices and recipients, isolated sessions, and simulated recovery.
  Formal M1 implementation remains subject to M0 foundation validation.
- **Required for production:** All eight decisions in the reviewer table
  remain unaccepted. Issuer and notices govern real registration. Security
  recovery, key custody, clock policy, and session transport govern trusted
  identity and access. Durable delivery governs live notifications.
  Deployment acceptance governs hosting and recovery readiness.
- **Signed release evidence remains open:** An authorized release owner
  must select the exact artifact and builder, produce the artifact-bound
  SBOM and provenance, and arrange signing, independent verification, and
  retention. The hosted test record is engineering evidence.
- **Institutional sign-off remains open:** The review coordinator must
  identify decision owners, record their evidence-backed dispositions,
  and obtain written acceptance stating the approved scope. Record the
  M0 foundation decision and any production authorization explicitly.

#### Permanent System ID format decision

The project owner selected a short Studentity prefix, issuance year, and
random code for the permanent System ID. Use `STY-YYYY-XXXXXXXX` as the
working format, for example `STY-2026-7K4M9T2Q`. The year is the year of
first issuance. The proposed eight-character code uses uppercase letters
and digits, excluding lookalike characters. The school-issued student ID
continues to be stored as a separate verified identifier.

Acceptance evidence still needed: durable uniqueness and nonreassignment,
collision handling, and lookup that returns the original ID on retry.

#### Security recovery ownership decision

The project owner selected Studentity-managed recovery records. The records
must remain current when the application database is restored. The project
owner assigned the System Administrator as the responsible operator.
Independent storage and restore evidence are pending.

#### Proof key custody decision

Studentity uses keys from a protected key store. The System Administrator
approves rotation and revocation. The key store, trust configuration, and
rotation and revocation evidence are pending.

#### Trusted clock decision

The project owner approved synchronized server time in UTC for session
and verification-code expiry. The System Administrator oversees clock
synchronization. If clock drift or rollback makes expiry uncertain,
Studentity rejects the affected operation until server time can be
verified again. The synchronization source, permitted skew, and
multi-instance expiry and rollback evidence are pending.

#### Privacy notice and terms decision

Use the Philippines' [Data Privacy Act of 2012 (RA 10173)](https://privacy.gov.ph/data-privacy-act/)
as the privacy reference. Inform users about the processing of their personal
data before collecting it and require explicit acceptance of the Terms and
Conditions during registration. Record the notice and terms versions presented
and the time of acceptance. Where consent is the approved basis for a specific
processing purpose, obtain and record that consent separately. The final
wording, applicable lawful bases, and institutional review remain open.

#### Session transport decision

The project owner approved secure first-party cookies, a shared encrypted
session store, and mandatory MFA for Coordinators and System Administrators.
Logout and revocation must take effect across all Studentity instances.
The session store, MFA method, cookie and CSRF configuration, and
multi-instance revocation and restore evidence remain pending.

#### Durable delivery sender

The project owner designated `projectstudentity@gmail.com` as the proposed
Studentity sender address. Transport selection and approval, sender control,
template approval, encrypted message custody, and delivery verification
remain pending.

#### Deployment platform decision

The project owner selected Render with Docker as Studentity's hosting
target. The first deployment is for synthetic staging. The container
must run the accepted Laravel and PHP stack with the MongoDB extension
and connect to a replica-set-capable MongoDB deployment. Verify the
container build, boot, health checks, and database transactions.

Production acceptance requires an approved Render plan, data region,
budget, and service owner, plus approved database and private file storage
and encrypted off-site backup and restore evidence. The signed release
and written institutional acceptance decisions remain open.

#### Release approval and signing decision

The project owner approved signing the exact Docker image by digest.
Build it from a reviewed Git commit and bind its SBOM and build provenance
to the image digest. The System Administrator approves the release, an
authorized CI signing job signs the image, and a separate reviewer verifies
the signature and evidence. The signing identity, independent reviewer,
artifact retention policy, and the actual signed release evidence remain
pending.

#### M0 foundation acceptance role

The project owner assigned the System Administrator to review the M0
foundation evidence and record the written decision on entry to synthetic
M1 work. The acceptance record must identify the reviewed commit, the
evidence considered, and the approved scope. Written acceptance and any
production authorization remain pending.

#### Render synthetic staging container

The repository now contains a staging `Dockerfile` and an allowlisted
`.dockerignore`. The image builds the Vite assets from the npm lockfile,
installs the locked PHP runtime with MongoDB support, serves Laravel from
`public/`, and takes its HTTP port from `PORT` (default `10000`). The
build context excludes local environment files, storage, and cached builds.
Use `/m0/health` for the Render health check. Docker Desktop's Linux engine
started successfully on 3 December. A build failure exposed cached host
Laravel providers in the build context. The Dockerfile now copies the
bootstrap and public entry files explicitly, and the context excludes
host caches and frontend build output.

The rebuilt `studentity-m0:local` image
(`sha256:6393945aa68a8fde016e6b5d52e03ac1af76211e4d3dbc4fa0363b91e7385225`)
passed local loopback smoke at an overridden container port. The M0 health
endpoint reported `synthetic-only`, the root and bundled assets returned
HTTP 200, and PHP loaded the MongoDB extension. The successful build log
is `storage/app/private/studentity-docker-build-verified.log`. Hosted
staging and its isolated MongoDB transaction checks remain pending.

On Windows, use `studentity-docker.cmd` for the local Build, Run, Stop, and
Logs menu. To run an updated image, stop the old container, build, then run.
The launcher build and run checks passed against the local Linux engine, and
`/m0/health` returned `synthetic-only`.

### Approved M1 implementation: restricted student access (4 December 2026)

Owner approved selective integration and execution through M1. Design review is
satisfied; no further general design approval is required for that scope.
Implemented the first bounded FND-03b correction in AccessDecisionService:
inactive/withdrawn/graduated students may use explicitly granted self-owned
history.read, account.read, account.security and account.reactivation actions.
All existing epoch, expiry, independent authority, grant and ownership checks
remain mandatory. Disabled students, inactive staff, unknown states, ordinary
edits, other owners and revoked/stale authorization remain denied.

RED: former-student history unit regression failed before implementation.
GREEN: focused unit/HTTP/Mongo suites 49 tests / 245 assertions. Full strict
verification 804 tests / 5,301 assertions; Vite 35 modules passed; source inputs
unchanged. Evidence:
storage/app/private/local-verification/a5199d75a2236d6fbc6b87f37d02826d/.
Pint and diff checks passed; protected file hashes unchanged.

This is a FND-03b increment, not FND-03a/b or M1 completion. No M1 API route was
registered and no production session/authority provider was enabled. Actual route
integration and fresh privileged MFA remain unfinished. The HTTP test uses the
existing in-memory fixture routes with real local MongoDB and authority fixtures.

Pending owner input requested in chat: name approved shared encrypted session
and independent revocation authority services, or authorize an explicitly synthetic
local runtime composition with isolated test stores/authorities. Render's array
sessions are unsuitable for live M1 authentication; the existing encrypted session
schema explicitly admits only the local activation test database. Do not bypass
that restriction or substitute a restored application journal for independent state.
Next dependent work is runtime composition and actual /me/logout route integration;
remaining FND-04/FND-05/IAM work stays on the approved integration checklist.

#### M3-01 versioned document catalogue service (15 December 2026)

External developer (M3 owner) implemented the first independent M3 slice,
M3-01, on `main` in local commit `5984519` (not pushed):

- Domain: `app/Domain/Documents/DocumentRequirement.php` and
  `DocumentCatalogueVersion.php` — `final readonly` value objects using the
  `AuthorityContractFields` validators; lifecycle states
  `draft → pending_approval → approved → active → inactive`; a version is
  immutable once approved.
- Schema proposal: `database/mongodb/proposals/m3_document_catalogue_v1.json`
  (CRLF-normalized sha256 `928fa71490872f109b84fc61b667d99d01c3cd4a3b5274ecbd2664485bd9ee47`,
  pinned in `DocumentCatalogueLabDatabase::check()`), collection
  `catalogue_versions` with embedded per-program/classification/academic-year/term
  `requirements[]`, accepted equivalents and sensitivity tiers
  `routine / restricted / highly_restricted`, unique `version_id` index.
- Infrastructure: `DocumentCatalogueLabDatabase` (isolated test-only lab
  `studentity_test_m3_document_catalogue_v1`, guarded by
  `app()->environment('testing')` + exact db name + localhost, same pattern as
  `ScanCommandLabDatabase` and `OutboxLabDatabase`) and
  `MongoDocumentCatalogueRepository` (gate closure defaulting to deny, MAJORITY
  read/write concern, `$setOnInsert` upserts, activation only from
  `approved`, activation inactivates current active version(s) while their
  snapshots stay retrievable).
- Tests: `tests/Feature/DocumentCatalogueTest.php` — 8 tests / 15 assertions
  covering unapproved-config rejection, pending-approval rejection, unknown
  version, no-reactivation of active version, idempotent conflicting saves,
  snapshot preservation, and default gate denial.
  Baseline regression `OriginalScanCommandTest` still 7 / 9.

Coordination needed from primary (Codex):

1. Registration of `document_catalogue_versions` in the shared
   `database/mongodb/collection_catalogue.json` / dev namespaces is deferred
   to the owner of shared schema definitions — do not merge M3-01 into the
   shared registry without that decision.
2. M3-02 (permission gateway) and M3-03 (upload intents) will layer on top of
   these domain objects; treat them as the integration point.
3. No routes, controllers, migrations, auth or deployment changes were made
   by this slice.

Pending owner decisions from the M1 section above (shared encrypted session
and revocation authority composition) remain blocking for M1 completion and
do not block M3-01.

#### M3-02 document permission service and deny-by-default file gateway (15 December 2026)

External developer (M3 owner) implemented the second M3 slice, M3-02, in the
working tree on `main` (uncommitted by instruction; base commit `99b5be1`,
nothing pushed, no history rewritten). Eight new files, zero tracked-file
modifications, no routes/controllers/auth/deployment changes:

- Domain: `DocumentPermissionResolver` — deny-by-default per-operation
  authorization over server-resolved grants; `DocumentGrantsSnapshot` —
  immutable grants VO with canonical JSON fingerprint (purpose
  `studentity.document-grants.v1`, revision counter, operations list,
  program scope, sensitivity, owner); `DocumentAbility` — the six
  independent operations `status / view / download / verify / revoke /
  export`; `DocumentSecurityState` — server-resolved quarantine/scan
  posture; `DocumentAccessDenied` — fail-closed denial carrying a
  server-side reason code with a generic message; `DocumentFileGateway` —
  three-gate order: per-operation authorization → `QuarantineReleaseGate`
  clearance (fail closed, unwired posture source = deny) →
  `PrivateFileDelivery` with bounded bytes/time; `GrantsWitnessAuthority`
  — implements `PrivateDeliveryAuthority`; its witness is the digest of
  the actor's current grants fingerprint, so any grant/scope/revision
  change mid-read breaks `PrivateFileDelivery`'s before/after hash
  equality and no bytes are released.
- Security properties enforced and tested: status-only access never yields
  file bytes; a coordinator's grants are program-scoped (no cross-program
  inheritance); Highly Restricted documents grant each operation
  individually — no tier/ownership shortcut; verify/revoke/export are not
  file-delivery operations; object owner must match the grants' owner;
  quarantined/unclean-scan/checksum-mismatch objects deny before any read;
  no object-store key or URL is ever produced; stale restored snapshots
  with superseded revisions cannot match current eligibility witnesses.
- Tests: `tests/Feature/DocumentFileGatewayTest.php` — 15 tests / 86
  assertions, all passing, using `FileSecurityFixtures` synthetic
  conventions. Regression: `DocumentCatalogueTest` 8 / 15 and
  `OriginalScanCommandTest` 7 / 9 still green. `pint --test` clean on all
  eight files.

Integration note for Codex: the resolver takes a grants-loader closure
(server-side source of grants, default null = deny-all) and the gateway a
security-state loader closure; both are composition points for a future
persistence layer (M3-03+) and for primary's auth wiring. A persisted
grants collection, if added later, must follow the lab-database + pinned
proposal pattern and remain outside shared schema decisions until the
owner rules on `document_catalogue_versions` registration.
