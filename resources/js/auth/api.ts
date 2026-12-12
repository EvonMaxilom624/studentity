/**
 * Typed wrappers for the implemented synthetic IAM-01 … IAM-05 rows.
 *
 * Every request body is closed: the controllers compare the submitted key set against a literal
 * allow-list and answer 422 for anything extra, so each builder below emits exactly those keys and
 * nothing else. No builder accepts or emits an `_token` field — CSRF travels as `X-XSRF-TOKEN`.
 */
import { M1Client, Problem, bootstrapCsrf } from './transport';

export const EXAMPLE_SUFFIX = '@example.invalid';
export const PREVIEW_HEADER = 'X-Studentity-Preview';

/** Server classifications from the frozen identity contract (RegistrationApiInput::CLASSIFICATIONS). */
export const CLASSIFICATIONS = [
    'Incoming Freshman',
    'Continuing/Regular',
    'Transferee',
    'Returning/Readmission',
    'Shiftee',
    'Second-Course',
] as const;

export type Classification = (typeof CLASSIFICATIONS)[number];
export type IdentityDecision = 'verified' | 'rejected' | 'conflict';
export type RiskTier = 'standard' | 'heightened';
export type DuplicateAction = 'link' | 'merge' | 'dismiss';

export interface SelfProfile {
    id: string;
    systemId: string | null;
    accountState: string;
    effectiveRoles: string[];
}

export interface ChallengeStart {
    challengeId: string;
    expiresAt: string;
    message: string;
}

export interface Accepted {
    accepted: boolean;
}

export interface SessionState {
    authenticated: boolean;
    mfaPending: boolean;
}

export interface DuplicateCase {
    id: string;
    status: string;
    members: string[];
    version: number;
}

export interface DuplicatePage {
    items: DuplicateCase[];
    nextCursor?: string;
}

export interface DuplicatePreview {
    previewToken: string;
    version: number;
    affectedCount: number;
    warnings: string[];
}

export interface StudentRecord {
    id: string;
    systemId: string | null;
    accountState: string;
    programId: string;
    identityStatus: string;
    identityRevision: number;
    universityId: string | null;
    certificateEligible: boolean;
}

export interface RegistrationInput {
    email: string;
    password?: string;
    programId: string;
    departmentId: string;
    yearLevel: number;
    classification: Classification;
    termsVersion: string;
    noticeVersion: string;
    acknowledged: true;
}

export interface MfaEnrollmentStart {
    challengeId: string;
    /** Carries the TOTP seed. Render once for QR entry only: never log, persist or copy it anywhere. */
    provisioningUri: string;
}

/** Guards against silently sending a body key the endpoint does not allow-list. */
function assertKeys<T extends object>(body: T, allowed: readonly string[]): T {
    const extra = Object.keys(body).filter((key) => !allowed.includes(key));
    if (extra.length > 0) {
        throw new Error(`Closed request contract violated: unexpected keys ${extra.join(', ')}`);
    }

    return body;
}

export class SyntheticM1Api {
    readonly client: M1Client;

    constructor(client?: M1Client) {
        this.client = client ?? new M1Client({ onCsrfRenew: () => this.bootstrap() });
    }

    /** `GET /sanctum/csrf-cookie` → 204; the CSRF cookie itself comes from the session middleware. */
    bootstrap(): Promise<void> {
        return bootstrapCsrf();
    }

    /**
     * Runtime availability probe. `GET /api/v1/me` is the cheapest route behind
     * RequireSyntheticRuntime: 404 means the synthetic overlay is off or the request was not
     * loopback-hosted, 401 means the overlay is live but this browser has no session yet.
     */
    async probeRuntime(): Promise<'available' | 'signed-out' | 'unavailable'> {
        try {
            await this.me();

            return 'available';
        } catch (error) {
            const problem = error as Problem;
            if (problem.status === 401) {
                return 'signed-out';
            }

            return 'unavailable';
        }
    }

    // --- IAM-01 registration -------------------------------------------------------------

    /** POST /auth/registrations — 200 `{challengeId, expiresAt, message}`. OTP goes to the mailbox only. */
    startRegistration(input: RegistrationInput): Promise<ChallengeStart> {
        const body = assertKeys({ ...input }, [
            'email', 'password', 'programId', 'departmentId', 'yearLevel', 'classification',
            'termsVersion', 'noticeVersion', 'acknowledged',
        ]);

        return this.client.post<ChallengeStart>('/auth/registrations', body);
    }

