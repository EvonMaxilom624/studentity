# Student profile and BSIT questionnaire configuration - review candidate v0.1

Prepared 16 December 2026. **Proposal only: inactive, unapproved, not deployed or imported.**
The current hosted reviewer workflow stays available. This candidate does not turn
reviewer accounts or their saved drafts into student records.

## Review files

- [Structured configuration](m2_student_configuration_candidate_v1.json): source hashes, 30 inventory items, 20 catalogue candidates, 18 source-form prompts plus one owner-derived digital disambiguator, activation gates and version rules.
- [Field decision sheet](m2_student_field_review_v1.csv): one row per item with proposed requirement, limit, condition, source, SRS trace and review notes.

All current `collection_rule` values are `not_collected`, permissions are empty/default-deny,
and all runtime/submission/import switches are false. `proposed_collection_rule`
records a recommendation for review, not an accepted collection permission.
This envelope is not an insertable MongoDB record; null approval/UUID references must
never be converted into fabricated approvals or seeded records.

## Sources and evidence

Requirements authority: finalized SRS v1.1 in `../Documentations/R2 Requirement Finalization/`.
Content reference: `../Documentations/Profiling Form.pdf`, one scanned page, zero
extractable-text pages and zero AcroForm fields. The sample contains handwriting and
a signature. Only printed labels/prompts were transcribed; no handwritten personal
values, signature, sample answers or identities were copied.

The PDF was rendered and visually inspected. It identifies a Bachelor of Science in
Information Technology interview form under the Department of Information Technology.
This does not itself authorize a program/campus record, branding, data collection or
an official printable template. A clean institution-authorized blank template is missing.
The JSON binds the PDF, SRS, API specification and accepted collection catalogue by SHA-256.

## Proposed student journey

1. Register using an approved program, department and year-level reference, plus one
   of the six SRS classifications. All academic choices remain **provisional**.
2. Verify the actual email channel and authenticate through the accepted M1 runtime.
   Public registration remains closed until a mail provider and security composition work.
3. Complete own profile drafts; provisional/unverified identity does not prevent
   initial questionnaire drafting (FR-ID-003).
4. Complete the initial BSIT form once for the first BSIT profiling cycle. Reuse its
   acknowledged history during later annual renewals; do not re-ask it automatically.
5. Review full answers, type the student name and actively check the approved declaration.
   Bind the exact answer/form/catalogue/notice versions and server timestamp atomically.
6. Submit only within the approved calendar/scope. Missing documents do not automatically
   prevent form submission. Display identity, enrollment, documents and certificate status separately.
7. Record a real face-to-face interview later through an authorized scoped coordinator.
   Interview facts are separate from the student questionnaire and do not affect completion
   percentage or certificate eligibility.

## Proposed field decisions

| Group | Recommendation | Important limitation |
|---|---|---|
| Registration | Program, department, year level, classification required | Approved references only; no default IDs, year values or verified facts |
| Shared profile | Name and postal address required | Purposes/privacy classification/retention/access still need approval; Unicode names allowed |
| Senior-high history | Attended selector; school and strand conditional on attendance | Neither/both-pathway behavior needs content review |
| Tertiary/vocational history | Attended selector; school and course/program conditional | These are prior-study facts, not current verified academic assignment |
| School address | Address of the last school attended | Owner clarified 16 December: derive pathway when only one is attended; require a last-school selection when both apply |
| Initial BSIT questionnaire | Seven core prompts required; talents and sports optional | Once per initial BSIT cycle; all proposed limits remain reviewable |
| Portrait | Required initial portrait, reused on renewal | Separate M3 private-object gate; excluded from question percentage; no invented PDF portrait box |
| Acknowledgment | Fresh typed full name plus explicit declaration | Exact notice/legal wording and printing notation not approved |
| Interview facts | Coordinator-only actual date, interviewer, attendance, remarks | Date stays blank on initial print until the real event; remarks not publicly printed by default |

