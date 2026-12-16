/**
 * Connected synthetic M1 console for the implemented IAM-01 … IAM-05 rows.
 *
 * Deliberately separate from resources/js/preview/**: that tree stays an API-free design surface
 * (docs/proposals/m1_identity_access_integration_v1.md conflict #12 — "do not connect live auth to
 * that preview configuration"). Nothing here persists credentials, OTPs, reset/invitation tokens or
 * provisioning URIs: values live in component state for one request, nothing is logged, and
 * secret-bearing response fields stay masked until revealed once in this page.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { FormEvent, ReactElement, ReactNode } from 'react';
import {
    CLASSIFICATIONS,
    SyntheticM1Api,
    type ChallengeStart,
    type Classification,
    type DuplicateAction,
    type DuplicatePage,
    type DuplicatePreview,
    type IdentityDecision,
    type MfaEnrollmentStart,
    type RegistrationInput,
    type RiskTier,
    type SelfProfile,
} from './api';
import { describeProblem, isProblemError, type Problem } from './transport';
import './auth-console.css';
import { LocalFirstLogin } from './LocalFirstLogin';

type Values = Record<string, string>;
type Held = Record<string, string>;

interface FieldSpec {
    name: string;
    label: string;
    kind?: 'text' | 'password' | 'number' | 'select';
    options?: readonly string[];
    placeholder?: string;
    help?: string;
}

interface PanelProps {
    id: string;
    title: string;
    endpoint: string;
    purpose: ReactNode;
    fields: FieldSpec[];
    submit: (values: Values, held: Held) => Promise<unknown>;
    /** Ids (never secrets) lifted out of this panel's own response to prefill a dependent panel. */
    publish?: (result: unknown) => Held;
    held?: Held;
    gate?: 'session' | 'staff';
    note?: ReactNode;
    onDone?: () => void;
    /** Hands this panel's published ids back to the page so a dependent panel can prefill. */
    onPublishedIds?: (patch: Held) => void;
}

/** Response keys that carry a secret and must not be rendered or copied by default. */
const SECRET_KEYS = ['provisioningUri', 'previewToken'];

function maskSecrets(value: unknown): { shown: unknown; hidden: string[] } {
    if (typeof value !== 'object' || value === null || Array.isArray(value)) {
        return { shown: value, hidden: [] };
    }
    const source = value as Record<string, unknown>;
    const copy: Record<string, unknown> = { ...source };
    const hidden: string[] = [];
    for (const key of SECRET_KEYS) {
        if (typeof copy[key] === 'string') {
            copy[key] = '«held in this page’s memory only — reveal once, never into a file, log or screenshot»';
            hidden.push(key);
        }
    }

    return { shown: copy, hidden };
}

/** Splits a separated field into a distinct list and enforces the server's cardinality locally. */
function listed(value: string | undefined, min: number, max: number, label: string): string[] {
    const items = (value ?? '').split(/[\s,]+/).map((part) => part.trim()).filter((part) => part !== '');
    if (items.length < min || items.length > max) {
        throw new Error(`${label} requires ${min}–${max} distinct values; ${items.length} given.`);
    }
    if (new Set(items).size !== items.length) {
        throw new Error(`${label} must be distinct.`);
    }

    return items;
}

function required(value: string | undefined, label: string): string {
    const text = (value ?? '').trim();
    if (text === '') {
        throw new Error(`${label} is required.`);
    }

    return text;
}

function trimmed(value: string | undefined): string | undefined {
    const text = (value ?? '').trim();

    return text === '' ? undefined : text;
}

function integer(value: string | undefined, label: string): number {
    const text = required(value, label);
    if (!/^\d+$/.test(text)) {
        throw new Error(`${label} must be an integer.`);
    }

    return Number(text);
}

