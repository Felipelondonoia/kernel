import type { ApplicantStatus, Promotion, RenewalStatus } from './types'

export const APPLICANT_STATUS: Record<ApplicantStatus, string> = {
  submitted: 'Pre-inscrito', interview: 'Entrevista programada', admitted: 'Admitido', waitlisted: 'Lista de espera',
  rejected: 'No admitido', enrolled: 'Matriculado', withdrawn: 'Desistió',
}

export const APPLICANT_CLASS: Record<ApplicantStatus, string> = {
  submitted: 'border-transparent bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200',
  interview: 'border-transparent bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200',
  admitted: 'border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
  waitlisted: 'border-transparent bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
  rejected: 'border-transparent bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
  enrolled: 'border-transparent bg-emerald-600 text-white dark:bg-emerald-700',
  withdrawn: 'border-transparent bg-muted text-muted-foreground',
}

export const RENEWAL_STATUS: Record<RenewalStatus, string> = {
  pending: 'Espera a la familia', confirmed: 'Confirmada', declined: 'No continúa', enrolled: 'Matriculado', graduated: 'Se gradúa',
}

export const RENEWAL_CLASS: Record<RenewalStatus, string> = {
  pending: 'border-transparent bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
  confirmed: 'border-transparent bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200',
  declined: 'border-transparent bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
  enrolled: 'border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
  graduated: 'border-transparent bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200',
}

export const PROMOTION: Record<Promotion, string> = { promoted: 'Promovido', pending: 'Pendiente de nivelación', not_promoted: 'No promovido', graduated: 'Bachiller' }

/** Enlace de seguimiento que la familia guarda (código + clave). */
export function trackingUrl(origin: string, inst: string, code: string, token: string): string {
  return `${origin}/inscripciones/${inst}/seguimiento?codigo=${encodeURIComponent(code)}&clave=${encodeURIComponent(token)}`
}

/** Valida el archivo antes de subirlo (el servidor vuelve a validar). */
export function fileProblem(file: File, accept: string[], maxKb: number): string | null {
  const ext = file.name.split('.').pop()?.toLowerCase() ?? ''
  if (!accept.includes(ext)) return `Formato no permitido. Use ${accept.map((a) => a.toUpperCase()).join(', ')}.`
  if (file.size > maxKb * 1024) return `El archivo pesa más de ${Math.round(maxKb / 1024)} MB.`
  return null
}

export function seatTone(free: number, capacity: number): 'none' | 'low' | 'ok' {
  if (capacity === 0 || free <= 0) return 'none'
  return free / capacity < 0.1 ? 'low' : 'ok'
}