The six classification labels are exactly: Incoming Freshman, Continuing/Regular,
Transferee, Returning/Readmission, Shiftee, Second-Course (FR-ID-001).
Year-level choices, active academic year/terms, program and department UUIDs have not
been supplied and are not inferred from the current date or sample footer.

### Initial BSIT prompts transcribed from printed labels

| Key | Printed prompt | Proposed rule |
|---|---|---|
| `bsit_first_choice` | Is BSIT your first choice? | Required Yes/No |
| `bsit_first_choice_reason` | Why? | Required for Yes and No, pending content-owner confirmation |
| `bsit_motivation` | What motivates you to take BSIT program/course? | Required narrative |
| `bsit_course_perception` | What is your perception on the course? | Required narrative |
| `bsit_practitioner_perception` | What is your perception on IT practitioners (in terms of their behavior, attitude, skills, ability and outlook in life)? | Required narrative |
| `bsit_course_background` | Do you have any background on the course and its graduates? | Required narrative, preserving printed response type |
| `bsit_five_year_outlook` | How do you imagine yourself five years from now as an IT graduate? | Required narrative |
| `talents` | Talent (singing, dancing, etc.): | Optional |
| `sports` | Sport (basketball, volleyball, etc.): | Optional |

Proposed technical limits: name160 characters; school/course names200; strand120;
addresses500; required narratives2000 each; talents/sports500; coordinator remarks2000.
These are engineering recommendations, not limits established by the scan or institutional policy.
Full accepted text must print legibly with approved continuation pages; no silent truncation.
Student-sensitive extended family, parent/guardian, occupation, socioeconomic and scholarship
information remains excluded unless separately justified and approved (FR-PRO-001/002).

### Owner decision recorded - school address

On 16 December 2026, the owner specified: **the last school attended, whichever pathway
it belongs to**. The candidate adds `last_school_pathway` only as a digital disambiguation
control when both senior-high and tertiary/vocational history apply. With one attended
pathway, the server derives the association. The original printed label remains
"Address of the School"; no additional printed box is authorized by this decision.
This is recorded as technical direction, not institutional content/privacy approval.

## Access and provenance

- Student: own eligible drafts/answers only. No self-verification, role, System ID,
  official Student ID linkage, coordinator facts or university approval fields.
- Coordinator: approved field visibility for assigned program only; no direct
  overwrite of student questionnaire answers. Real interview facts use separate records.
- System Administrator: approved configuration publication and reasoned proposals;
  no manufactured student attestation. Privileged changes retain applicable MFA controls.
- Reports, exports and print: separate approved field entitlements; default deny.
  Internal remarks are not automatically included in student copies.
- Submitted form/catalogue/answer/acknowledgment versions are immutable. Later
  versions do not rewrite historical submissions or use the current form to re-render old facts.

Completion uses valid answered **applicable required** questions only. Boolean `false`
is a valid answer, not an unanswered value. Optional, not-applicable, portrait, identity,
enrollment, documents and interview facts contribute nothing to that denominator.
When no required questions apply, display a neutral not-applicable result, not automatic100%.
Only approved changes may recalculate pending drafts; acknowledged records retain their rules.

## Existing storage/API mapping - no migration performed

Use existing `field_catalogue_versions.fields[]`, `form_versions.questions[]`,
`calendar_versions`, `annual_profiles`, `profile_revisions`, `student_acknowledgments`
and `interview_events`; preserve the 62-collection baseline and unique student/year invariant.
Do not create a parallel official profile collection or promote `development_profile_revisions`.
Field catalogue status values are draft/approved/active/retired in the actual catalogue;
form versions additionally support pending_approval. Do not invent a new stored enum.
Encryption/field-entitlement adapters and publication transactions need implementation
review before writing any official answer snapshots.

Existing API specification paths (relative to its configured API base):

