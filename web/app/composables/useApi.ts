export interface ApiError {
  status: number
  message: string
  errors: Record<string, string[]>
}

function readCookie(name: string): string | null {
  if (import.meta.server) return null
  const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return match ? decodeURIComponent(match[1]!) : null
}

let csrfReady: Promise<void> | null = null

/** Laravel Sanctum SPA auth: fetch the XSRF cookie once, echo it back on every unsafe request. */
export async function ensureCsrf(force = false) {
  if (force || !readCookie('XSRF-TOKEN')) csrfReady = null
  csrfReady ??= $fetch<void>('/sanctum/csrf-cookie', { credentials: 'include' })
  return csrfReady
}

export function toApiError(e: any): ApiError {
  const data = e?.data ?? {}
  return {
    status: e?.status ?? e?.response?.status ?? 0,
    message: data.message ?? e?.message ?? 'Something went wrong.',
    errors: data.errors ?? {},
  }
}

export interface ApiOptions {
  method?: 'GET' | 'HEAD' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: Record<string, any> | null
  query?: Record<string, any>
  headers?: Record<string, string>
}

export async function api<T = any>(path: string, opts: ApiOptions = {}): Promise<T> {
  const method = opts.method ?? 'GET'
  if (method !== 'GET' && method !== 'HEAD') await ensureCsrf()

  const call = () => $fetch<T>(path, {
    method,
    body: opts.body ?? undefined,
    query: opts.query,
    credentials: 'include',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(readCookie('XSRF-TOKEN') ? { 'X-XSRF-TOKEN': readCookie('XSRF-TOKEN')! } : {}),
      ...opts.headers,
    },
  })

  try {
    return await call()
  } catch (e: any) {
    // 419 = CSRF token expired (session rotated): refresh it once and retry.
    if (e?.status === 419) {
      await ensureCsrf(true)
      return await call()
    }
    throw e
  }
}
