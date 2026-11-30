import axios, { AxiosError } from 'axios'

/**
 * Axios instance for the Laravel API.
 * Same-origin requests (Vite proxies /api and /sanctum), session cookie + XSRF token.
 */
export const http = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

let currentLocale = 'fr'
export function setApiLocale(locale: string) {
  currentLocale = locale
}

http.interceptors.request.use((config) => {
  config.headers.set('X-Locale', currentLocale)
  return config
})

let onUnauthenticated: (() => void) | null = null
export function setUnauthenticatedHandler(handler: () => void) {
  onUnauthenticated = handler
}

http.interceptors.response.use(
  (response) => response,
  (error: AxiosError) => {
    const url = error.config?.url ?? ''
    if (error.response?.status === 401 && !url.startsWith('/auth/')) {
      onUnauthenticated?.()
    }
    return Promise.reject(error)
  },
)

/** Fetches the CSRF cookie; required before the first state-changing request of a session. */
export async function ensureCsrfCookie() {
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
}

export interface ApiError {
  message: string
  errors: Record<string, string[]>
  status: number | null
}

/** Normalises any request error into a message + field errors, without leaking internals. */
export function toApiError(error: unknown, fallback: string): ApiError {
  if (axios.isAxiosError(error)) {
    const status = error.response?.status ?? null
    const data = error.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined
    if (status === 422 || status === 429 || status === 409) {
      return { message: data?.message ?? fallback, errors: data?.errors ?? {}, status }
    }
    return { message: fallback, errors: {}, status }
  }
  return { message: fallback, errors: {}, status: null }
}
