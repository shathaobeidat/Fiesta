/**
 * Fiesta Admin: API client (Fetch API + Laravel Sanctum SPA authentication).
 *
 * - Authentication is a Laravel session cookie (HttpOnly). Nothing secret is
 *   stored in localStorage or readable by JavaScript.
 * - Laravel sets an XSRF-TOKEN cookie (via /sanctum/csrf-cookie). We send it
 *   back as the X-XSRF-TOKEN header on every state-changing request.
 */

const API_BASE = '/api/admin';

export class ApiError extends Error {
  constructor(status, message, errors = {}) {
    super(message);
    this.status = status;
    this.errors = errors; // Laravel validation errors: { field: [messages] }
  }
}

function readCookie(name) {
  const match = document.cookie.split('; ').find((row) => row.startsWith(name + '='));
  return match ? decodeURIComponent(match.split('=')[1]) : null;
}

/** Ask Laravel for a fresh CSRF cookie. */
export async function ensureCsrfCookie(force = false) {
  if (!force && readCookie('XSRF-TOKEN')) return;
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
}

function buildUrl(path, query) {
  const url = new URL(API_BASE + path, window.location.origin);
  if (query) {
    Object.entries(query).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, value);
    });
  }
  return url;
}

/**
 * api('/customers', { query: { search: 'lina' } })
 * api('/categories', { method: 'POST', body: { name: 'Catering' } })
 */
export async function api(path, { method = 'GET', body, query, retry = true } = {}) {
  const isWrite = method !== 'GET';
  if (isWrite) await ensureCsrfCookie();

  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  const xsrf = readCookie('XSRF-TOKEN');
  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf;

  let response;
  try {
    response = await fetch(buildUrl(path, query), {
      method,
      headers,
      credentials: 'same-origin',
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch (networkError) {
    throw new ApiError(0, 'Unable to reach the server. Check your connection and try again.');
  }

  // CSRF token expired: refresh it once and retry.
  if (response.status === 419 && retry) {
    await ensureCsrfCookie(true);
    return api(path, { method, body, query, retry: false });
  }

  let payload = null;
  const text = await response.text();
  if (text) {
    try { payload = JSON.parse(text); } catch { payload = null; }
  }

  if (response.ok) return payload;

  const message = payload?.message || defaultMessage(response.status);

  // Session ended or this account lost admin access: go back to sign-in.
  if (response.status === 401 && !path.startsWith('/login')) {
    window.location.href = '/admin/login?expired=1';
    // Keep the promise pending so pages do not flash an error before redirecting.
    return new Promise(() => {});
  }
  if (response.status === 403 && !path.startsWith('/login')) {
    window.location.href = '/admin/login?denied=1';
    return new Promise(() => {});
  }

  throw new ApiError(response.status, message, payload?.errors || {});
}

function defaultMessage(status) {
  switch (status) {
    case 404: return 'The requested record could not be found.';
    case 419: return 'Your session expired. Please refresh the page.';
    case 422: return 'Please check the highlighted fields.';
    case 429: return 'Too many requests. Please wait a moment and try again.';
    default: return status >= 500 ? 'Something went wrong on the server. Please try again.' : 'The request could not be completed.';
  }
}