function Panel(props: PanelProps): ReactElement {
    const { id, title, endpoint, purpose, fields, submit, publish, held, gate, note, onDone, onPublishedIds } = props;
    const [values, setValues] = useState<Values>(() => {
        const seeded: Values = {};
        for (const field of fields) {
            seeded[field.name] = '';
        }

        return seeded;
    });
    const [busy, setBusy] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);
    const [problem, setProblem] = useState<Problem | null>(null);
    const [result, setResult] = useState<unknown>(null);
    const [revealed, setRevealed] = useState(false);
    const [retryLeft, setRetryLeft] = useState(0);
    const [waitNote, setWaitNote] = useState(false);
    const timer = useRef<number | null>(null);

    // Prefill ids published by a sibling panel without overwriting anything already typed.
    useEffect(() => {
        if (!held) {
            return;
        }
        setValues((current) => {
            const next = { ...current };
            for (const field of fields) {
                const incoming = held[field.name];
                if (incoming !== undefined && incoming !== '' && current[field.name] === '') {
                    next[field.name] = incoming;
                }
            }

            return next;
        });
    }, [held, fields]);

    useEffect(() => () => {
        if (timer.current !== null) {
            window.clearInterval(timer.current);
        }
    }, []);

    const startCountdown = useCallback((seconds: number) => {
        setRetryLeft(seconds);
        if (timer.current !== null) {
            window.clearInterval(timer.current);
        }
        timer.current = window.setInterval(() => {
            setRetryLeft((left) => {
                if (left <= 1) {
                    if (timer.current !== null) {
                        window.clearInterval(timer.current);
                        timer.current = null;
                    }
                    setWaitNote(true);
                }

                return Math.max(0, left - 1);
            });
        }, 1000);
    }, []);

    const send = useCallback(async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setBusy(true);
        setLocalError(null);
        setProblem(null);
        setResult(null);
        setRevealed(false);
        setWaitNote(false);
        try {
            const response = await submit(values, held ?? {});
            setResult(response);
            const lifted = publish?.(response);
            if (lifted) {
                onPublishedIds?.(lifted);
            }
        } catch (error) {
            if (isProblemError(error)) {
                setProblem(error);
                if (error.status === 429 && error.retryAfter !== null) {
                    startCountdown(error.retryAfter);
                }
            } else {
                setLocalError(error instanceof Error
                    ? error.message
                    : 'The request was not sent: the closed request contract rejected it locally.');
            }
        } finally {
            setBusy(false);
            onDone?.();
        }
    }, [held, onDone, onPublishedIds, publish, startCountdown, submit, values]);

    const blocked = busy || retryLeft > 0 || gate === 'session' || gate === 'staff';

    return (
        <section className="m1-panel" aria-labelledby={`${id}-title`}>
            <header className="m1-panel-head">
                <h3 id={`${id}-title`}>{title}</h3>
                <code>{endpoint}</code>
                {gate === 'session' ? <span className="m1-pill">needs a session</span> : null}
                {gate === 'staff' ? <span className="m1-pill">needs a staff grant</span> : null}
            </header>
            <p className="m1-purpose">{purpose}</p>
            <form onSubmit={send} noValidate>
                {fields.map((field) => (
                    <label key={field.name} className="m1-field">
                        <span className="m1-label">{field.label}</span>
                        {field.kind === 'select' ? (
                            <select
                                name={field.name}
                                value={values[field.name] ?? ''}
                                onChange={(e) => setValues({ ...values, [field.name]: e.target.value })}
                            >
                                {(field.options ?? []).map((option) => (
                                    <option key={option} value={option}>{option}</option>
                                ))}
                            </select>
                        ) : (
                            <input
                                name={field.name}
                                type={field.kind === 'password' ? 'password' : field.kind === 'number' ? 'number' : 'text'}
                                value={values[field.name] ?? ''}
                                autoComplete={field.kind === 'password' ? 'new-password' : 'off'}
                                spellCheck={false}
                                placeholder={field.placeholder}
                                onChange={(e) => setValues({ ...values, [field.name]: e.target.value })}
                            />
                        )}
                        {field.help ? <small className="m1-help">{field.help}</small> : null}
                    </label>
                ))}
                <div className="m1-row">
                    <button type="submit" disabled={blocked}>
                        {retryLeft > 0 ? `Throttled · retry in ${retryLeft}s` : busy ? 'Sending…' : 'Send'}
                    </button>
                    <button
                        type="button"
                        className="m1-ghost"
                        onClick={() => {
                            const cleared: Values = {};
                            for (const field of fields) {
                                cleared[field.name] = '';
                            }
                            setValues(cleared);
                            setResult(null);
                            setProblem(null);
                            setLocalError(null);
                        }}
                    >Clear</button>
                </div>
            </form>
            {note ? <p className="m1-note">{note}</p> : null}
            {localError ? <p className="m1-result m1-bad" role="alert">{localError}</p> : null}
            {problem ? (
                <div className="m1-result m1-bad" role="alert">
                    <strong>{problem.status} · {problem.code}</strong>
                    <p>{describeProblem(problem)}</p>
                    {problem.correlationId ? <p className="m1-meta">Correlation ID {problem.correlationId}</p> : null}
                    {waitNote ? <p className="m1-meta">The retry window has elapsed — the panel is enabled again.</p> : null}
                </div>
            ) : null}
            {result !== null ? (
                <div className="m1-result m1-ok" role="status">
                    {(() => {
                        const { shown, hidden } = maskSecrets(result);
                        const display = revealed ? result : shown;

                        return (
                            <>
                                <strong>Response</strong>
                                {hidden.length > 0 ? (
                                    <button type="button" className="m1-ghost" onClick={() => setRevealed(current => !current)}>
                                        {revealed ? 'Hide' : 'Reveal'} {hidden.join(' and ')}
                                    </button>
                                ) : null}
                                <pre>{typeof display === 'string' ? display : JSON.stringify(display, null, 2)}</pre>
                            </>
                        );
                    })()}
                </div>
            ) : null}
        </section>
    );
}

