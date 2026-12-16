/**
 * Synthetic M1 transport layer (IAM-01 … IAM-05).
 *
 * Cookie-only Sanctum SPA session: no bearer token is ever constructed, stored or sent.
 * CSRF rides the encrypted `XSRF-TOKEN` cookie through axios' default `X-XSRF-TOKEN` header.
 * `_token` is never synthesized client-side — the cookie value the browser sees is encrypted,
 * so it cannot be replayed as a plaintext body token.
 */
import axios, { AxiosError, AxiosInstance, AxiosRequestConfig } from 'axios';

export const API_ROOT = '/api/v1';
export const CSRF_PATH = '/sanctum/csrf-cookie';

export type ProblemCode =
    | 'bad_request'
    | 'conflict'
    | 'authentication_required'
    | 'permission_denied'
    | 'not_found'
    | 'csrf_mismatch'
    | 'validation_failed'
    | 'throttled'
    | 'security_state_unavailable'
    | 'session_fence_rejected'
    | 'session_transport_unavailable'
    | 'internal_error'
    | string;

export interface Problem {
    status: number;
    code: ProblemCode;
    title: string;
    correlationId: string;
    retryAfter: number | null;
}

export function isProblem(value: unknown): value is Problem {
    return typeof value === 'object' && value !== null
        && typeof (value as Problem).status === 'number'
        && typeof (value as Problem).code === 'string';
}

function toProblem(error: AxiosError): Problem {
    const status = error.response?.status ?? 0;
    const body: unknown = error.response?.data;
    if (isProblem(body)) {
        const header = error.response?.headers?.['retry-after'];
        const retry = typeof header === 'string' ? Number.parseInt(header, 10) : NaN;

        return {
            status,
            code: body.code,
            title: typeof body.title === 'string' ? body.title : 'Request failed',
            correlationId: typeof body.correlationId === 'string' ? body.correlationId : '',
            retryAfter: Number.isFinite(retry) && retry > 0 ? retry : null,
        };
    }

    return {
        status,
        code: status === 0 ? 'network_unreachable' : 'internal_error',
        title: status === 0 ? 'Synthetic runtime unreachable' : 'Unexpected response',
        correlationId: '',
        retryAfter: null,
    };
}

const PROBLEM_JSON = 'application/problem+json';

const COPY: Record<string, string> = {
    bad_request: 'The request was rejected by the closed request contract.',
    conflict: 'Conflict: this challenge, preview or session state is no longer usable here.',
    authentication_required: 'Sign in against the synthetic session to continue.',
    permission_denied: 'The current session is not authorized for this action.',
    not_found: 'Not found.',
    csrf_mismatch: 'The CSRF token expired with the session. Bootstrap a new cookie and retry.',
    validation_failed: 'A field was rejected: only documented keys, formats and ranges are accepted.',
    throttled: 'Too many attempts. Wait for the retry window before trying again.',
    security_state_unavailable: 'Synthetic security state unavailable (authority catalogue or session transport).',
    session_fence_rejected: 'The encrypted session fence rejected this session cookie. Start a new bootstrap.',
    session_transport_unavailable: 'The encrypted session store is unreachable. Check the local MongoDB rs0 runtime.',
    internal_error: 'Unexpected server error. Report the correlation ID.',
    network_unreachable: 'Could not reach the local synthetic runtime on 127.0.0.1.',
};

export function describeProblem(problem: Problem): string {
    const base = COPY[problem.code] ?? `${problem.title} (${problem.code})`;

    return problem.retryAfter !== null ? `${base} Retry after ${problem.retryAfter}s.` : base;
}

export interface ClientOptions {
    /** Renews the CSRF cookie. Invoked at most once per failed request, before its single replay. */
    onCsrfRenew?: () => Promise<void>;
}

interface Attempt {
    method: 'get' | 'post' | 'delete';
    path: string;
    payload?: unknown;
    headers?: Record<string, string>;
    allowCsrfRetry: boolean;
}

export class M1Client {
    private readonly http: AxiosInstance;

