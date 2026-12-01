const BASE_URL = (import.meta.env.VITE_API_URL || '/api').replace(/\/+$/, '');
const TOKEN_KEY = 'hissa_api_token';
const EXPIRY_EVENT = 'hissa:session-expired';

export const session = {
  token: () => sessionStorage.getItem(TOKEN_KEY),
  save: (token) => sessionStorage.setItem(TOKEN_KEY, token),
  clear: () => sessionStorage.removeItem(TOKEN_KEY),
  onExpiry(callback) {
    window.addEventListener(EXPIRY_EVENT, callback);
    return () => window.removeEventListener(EXPIRY_EVENT, callback);
  },
};

export class ApiError extends Error {
  constructor(message, status = 0, errors = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

async function request(path, { method = 'GET', body, params, auth = true, blob = false, key } = {}) {
  const url = new URL(BASE_URL + path, window.location.origin);
  Object.entries(params || {}).forEach(([name, value]) => {
    if (value !== '' && value != null) url.searchParams.set(name, value);
  });

  const token = auth ? session.token() : null;
  const headers = { Accept: 'application/json' };
  if (token) headers.Authorization = 'Bearer ' + token;
  if (key) headers['Idempotency-Key'] = key;
  const isForm = body instanceof FormData;
  if (body != null && !isForm) headers['Content-Type'] = 'application/json';

  let response;
  try {
    response = await fetch(url, {
      method,
      headers,
      body: body == null || isForm ? body : JSON.stringify(body),
      cache: 'no-store',
      signal: AbortSignal.timeout(30_000),
    });
  } catch {
    throw new ApiError('The API could not be reached. Check your connection and try again.');
  }

  if (!response.ok) {
    const detail = await response.json().catch(() => null);
    let message = detail?.message || 'The request failed.';
    if (response.status >= 500) message = 'The API is unavailable. Try again shortly.';
    if (response.status === 429) {
      const wait = Number(response.headers.get('Retry-After'));
      message = wait > 0 ? 'Too many requests. Try again in ' + wait + ' seconds.' : 'Too many requests. Wait a moment before trying again.';
    }
    if (token && token === session.token() && (response.status === 401 || (response.status === 403 && message === 'This account is suspended.'))) {
      window.dispatchEvent(new CustomEvent(EXPIRY_EVENT, { detail: response.status === 401 ? 'Your session expired. Please log in again.' : message }));
    }
    throw new ApiError(message, response.status, detail?.errors);
  }

  if (response.status === 204) return null;
  if (blob) return response.blob();
  try {
    return await response.json();
  } catch {
    throw new ApiError('The API returned an unreadable response. Please retry.');
  }
}

// Keep the same key if the server's final result is still unknown.
async function financial(path, body, userId) {
  const storageKey = 'hissa:pending:' + JSON.stringify([userId, path, body]);
  const key = sessionStorage.getItem(storageKey) || crypto.randomUUID();
  sessionStorage.setItem(storageKey, key);

  try {
    const result = await request(path, { method: 'POST', body, key });
    sessionStorage.removeItem(storageKey);
    return result;
  } catch (error) {
    const canRetry = [0, 401, 408, 429].includes(error.status) || error.status >= 500;
    if (!canRetry) sessionStorage.removeItem(storageKey);
    throw error;
  }
}

function pendingFinancial(path, userId) {
  const prefix = 'hissa:pending:';
  for (const key of Object.keys(sessionStorage)) {
    if (!key.startsWith(prefix)) continue;
    try {
      const [account, operation, body] = JSON.parse(key.slice(prefix.length));
      if (account === userId && operation === path) return body;
    } catch {
      // Older or invalid browser storage cannot be used to retry a payment.
    }
  }
  return null;
}

export const http = {
  get: (path, params) => request(path, { params }),
  post: (path, body) => request(path, { method: 'POST', body }),
  publicGet: (path) => request(path, { auth: false }),
  publicFile: (path) => request(path, { auth: false, blob: true }),
  publicPost: (path, body) => request(path, { method: 'POST', body, auth: false }),
  patch: (path, body) => request(path, { method: 'PATCH', body }),
  del: (path) => request(path, { method: 'DELETE' }),
  file: (path) => request(path, { blob: true }),
  financial,
  pendingFinancial,
};
