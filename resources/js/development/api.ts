export class ApiError extends Error {
  constructor(public status: number, message: string) { super(message); }
}
export async function api<T>(path: string, method = 'GET', data?: Record<string, unknown>): Promise<T> {
  const csrf = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11);
  const response = await fetch(path, { method, credentials: 'same-origin', headers: {
    Accept: 'application/json', ...(data ? { 'Content-Type': 'application/json' } : {}),
    ...(csrf ? { 'X-XSRF-TOKEN': decodeURIComponent(csrf) } : {}),
  }, body: data ? JSON.stringify(data) : undefined });
  if (!response.ok) {
    const message = response.status === 401 ? 'Your session ended. Sign in again before saving.'
      : response.status === 419 ? 'Your security token expired. Refresh it and retry your save.'
      : response.status === 409 ? 'A newer draft or conflicting save exists. Load the latest saved version before editing again.'
      : response.status === 422 ? 'Check the form values and supported fields before saving.'
      : response.status === 429 ? 'Too many attempts. Wait one minute before trying again.'
      : response.status === 503 ? 'Storage is temporarily unavailable. Your edits are still here; retry the pending save.'
      : 'The request could not be completed. Your edits are still here.';
    throw new ApiError(response.status, message);
  }
  return response.status === 204 ? undefined as T : response.json() as Promise<T>;
}