    constructor(private readonly options: ClientOptions = {}) {
        this.http = axios.create({
            baseURL: API_ROOT,
            withCredentials: true,
            xsrfCookieName: 'XSRF-TOKEN',
            xsrfHeaderName: 'X-XSRF-TOKEN',
            headers: { Accept: `application/json, ${PROBLEM_JSON}` },
        });
        this.http.interceptors.request.use((config) => {
            // Defense in depth: this SPA never carries an Authorization header.
            delete config.headers.Authorization;
            delete config.headers.authorization;

            return config;
        });
    }

    /**
     * Requests carry closed bodies: the payload must contain exactly the keys the target controller
     * allow-lists (`abort_if(array_diff(array_keys($request->all()), [...]) !== [], 422)`).
     * GET payloads become the query string; the identity read endpoint rejects any query at all.
     */
    async send<T>(attempt: Attempt): Promise<T> {
        const config: AxiosRequestConfig = {
            method: attempt.method,
            url: attempt.path,
            ...(attempt.method === 'get'
                ? { params: (attempt.payload ?? {}) as Record<string, unknown> }
                : { data: attempt.payload ?? {} }),
            ...(attempt.headers ? { headers: attempt.headers } : {}),
        };
        try {
            const response = await this.http.request<T>(config);

            return response.data as T;
        } catch (error) {
            if (!(error instanceof AxiosError)) {
                throw error;
            }
            const problem = toProblem(error);
            const renewable = problem.status === 419
                && attempt.allowCsrfRetry
                && attempt.path !== CSRF_PATH
                && this.options.onCsrfRenew !== undefined;
            if (renewable) {
                await this.options.onCsrfRenew!();

                return this.send<T>({ ...attempt, allowCsrfRetry: false });
            }
            throw problem;
        }
    }

    get<T>(path: string, query?: unknown): Promise<T> {
        return this.send<T>({ method: 'get', path, payload: query, allowCsrfRetry: false });
    }

    getWithHeaders<T>(path: string, headers: Record<string, string>): Promise<T> {
        return this.send<T>({ method: 'get', path, headers, allowCsrfRetry: true });
    }

    post<T>(path: string, body?: unknown, headers?: Record<string, string>): Promise<T> {
        return this.send<T>({ method: 'post', path, payload: body, headers, allowCsrfRetry: true });
    }

    delete<T>(path: string, body?: unknown): Promise<T> {
        return this.send<T>({ method: 'delete', path, payload: body, allowCsrfRetry: true });
    }
}

export function isProblemError(error: unknown): error is Problem {
    return isProblem(error);
}

/** Root client for the pre-API CSRF bootstrap: `/sanctum/csrf-cookie` is outside `/api/v1`. */
function csrfHttp(): AxiosInstance {
    return axios.create({ withCredentials: true, xsrfCookieName: 'XSRF-TOKEN', xsrfHeaderName: 'X-XSRF-TOKEN' });
}

/**
 * Establishes the synthetic session and its CSRF cookie. The endpoint answers 204 and sets no
 * cookie itself — `PreventRequestForgery` emits the encrypted `XSRF-TOKEN` via the session
 * middleware, so the browser stores it and axios replays it as `X-XSRF-TOKEN`.
 */
export async function bootstrapCsrf(http: AxiosInstance = csrfHttp()): Promise<void> {
    let response;
    try { response = await http.get(CSRF_PATH, { headers: { Accept: PROBLEM_JSON } }); }
    catch (error) { throw error instanceof AxiosError ? toProblem(error) : error; }
    if (response.status !== 204) {
        throw {
            status: response.status,
            code: 'csrf_mismatch',
            title: 'CSRF bootstrap returned an unexpected status',
            correlationId: '',
            retryAfter: null,
        } satisfies Problem;
    }
}

/**
 * Deterministic wait honouring `Retry-After` (60 s IP-keyed, 30 s recipient-keyed challenge starts).
 * `sleep` is injectable so callers and tests control the clock instead of blocking the UI.
 */
export async function awaitRetryWindow(
    problem: Problem,
    sleep: (ms: number) => Promise<void> = (ms) => new Promise((resolve) => setTimeout(resolve, ms)),
): Promise<void> {
    if (problem.retryAfter !== null && problem.retryAfter > 0) {
        await sleep(problem.retryAfter * 1000);
    }
}
