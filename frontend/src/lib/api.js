import axios from 'axios'

/*
 * Talks to the Laravel API. Vite forwards /api and /sanctum to Laravel, so the browser
 * sees one website: Laravel's session cookie and XSRF-TOKEN cookie just work.
 * Axios reads the XSRF-TOKEN cookie and sends it back as the X-XSRF-TOKEN header.
 */
export const api = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

let csrfReady = null

function currentLang() {
  try {
    return localStorage.getItem('fiesta.lang') === 'ar' ? 'ar' : 'en'
  } catch {
    return document.documentElement.lang === 'ar' ? 'ar' : 'en'
  }
}

/** Laravel Sanctum: get the CSRF cookie once before the first POST/PUT/PATCH/DELETE. */
export function ensureCsrf() {
  if (!csrfReady) {
    csrfReady = axios.get('/sanctum/csrf-cookie', { withCredentials: true }).catch((e) => {
      csrfReady = null
      throw e
    })
  }
  return csrfReady
}

api.interceptors.request.use(async (config) => {
  // Server messages come back in the language the visitor chose (saved by I18nContext).
  config.headers['Accept-Language'] = currentLang()
  if (['post', 'put', 'patch', 'delete'].includes(config.method)) {
    await ensureCsrf()
  }
  return config
})

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    // Session expired → CSRF token mismatch (419): refresh the cookie and retry once.
    if (error.response?.status === 419 && !error.config.__retried) {
      csrfReady = null
      await ensureCsrf()
      return api({ ...error.config, __retried: true })
    }
    return Promise.reject(error)
  },
)

/** Turns a Laravel error response into { message, fields } for forms. */
export function readError(error, fallback = 'Something went wrong. Please try again.') {
  const data = error?.response?.data
  const fields = data?.errors ?? {}
  const first = Object.values(fields)[0]?.[0]
  return { message: first || data?.message || fallback, fields }
}