| Method | Existing path | Student-configuration integration |
|---|---|---|
| GET | `/programs` | Activated approved choices only |
| GET | `/academic-years` | Approved years/terms/calendar references |
| GET | `/forms/active` | Exact active approved questionnaire/catalogue |
| POST | `/students/{studentId}/annual-profiles` | Create or return own student-year profile |
| GET | `/annual-profiles/{profileId}` | Authorized profile/current revision |
| PATCH | `/annual-profiles/{profileId}/draft` | Own optimistic, recoverable save |
| POST | `/annual-profiles/{profileId}/acknowledged-submissions` | Fresh authenticated official acknowledgment |
| GET | `/annual-profiles/{profileId}/print` | Version-bound, permission-filtered approved print |

These are reference contracts, not claims that those endpoints are active in Render.
The reviewer `/api/v1/development/*` routes remain separate and functional.

## Decisions required before official activation

1. **OD-02:** authorize the clean blank template, branding, mapping and continuation pages.
2. **OD-05/07/27:** approve exact fields, purposes, validation/limits, privacy classes,
   legal-basis references, retention and role-specific actions. Review the owner-resolved
   last-school address/conditional chooser, attendance selectors and whether Why? applies
   to both first-choice answers.
3. **OD-04:** approve exact immutable privacy notice/declaration and typed-name print notation.
   The JSON contains explicitly draft declaration wording only; notice content is left null.
4. **OD-08:** supply the approved calendar/year/terms, effective dates, policy timezone
   and correction boundaries. Asia/Manila is the ADR-backed candidate, not an invented approval.
5. **OD-03:** accept actual-interview date treatment, remaining blank until coordinator records the event.
6. Accept the real M1 student composition and configure actual email delivery. Reviewer
   access does not grant a System Administrator appointment or institutional publishing authority.

Project-owner technical review and competent university academic/privacy authorization
are distinct. Record actual evidence references; do not infer them from approval of development work.

## Focused checks for the next implementation slice

- Unknown/unapproved fields rejected without writes; missing approvals or inactive form denied.
- Required boolean No/false counts as answered; each school condition changes only its own required fields.
- Both attended pathways work without forced mutual exclusion; require a last-school chooser only when both apply. Reject a selected pathway that was not attended; derive it when exactly one was attended.
- Hidden/not-collected answers are rejected in new writes; historical versions remain preserved.
- Optional talents/sports absent -> no completion penalty; portrait/interview/doc gates remain separate.
- Acknowledgment rejected for wrong content/form/catalogue/notice hash, prechecked/absent declaration,
  forged actor, stale session, reused incompatible request ID or concurrent stale revision.
- No repeated initial BSIT questionnaire on renewal; approved destination-program change preserves history.
- No sample handwriting/signature in configuration, initial print or seeded records.
- Interview date blank before event, actual approved coordinator value afterwards; old PDFs stay immutable.
- Long text continues on approved extra pages; no clipping/truncation or internal-note leakage.

## Current delivery

Prepared configuration and CSV, reconciled with source PDF/SRS/API and accepted collection shapes.
Validated JSON/CSV structure, stable field/question keys, conditional references, exact
classification labels, default-deny flags and source hashes. No application code, SRS,
Blueprint, migrations, MongoDB data or Render configuration changed. No full test/build run
is needed for this inactive documentation/configuration proposal.

## Owner local-testing authorization checked (16 December 2026)

Read `../Documentations/Studentity_Student_Configuration_Approval.md` version 1.0
completely. Its status is under review, institutional approval pending. It authorizes
local solo testing only; it supersedes the previously proposed participant pilot.
It does not authorize hosted student collection, hosted institutional roles, official
calendar records, branding, certificates or a final privacy notice. Existing restricted
hosted reviewer drafts remain separate and preserved.

Candidate metadata is now `m2-student-config-v0.2`; source approval hash recorded.
Owner technically approves proposed fields for local testing, including required
Why? for either first-choice answer, optional talents/sports, conditional schools,
and address limited to barangay, municipality/city and province. No street address
or house number is required. All institutional activation flags remain false.

Local test mail may be inspected without delivery. After provider configuration,
external checks may target only `projectstudentity@gmail.com`. No messages may be
sent to illustrative `.test` accounts or other recipients. The console check does
not create accounts or modify credentials. Sender/provider credentials remain pending.