const MAILBOX_BLOCKER = 'Blocked upstream: OTPs, reset tokens and invitation tokens are written only to the encrypted synthetic mailbox in the authority database, and no runtime endpoint or artisan command reads it. Paste the value recovered through the documented test procedure ($crypto->cipher()->open(...)); this console never invents one.';

export interface AuthConsoleProps {
    api?: SyntheticM1Api;
}

export default function AuthConsole({ api }: AuthConsoleProps): ReactElement {
    const service = useMemo(() => api ?? new SyntheticM1Api(), [api]);
    const [profile, setProfile] = useState<SelfProfile | null>(null);
    const [mfaSession, setMfaSession] = useState(false);
    const [availability, setAvailability] = useState<'unknown' | 'live' | 'signed-out' | 'offline'>('unknown');
    const [status, setStatus] = useState('Bootstrapping the synthetic session and CSRF cookie…');
    const [held, setHeld] = useState<Held>({});
    const [preview, setPreview] = useState<DuplicatePreview | null>(null);

    const refresh = useCallback(async (): Promise<void> => {
        try {
            setProfile(await service.me());
            setMfaSession(false);
            setAvailability('live');
            setStatus('Session active on the synthetic runtime.');
        } catch (error) {
            if (!isProblemError(error)) {
                setAvailability('offline');
                setStatus('Transport failure while probing the runtime.');

                return;
            }
            if (error.status === 403) {
                // A denied /me never grants staff access. Enable only the MFA
                // controls; their backend rechecks the actual session/permit.
                setProfile(null);
                setMfaSession(true);
                setAvailability('signed-out');
                setStatus('Account access is pending or denied. Complete MFA enrollment or verification below; other protected actions remain unavailable.');
            } else if (error.status === 401) {
                setMfaSession(false);
                setProfile(null);
                setAvailability('signed-out');
                setStatus('Runtime reachable; this browser has no session yet.');
            } else if (error.status === 404) {
                setMfaSession(false);
                setProfile(null);
                setAvailability('offline');
                setStatus('404 from /api/v1: the synthetic overlay is off, or this origin is not the loopback host.');
            } else {
                setStatus(`${error.status} ${error.code} — ${describeProblem(error)}`);
            }
        }
    }, [service]);

    useEffect(() => {
        let cancelled = false;
        (async () => {
            try {
                await service.bootstrap();
                if (!cancelled) {
                    await refresh();
                }
            } catch (error) {
                if (cancelled) {
                    return;
                }
                setAvailability('offline');
                setStatus(isProblemError(error)
                    ? `CSRF bootstrap failed: ${error.status} ${error.code} — ${describeProblem(error)}`
                    : 'CSRF bootstrap failed: the synthetic runtime is unreachable from this origin.');
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [service, refresh]);

    const keepIds = useCallback((patch: Held) => {
        setHeld((current) => ({ ...current, ...patch }));
    }, []);

    const roles = profile?.effectiveRoles ?? [];
    const staff = roles.some((role) => role !== 'student');
    const signedIn = profile !== null;

    return (
        <div className="m1-console">
            <header className="m1-bar">
                <div>
                    <h2>Studentity · synthetic M1 auth console</h2>
                    <p className="m1-sub">Synthetic loopback data only. Real institutions, accounts and mail are never contacted.</p>
                </div>
                <p className={`m1-status m1-${availability}`} role="status" aria-live="polite">{status}</p>
                <dl className="m1-profile">
                    <div><dt>State</dt><dd>{profile?.accountState ?? '—'}</dd></div>
                    <div><dt>Roles</dt><dd>{roles.length > 0 ? roles.join(', ') : '—'}</dd></div>
                    <div><dt>System ID</dt><dd>{profile?.systemId ?? '—'}</dd></div>
                    <div><dt>Principal</dt><dd>{profile?.id ?? '—'}</dd></div>
                </dl>
                <div className="m1-row">
                    <button type="button" onClick={() => void refresh()}>Refresh session</button>
                    <button
                        type="button"
                        disabled={!signedIn && !mfaSession}
                        onClick={async () => {
                            try {
                                await service.logout();
                            } catch (error) {
                                setStatus(isProblemError(error)
                                    ? `${error.status} ${error.code} — ${describeProblem(error)}`
                                    : 'Sign-out failed.');
                            }
                            await refresh();
                        }}
                    >Sign out</button>
                </div>
            </header>

            <LocalFirstLogin />
            {availability === 'offline' ? (
                <div className="m1-blocked">
                    <h3>Console inert</h3>
                    <p>The connected panels stay hidden until the synthetic overlay answers on this loopback origin. Required:</p>
                    <ul>
                        <li><code>STUDENTITY_SYNTHETIC_M1=true</code> with <code>APP_ENV=local</code></li>
                        <li>local MongoDB replica set <code>rs0</code> on 127.0.0.1:27017, with the authority database seeded</li>
                        <li>the page served from the exact <code>APP_URL</code> origin — a different port is rejected 419 by the Origin admission check, so there is no Vite dev-server origin here</li>
                    </ul>
                </div>
            ) : (
                <main className="m1-grid">
                    <Panel
                        id="register"
                        title="IAM-01 · Start registration"
                        endpoint="POST /api/v1/auth/registrations"
                        purpose="Reserves the account as provisional and opens the email challenge. Program, department, year level and both notice pins are checked against the server-authoritative catalogue, so a mismatch answers 422 and a missing pin answers 503."
                        fields={[
                            { name: 'email', label: 'Email', placeholder: 'learner@example.invalid', help: 'Must end in @example.invalid, otherwise 422.' },
                            { name: 'password', label: 'Password (optional)', kind: 'password', help: '10–72 characters, no NUL byte. Omit for an OTP-only account.' },
                            { name: 'programId', label: 'Program ID', placeholder: 'lowercase UUIDv4', help: 'Must exist in the authority academic_catalogue pin.' },
                            { name: 'departmentId', label: 'Department ID', placeholder: 'lowercase UUIDv4', help: 'Must be the department the server maps to that program.' },
                            { name: 'yearLevel', label: 'Year level', kind: 'number', help: 'An integer present in the pin’s yearLevels array.' },
                            { name: 'classification', label: 'Classification', kind: 'select', options: CLASSIFICATIONS },
                            { name: 'termsVersion', label: 'Terms version', placeholder: 'official notice version label', help: 'Max 40 printable ASCII characters.' },
                            { name: 'noticeVersion', label: 'Notice version', placeholder: 'official notice version label' },
                        ]}
                        note="Blocked upstream: no read endpoint exposes the academic_catalogue pin or the notice versions, so this metadata must be copied from the seeded fixture rather than discovered here."
                        publish={(response): Held => ((response as ChallengeStart)?.challengeId ? { challengeId: (response as ChallengeStart).challengeId } : {})}
                        onPublishedIds={keepIds}
                        submit={(values) => {
                            const body: RegistrationInput = {
                                email: required(values.email, 'Email'),
                                programId: required(values.programId, 'Program ID'),
                                departmentId: required(values.departmentId, 'Department ID'),
                                yearLevel: integer(values.yearLevel, 'Year level'),
                                classification: required(values.classification, 'Classification') as Classification,
                                termsVersion: required(values.termsVersion, 'Terms version'),
                                noticeVersion: required(values.noticeVersion, 'Notice version'),
                                acknowledged: true,
                            };
                            const password = trimmed(values.password);
                            if (password !== undefined) {
                                body.password = password;
                            }

                            return service.startRegistration(body);
                        }}
                    />

                    <Panel
                        id="register-verify"
                        title="IAM-01 · Complete registration"
                        endpoint="POST /api/v1/auth/email-verifications"
                        purpose="Consumes the one-use mailbox code and provisions the student with a permanent System ID. Replay, expiry or a sixth guess answers 409."
                        fields={[
                            { name: 'challengeId', label: 'Challenge ID', help: 'Prefilled from the registration start response.' },
                            { name: 'oneTimeCode', label: 'One-time code', placeholder: '4–12 digits' },
                        ]}
                        held={held}
                        note={MAILBOX_BLOCKER}
                        onDone={() => void refresh()}
                        submit={(values) => service.verifyRegistration(
                            required(values.challengeId, 'Challenge ID'),
                            required(values.oneTimeCode, 'One-time code'),
                        )}
                    />

                    <Panel
                        id="login"
                        title="IAM-02 · Password sign-in"
                        endpoint="POST /api/v1/auth/sessions/password"
                        purpose="Email, System ID or verified university identifier plus password. A non-student principal reports mfaPending and continues into MFA verification; already being signed in answers 409."
                        fields={[
                            { name: 'identifier', label: 'Identifier', placeholder: 'email · System ID · university ID' },
                            { name: 'password', label: 'Password', kind: 'password' },
                        ]}
                        onDone={() => void refresh()}
                        submit={(values) => service.loginWithPassword(
                            required(values.identifier, 'Identifier'),
                            required(values.password, 'Password'),
                        )}
                    />

                    <Panel
                        id="otp-start"
                        title="IAM-03 · Start email OTP"
                        endpoint="POST /api/v1/auth/sessions/otp-challenges"
                        purpose="202 with a neutral message. The recipient-keyed throttle answers 429 with Retry-After 30; the IP-keyed one uses 60."
                        fields={[{ name: 'email', label: 'Email', placeholder: 'learner@example.invalid' }]}
                        note={MAILBOX_BLOCKER}
                        publish={(response): Held => ((response as ChallengeStart)?.challengeId ? { otpChallengeId: (response as ChallengeStart).challengeId } : {})}
                        onPublishedIds={keepIds}
                        submit={(values) => service.startOtpLogin(required(values.email, 'Email'))}
                    />

                    <Panel
                        id="otp-verify"
                        title="IAM-03 · Verify email OTP"
                        endpoint="POST /api/v1/auth/sessions/otp-verifications"
                        purpose="Exchanges the mailbox code for a session. Expired, replayed or over-limit codes answer 401/409 and rotate the token."
                        fields={[
                            { name: 'challengeId', label: 'Challenge ID', help: 'Prefilled from the OTP start response.' },
                            { name: 'oneTimeCode', label: 'One-time code' },
                        ]}
                        held={{ challengeId: held.otpChallengeId ?? '' }}
                        onDone={() => void refresh()}
                        submit={(values) => service.verifyOtpLogin(
                            required(values.challengeId, 'Challenge ID'),
                            required(values.oneTimeCode, 'One-time code'),
                        )}
                    />

                    <Panel
                        id="reset-start"
                        title="IAM-03 · Start password reset"
                        endpoint="POST /api/v1/auth/password-reset-requests"
                        purpose="Always 202 accepted. The token reaches only the mailbox of a single verified current alias."
                        fields={[{ name: 'email', label: 'Email', placeholder: 'learner@example.invalid' }]}
                        note={MAILBOX_BLOCKER}
                        submit={(values) => service.startPasswordReset(required(values.email, 'Email'))}
                    />

                    <Panel
                        id="reset-complete"
                        title="IAM-03 · Complete password reset"
                        endpoint="POST /api/v1/auth/password-reset-completions"
                        purpose="Rotates the credential, revokes every session for the account and invalidates this browser session. There is no automatic re-login — sign in again afterwards."
                        fields={[
                            { name: 'token', label: 'Reset token', placeholder: 'uuid.64-hex' },
                            { name: 'newPassword', label: 'New password', kind: 'password', help: '10–72 characters.' },
                        ]}
                        onDone={() => void refresh()}
                        submit={(values) => service.completePasswordReset(
                            required(values.token, 'Reset token'),
                            required(values.newPassword, 'New password'),
                        )}
                    />

                    <Panel
                        id="notices"
                        title="IAM-04 · Acknowledge notices"
                        endpoint="POST /api/v1/me/notice-acknowledgments"
                        gate={signedIn ? undefined : 'session'}
                        purpose="Records acknowledgment of a pinned terms and privacy notice version for the signed student. acknowledged is always boolean true, and a non-student context answers 403."
                        fields={[
                            { name: 'termsVersion', label: 'Terms version' },
                            { name: 'noticeVersion', label: 'Notice version' },
                        ]}
                        submit={(values) => service.acknowledgeNotices(
                            required(values.noticeVersion, 'Notice version'),
                            required(values.termsVersion, 'Terms version'),
                        )}
                    />

                    <Panel
                        id="mfa-start"
                        title="IAM-04 · Start MFA enrollment"
                        endpoint="POST /api/v1/me/mfa-enrollments"
                        gate={signedIn || mfaSession ? undefined : 'session'}
                        purpose="Returns the enrollment id plus a provisioning URI carrying the TOTP seed. Needs an open bootstrap permit (403 without one) and no existing credential (409 with one)."
                        fields={[{ name: 'password', label: 'Current password', kind: 'password' }]}
                        publish={(response): Held => ((response as MfaEnrollmentStart)?.challengeId
                            ? { enrollmentId: (response as MfaEnrollmentStart).challengeId }
                            : {})}
                        onPublishedIds={keepIds}
                        submit={(values) => service.startMfaEnrollment(required(values.password, 'Password'))}
                    />

                    <Panel
                        id="mfa-confirm"
                        title="IAM-04 · Confirm MFA enrollment"
                        endpoint="POST /api/v1/me/mfa-enrollments/{id}/confirm"
                        gate={signedIn || mfaSession ? undefined : 'session'}
                        purpose="Confirms the pending enrollment with a 6-digit authenticator code and rotates the session. The body carries oneTimeCode only; the id travels in the path."
                        fields={[
                            { name: 'enrollmentId', label: 'Enrollment ID', help: 'Prefilled from the enrollment start response.' },
                            { name: 'oneTimeCode', label: 'Authenticator code', placeholder: '6 digits' },
                        ]}
                        held={held}
                        onDone={() => void refresh()}
                        submit={(values) => service.confirmMfaEnrollment(
                            required(values.enrollmentId, 'Enrollment ID'),
                            required(values.oneTimeCode, 'Authenticator code'),
                        )}
                    />

                    <Panel
                        id="mfa-verify"
                        title="IAM-04 · Verify MFA"
                        endpoint="POST /api/v1/auth/sessions/mfa-verifications"
                        gate={signedIn || mfaSession ? undefined : 'session'}
                        purpose="Completes a sign-in that reported mfaPending. The challenge id is optional and must match the pinned credential when supplied."
                        fields={[
                            { name: 'oneTimeCode', label: 'Authenticator code', placeholder: '6 digits' },
                            { name: 'challengeId', label: 'Credential ID (optional)' },
                        ]}
                        onDone={() => void refresh()}
                        submit={(values) => service.verifyMfa(
                            required(values.oneTimeCode, 'Authenticator code'),
                            trimmed(values.challengeId),
                        )}
                    />

                    <Panel
                        id="invite"
                        title="IAM-04 · Invite coordinator"
                        endpoint="POST /api/v1/admin/coordinator-invitations"
                        gate={staff ? undefined : 'staff'}
                        purpose="Creates the invitation and returns only its record id; the acceptance token goes to the mailbox."
                        fields={[
                            { name: 'email', label: 'Invitee email', placeholder: 'staff@example.invalid' },
                            { name: 'programId', label: 'Program ID', placeholder: 'lowercase UUIDv4' },
                            { name: 'permissionKeys', label: 'Permission keys (optional)', placeholder: 'up to 3 distinct keys', help: 'More than three, or duplicates, answer 422.' },
                        ]}
                        note={MAILBOX_BLOCKER}
                        submit={(values) => service.inviteCoordinator(
                            required(values.email, 'Email'),
                            required(values.programId, 'Program ID'),
                            trimmed(values.permissionKeys) ? listed(values.permissionKeys, 1, 3, 'Permission keys') : undefined,
                        )}
                    />

                    <Panel
                        id="accept"
                        title="IAM-04 · Accept invitation"
                        endpoint="POST /api/v1/auth/coordinator-invitation-acceptances"
                        purpose="Public acceptance that must run with no active session — signed in answers 409. On success the session rotates, so refresh to see the new grants."
                        fields={[
                            { name: 'token', label: 'Invitation token', placeholder: 'uuid.64-hex' },
                            { name: 'newPassword', label: 'New password', kind: 'password', help: '10–72 characters.' },
                        ]}
                        note={signedIn ? 'A session is currently active, so this endpoint will answer 409. Sign out first.' : undefined}
                        onDone={() => void refresh()}
                        submit={(values) => service.acceptCoordinatorInvitation(
                            required(values.token, 'Invitation token'),
                            required(values.newPassword, 'New password'),
                        )}
                    />

                    <Panel
                        id="revoke"
                        title="IAM-04 · Revoke role grant"
                        endpoint="POST /api/v1/admin/role-grants/{grantId}/revoke"
                        gate={staff ? undefined : 'staff'}
                        purpose="Revokes an active grant. The body carries decision: 'revoke' plus a reason and an optional evidence reference."
                        fields={[
                            { name: 'grantId', label: 'Grant ID', placeholder: 'lowercase UUIDv4' },
                            { name: 'reason', label: 'Reason' },
                            { name: 'evidenceRef', label: 'Evidence reference (optional)' },
                        ]}
                        submit={(values) => service.revokeRoleGrant(
                            required(values.grantId, 'Grant ID'),
                            required(values.reason, 'Reason'),
                            trimmed(values.evidenceRef),
                        )}
                    />

                    <Panel
                        id="student"
                        title="IAM-05 · Read student identity"
                        endpoint="GET /api/v1/students/{studentId}"
                        gate={staff ? undefined : 'staff'}
                        purpose="Fetches the identity projection. The student id must be a UUID and the endpoint rejects any query string at all with 422, so this call sends none."
                        fields={[{ name: 'studentId', label: 'Student ID', placeholder: 'lowercase UUIDv4' }]}
                        submit={(values) => service.readStudent(required(values.studentId, 'Student ID'))}
                    />

                    <Panel
                        id="identity"
                        title="IAM-05 · Record identity decision"
                        endpoint="POST /api/v1/students/{studentId}/identity-verifications"
                        gate={staff ? undefined : 'staff'}
                        purpose="Applies a verified, rejected or conflict decision with 2–6 distinct university evidence UUIDs and a risk tier. Each accepted decision bumps the identity revision."
                        fields={[
                            { name: 'studentId', label: 'Student ID' },
                            { name: 'decision', label: 'Decision', kind: 'select', options: ['verified', 'rejected', 'conflict'] },
                            { name: 'riskTier', label: 'Risk tier', kind: 'select', options: ['standard', 'heightened'] },
                            { name: 'refs', label: 'University evidence UUIDs', placeholder: '2–6 distinct UUIDs, space separated' },
                            { name: 'reason', label: 'Reason (optional)', help: 'Max 500 characters.' },
                        ]}
                        submit={(values) => service.verifyIdentity(required(values.studentId, 'Student ID'), {
                            decision: required(values.decision, 'Decision') as IdentityDecision,
                            riskTier: required(values.riskTier, 'Risk tier') as RiskTier,
                            universityEvidenceRefs: listed(values.refs, 2, 6, 'Evidence references'),
                            ...(trimmed(values.reason) ? { reason: required(values.reason, 'Reason') } : {}),
                        })}
                    />

                    <Panel
                        id="cases"
                        title="IAM-05 · List duplicate cases"
                        endpoint="GET /api/v1/admin/duplicate-cases"
                        gate={staff ? undefined : 'staff'}
                        purpose="Cursor-paged admin listing. Only limit (1–50, default 20) and cursor (UUID) are accepted; any other query key answers 422."
                        fields={[
                            { name: 'limit', label: 'Limit', kind: 'number', placeholder: 'default 20' },
                            { name: 'cursor', label: 'Cursor (optional)', placeholder: 'nextCursor from the previous page' },
                        ]}
                        publish={(response): Held => ((response as DuplicatePage)?.nextCursor ? { cursor: (response as DuplicatePage).nextCursor as string } : {})}
                        onPublishedIds={keepIds}
                        submit={(values) => service.listDuplicateCases({
                            ...(trimmed(values.limit) ? { limit: integer(values.limit, 'Limit') } : {}),
                            ...(trimmed(values.cursor) ? { cursor: required(values.cursor, 'Cursor') } : {}),
                        })}
                    />

                    <Panel
                        id="preview"
                        title="IAM-05 · Preview duplicate impact"
                        endpoint="POST /api/v1/admin/duplicate-cases/{caseId}/preview"
                        gate={staff ? undefined : 'staff'}
                        purpose="Opens a short-lived impact preview with 6–60 distinct evidence UUIDs. The issued token and version stay in this page's memory for the decision panel."
                        fields={[
                            { name: 'caseId', label: 'Case ID', placeholder: 'lowercase UUIDv4' },
                            { name: 'action', label: 'Action', kind: 'select', options: ['link', 'merge', 'dismiss'] },
                            { name: 'refs', label: 'Evidence UUIDs', placeholder: '6–60 distinct UUIDs' },
                            { name: 'reason', label: 'Reason' },
                        ]}
                        publish={(response) => {
                            const issued = response as DuplicatePreview;
                            if (issued?.previewToken) {
                                setPreview(issued);
                            }

                            return {};
                        }}
                        submit={(values) => service.previewDuplicate(required(values.caseId, 'Case ID'), {
                            action: required(values.action, 'Action') as DuplicateAction,
                            evidenceRefs: listed(values.refs, 6, 60, 'Evidence references'),
                            reason: required(values.reason, 'Reason'),
                        })}
                    />

                    <Panel
                        id="decide"
                        title="IAM-05 · Decide duplicate case"
                        endpoint="POST /api/v1/admin/duplicate-cases/{caseId}/decisions"
                        gate={staff ? undefined : 'staff'}
                        purpose={(
                            <>
                                Transport supplement: sends <code>X-Studentity-Preview</code> with the issued token and
                                <code> impactVersion</code> equal to that preview’s version as a string. A stale preview, or a
                                body whose command hash differs from the previewed one, answers 409.
                            </>
                        )}
                        fields={[
                            { name: 'caseId', label: 'Case ID', placeholder: 'lowercase UUIDv4' },
                            { name: 'action', label: 'Action', kind: 'select', options: ['link', 'merge', 'dismiss'] },
                            { name: 'refs', label: 'Evidence UUIDs', placeholder: 'must reproduce the previewed command' },
                            { name: 'reason', label: 'Reason' },
                        ]}
                        note={preview === null
                            ? 'No preview held yet — run the preview panel first. This panel will not send a guessed token.'
                            : `Holding preview version ${preview.version} (in memory only).`}
                        onDone={() => void refresh()}
                        submit={async (values) => {
                            if (preview === null) {
                                throw new Error('Decide requires a preview issued by this page; run the preview panel first.');
                            }

                            return service.decideDuplicate(required(values.caseId, 'Case ID'), preview, {
                                action: required(values.action, 'Action') as DuplicateAction,
                                evidenceRefs: listed(values.refs, 6, 60, 'Evidence references'),
                                reason: required(values.reason, 'Reason'),
                            });
                        }}
                    />
                </main>
            )}

            <footer className="m1-foot">
                <p>
                    Cookie-only Sanctum SPA transport with the current runtime session cookie. CSRF replayed as
                    {' '}<code>X-XSRF-TOKEN</code> from the encrypted cookie, one renew-and-replay on 419, no bearer token and no
                    synthesized <code>_token</code>. Request bodies carry exactly the allow-listed keys, and every response is
                    treated as uncacheable per <code>Cache-Control: no-store</code>.
                </p>
                {signedIn && !staff ? (
                    <p>This session reports only the default student grant, so the staff-gated panels stay disabled.</p>
                ) : null}
            </footer>
        </div>
    );
}
