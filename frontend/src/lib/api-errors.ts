import { ApiError } from '@/lib/api'

/** Primer mensaje útil de un error de la API. */
export function errorText(err: unknown, fallback = 'No fue posible guardar.'): string {
  if (err instanceof ApiError) {
    const steps = (err.body.details as { steps?: string[] } | undefined)?.steps
    const first = Object.values(err.errors)[0]?.[0]
    return first ?? (steps?.length ? `${err.message} Pendientes: ${steps.join('; ')}.` : err.message)
  }
  return err instanceof Error ? err.message : fallback
}

export function fieldErrors(err: unknown): Record<string, string> {
  return err instanceof ApiError ? Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0]])) : {}
}