    /** POST /auth/email-verifications — 200 with the provisioned self profile. */
    verifyRegistration(challengeId: string, oneTimeCode: string): Promise<SelfProfile> {
        const body = assertKeys({ challengeId, oneTimeCode }, ['challengeId', 'oneTimeCode']);

        return this.client.post<SelfProfile>('/auth/email-verifications', body);
    }

    // --- IAM-02 / IAM-03 sessions --------------------------------------------------------

    /** POST /auth/sessions/password — 200 `{authenticated, mfaPending}`; 409 if already signed in. */
    loginWithPassword(identifier: string, password: string): Promise<SessionState> {
        const body = assertKeys({ identifier, password }, ['identifier', 'password']);

        return this.client.post<SessionState>('/auth/sessions/password', body);
    }

    /** DELETE /auth/sessions/current — 200 `{accepted: true}`. */
    logout(): Promise<Accepted> {
        return this.client.delete<Accepted>('/auth/sessions/current');
    }

    /** POST /auth/sessions/otp-challenges — 202 neutral start; recipient throttle answers 429 / 30 s. */
    startOtpLogin(email: string): Promise<Accepted | { challengeId: string; expiresAt: string; message: string }> {
        const body = assertKeys({ email }, ['email']);

        return this.client.post('/auth/sessions/otp-challenges', body);
    }

    /** POST /auth/sessions/otp-verifications — 200 `{authenticated, mfaPending}`. */
    verifyOtpLogin(challengeId: string, oneTimeCode: string): Promise<SessionState> {
        const body = assertKeys({ challengeId, oneTimeCode }, ['challengeId', 'oneTimeCode']);

        return this.client.post<SessionState>('/auth/sessions/otp-verifications', body);
    }

    /** POST /auth/password-reset-requests — 202 `{accepted: true}`; proof lands in the mailbox. */
    startPasswordReset(email: string): Promise<Accepted> {
        const body = assertKeys({ email }, ['email']);

        return this.client.post<Accepted>('/auth/password-reset-requests', body);
    }

    /**
     * POST /auth/password-reset-completions — 200 `{accepted: true}`.
     * The controller logs out and invalidates the session: this never auto-signs the user in.
     */
    completePasswordReset(token: string, newPassword: string): Promise<Accepted> {
        const body = assertKeys({ token, newPassword }, ['token', 'newPassword']);

        return this.client.post<Accepted>('/auth/password-reset-completions', body);
    }

    /** GET /me — 200 self profile, behind account.read on the current session. */
    me(): Promise<SelfProfile> {
        return this.client.get<SelfProfile>('/me');
    }

    // --- IAM-04 notices, MFA, coordinators ----------------------------------------------

    /** POST /me/notice-acknowledgments — 200 `{accepted: true}`; `acknowledged` must be boolean true. */
    acknowledgeNotices(noticeVersion: string, termsVersion: string): Promise<Accepted> {
        const body = assertKeys({ noticeVersion, termsVersion, acknowledged: true as const },
            ['noticeVersion', 'termsVersion', 'acknowledged']);

        return this.client.post<Accepted>('/me/notice-acknowledgments', body);
    }

    /** POST /me/mfa-enrollments — 200 `{challengeId, provisioningUri}` (secret-bearing response). */
    startMfaEnrollment(password: string): Promise<MfaEnrollmentStart> {
        const body = assertKeys({ password }, ['password']);

        return this.client.post<MfaEnrollmentStart>('/me/mfa-enrollments', body);
    }

    /** POST /me/mfa-enrollments/{enrollmentId}/confirm — 200 `{authenticated, mfaPending: false}`. */
    confirmMfaEnrollment(enrollmentId: string, oneTimeCode: string): Promise<SessionState> {
        const body = assertKeys({ oneTimeCode }, ['oneTimeCode']);

        return this.client.post<SessionState>(
            `/me/mfa-enrollments/${encodeURIComponent(enrollmentId)}/confirm`,
            body,
        );
    }

    /** POST /auth/sessions/mfa-verifications — 200 `{authenticated, mfaPending: false}`. */
    verifyMfa(oneTimeCode: string, challengeId?: string): Promise<SessionState> {
        const body = challengeId === undefined
            ? assertKeys({ oneTimeCode }, ['oneTimeCode'])
            : assertKeys({ oneTimeCode, challengeId }, ['oneTimeCode', 'challengeId']);

        return this.client.post<SessionState>('/auth/sessions/mfa-verifications', body);
    }

