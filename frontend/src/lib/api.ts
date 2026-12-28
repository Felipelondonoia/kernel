import axios, { AxiosError, type AxiosRequestConfig } from 'axios'
import type { ApiErrorBody } from '@/types/api'

const BASE = (import.meta.env.VITE_API_URL as string | undefined)?.replace(/\/$/, '') ?? ''

/**
 * Cliente HTTP de la SPA. Autenticación por cookie de sesión (Sanctum):
 * withCredentials envía la cookie y withXSRFToken reenvía XSRF-TOKEN como cabecera.
 * Ningún token se guarda en localStorage.
 */
export const http = axios.create({
  baseURL: `${BASE}/api/v1`,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  timeout: 30_000,
})

export class ApiError extends Error {
  readonly status: number
  readonly code: string
  readonly errors: Record<string, string[]>
  /** Cuerpo completo de la respuesta (p. ej. `conflicts` en un 409 de horario). */
  readonly body: Partial<ApiErrorBody> & Record<string, unknown>

  constructor(status: number, body: Partial<ApiErrorBody> & Record<string, unknown>) {
    super(body.message ?? 'Error de comunicación con el servidor.')
    this.status = status
    this.code = body.code ?? (status === 0 ? 'network_error' : 'http_error')
    this.errors = body.errors ?? {}
    this.body = body
  }
}

export async function fetchCsrfCookie(): Promise<void> {
  await axios.get(`${BASE}/sanctum/csrf-cookie`, { withCredentials: true })
}

type UnauthorizedListener = () => void
const unauthorizedListeners = new Set<UnauthorizedListener>()
export function onUnauthorized(listener: UnauthorizedListener) {
  unauthorizedListeners.add(listener)
  return () => {
    unauthorizedListeners.delete(listener)
  }
}

http.interceptors.response.use(
  (r) => r,
  async (error: AxiosError<ApiErrorBody>) => {
    const config = error.config as (AxiosRequestConfig & { _csrfRetried?: boolean }) | undefined
    const status = error.response?.status ?? 0

    // CSRF vencido: renovar cookie y reintentar una sola vez.
    if (status === 419 && config && !config._csrfRetried) {
      config._csrfRetried = true
      await fetchCsrfCookie()
      return http(config)
    }

    if (status === 401 && !config?.url?.endsWith('/auth/login')) {
      unauthorizedListeners.forEach((l) => l())
    }

    // Contraseña temporal: el servidor bloquea todo hasta cambiarla (p. ej. si la cambió un administrador con la sesión abierta).
    if (status === 403 && error.response?.data?.code === 'password_change_required' && window.location.pathname !== '/cambiar-contrasena') {
      window.location.assign('/cambiar-contrasena')
    }

    const body = error.response?.data
    return Promise.reject(
      new ApiError(status, status === 0 ? { message: 'No fue posible conectar con el servidor.' } : ((body ?? {}) as Partial<ApiErrorBody> & Record<string, unknown>)),
    )
  },
)

/** Construye query strings con la convención de la API: filter[x]=y */
export function toParams(input: Record<string, unknown>): Record<string, string> {
  const out: Record<string, string> = {}
  for (const [key, value] of Object.entries(input)) {
    if (value === undefined || value === null || value === '') continue
    if (typeof value === 'object' && !Array.isArray(value)) {
      for (const [k, v] of Object.entries(value as Record<string, unknown>)) {
        if (v !== undefined && v !== null && v !== '') out[`${key}[${k}]`] = String(v)
      }
    } else {
      out[key] = String(value)
    }
  }
  return out
}
