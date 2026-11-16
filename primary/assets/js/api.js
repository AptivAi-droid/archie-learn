// The only way the app talks to the server. Contract: docs/primary/API.md.
const ROOT = ((window.ARCHIE_PRIMARY && window.ARCHIE_PRIMARY.apiUrl) || '').replace(/\/+$/, '');
const TIMEOUT_MS = 15000;

export class ApiError extends Error {
  constructor(message, status = 0, code = null, fields = null) {
    super(message);
    this.status = status;   // 0 = could not reach the server (offline or timed out)
    this.code = code;
    this.fields = fields;
  }
  get offline() { return this.status === 0; }
}

export async function api(method, path, { body, token } = {}) {
  const controller = new AbortController();
  const timer = window.setTimeout(() => controller.abort(), TIMEOUT_MS);
  let response;
  try {
    response = await fetch(`${ROOT}/api/v1/${path}`, {
      method,
      headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}), ...(token ? { Authorization: `Bearer ${token}` } : {}) },
      body: body ? JSON.stringify(body) : undefined,
      signal: controller.signal,
      cache: 'no-store',
      credentials: 'omit',
      referrerPolicy: 'no-referrer',
    });
  } catch {
    throw new ApiError('No connection right now.', 0, 'NETWORK');
  } finally {
    window.clearTimeout(timer);
  }
  let data = null;
  try { data = await response.json(); } catch { /* empty or non-JSON body */ }
  if (!response.ok) {
    throw new ApiError((data && data.error) || 'Something went wrong. Please try again.', response.status, data && data.code, data && data.errors);
  }
  return data;
}