    /** POST /admin/coordinator-invitations — 200 `{id}` (token itself only reaches the mailbox). */
    inviteCoordinator(email: string, programId: string, permissionKeys?: string[]): Promise<{ id: string }> {
        const body = permissionKeys === undefined
            ? assertKeys({ email, programId }, ['email', 'programId', 'permissionKeys'])
            : assertKeys({ email, programId, permissionKeys }, ['email', 'programId', 'permissionKeys']);

        return this.client.post<{ id: string }>('/admin/coordinator-invitations', body);
    }

    /** POST /auth/coordinator-invitation-acceptances — public, 200 `{accepted: true}`, 409 when signed in. */
    acceptCoordinatorInvitation(token: string, newPassword: string): Promise<Accepted> {
        const body = assertKeys({ token, newPassword }, ['token', 'newPassword']);

        return this.client.post<Accepted>('/auth/coordinator-invitation-acceptances', body);
    }

    /** POST /admin/role-grants/{grantId}/revoke — 200 `{accepted: true}`. */
    revokeRoleGrant(grantId: string, reason: string, evidenceRef?: string): Promise<Accepted> {
        const body = evidenceRef === undefined
            ? assertKeys({ decision: 'revoke' as const, reason }, ['decision', 'reason', 'evidenceRef'])
            : assertKeys({ decision: 'revoke' as const, reason, evidenceRef }, ['decision', 'reason', 'evidenceRef']);

        return this.client.post<Accepted>(`/admin/role-grants/${encodeURIComponent(grantId)}/revoke`, body);
    }

    // --- IAM-05 identity and duplicate review --------------------------------------------

    /**
     * GET /students/{studentId} — no query string is permitted at all (`abort_if($r->query() !== [], 422)`),
     * so this call must not carry params.
     */
    readStudent(studentId: string): Promise<StudentRecord> {
        return this.client.get<StudentRecord>(`/students/${encodeURIComponent(studentId)}`);
    }

    /** POST /students/{studentId}/identity-verifications — 200 `{id, decision}`. */
    verifyIdentity(studentId: string, input: { decision: IdentityDecision; riskTier: RiskTier; universityEvidenceRefs: string[]; reason?: string }): Promise<{ id: string; decision: string }> {
        // The controller allow-lists `reason` so it is accepted when present; it is simply omitted here.
        const body = assertKeys({ ...input }, ['decision', 'riskTier', 'universityEvidenceRefs', 'reason']);

        return this.client.post<{ id: string; decision: string }>(
            `/students/${encodeURIComponent(studentId)}/identity-verifications`,
            body,
        );
    }

    /** GET /admin/duplicate-cases?limit&cursor — only these two query keys are allowed. */
    listDuplicateCases(query?: { limit?: number; cursor?: string }): Promise<DuplicatePage> {
        return this.client.get<DuplicatePage>('/admin/duplicate-cases', query ?? {});
    }

    /** POST /admin/duplicate-cases/{caseId}/preview — 200 `{previewToken, version, affectedCount, warnings}`. */
    previewDuplicate(caseId: string, input: { action: DuplicateAction; evidenceRefs: string[]; reason: string }): Promise<DuplicatePreview> {
        const body = assertKeys({ ...input }, ['action', 'evidenceRefs', 'impactVersion', 'reason']);

        return this.client.post<DuplicatePreview>(`/admin/duplicate-cases/${encodeURIComponent(caseId)}/preview`, body);
    }

    /**
     * POST /admin/duplicate-cases/{caseId}/decisions — transport supplement: requires the
     * `X-Studentity-Preview` header holding the issued opaque token plus `impactVersion`
     * equal to that preview's version as a string, otherwise 409.
     */
    decideDuplicate(
        caseId: string,
        preview: DuplicatePreview,
        input: { action: DuplicateAction; evidenceRefs: string[]; reason: string },
    ): Promise<Accepted> {
        const body = assertKeys(
            { ...input, impactVersion: String(preview.version) },
            ['action', 'evidenceRefs', 'impactVersion', 'reason'],
        );

        return this.client.post<Accepted>(
            `/admin/duplicate-cases/${encodeURIComponent(caseId)}/decisions`,
            body,
            { [PREVIEW_HEADER]: preview.previewToken },
        );
    }
}
