import type { AppData } from '@/types';

declare global {
  interface Window { pixelcraftData: AppData }
}

export const app: AppData = window.pixelcraftData;

export class ApiError extends Error {
  constructor(message: string, public code = '', public status = 0) {
    super(message);
  }
}

/** Call the WordPress REST API. Works with pretty and plain permalinks. */
export async function api<T>(path: string, method: 'GET' | 'POST' | 'DELETE' = 'GET', body?: unknown): Promise<T> {
  const [p, q] = (path.startsWith('/') ? path.slice(1) : `pixelcraft/v1/${path}`).split('?');
  const url = app.rest + p + (q ? (app.rest.includes('?') ? '&' : '?') + q : '');
  let res: Response;
  try {
    res = await fetch(url, {
      method,
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': app.nonce, Accept: 'application/json', ...(body === undefined ? {} : { 'Content-Type': 'application/json' }) },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
  } catch {
    throw new ApiError('The server could not be reached. Check your connection and try again.', 'network');
  }
  const data = await res.json().catch(() => null);
  if (!res.ok || data === null) {
    if (data?.code === 'rest_cookie_invalid_nonce') throw new ApiError('Your session has expired. Reload the page.', data.code, res.status);
    throw new ApiError(data?.message ?? `The server answered with an error (${res.status}).`, data?.code ?? '', res.status);
  }
  return data as T;
}
