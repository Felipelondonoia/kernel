import type { ApplicantStatus, Concept, Promotion, RenewalStatus, ValidationResult } from './types'

export const APPLICANT_STATUS: Record<ApplicantStatus, string> = {
  submitted: 'Pre-inscrito', in_process: 'En proceso', admitted: 'Admitido', waitlisted: 'Lista de espera',
  rejected: 'No admitido', enrolled: 'Matriculado', withdrawn: 'Desistió',
}

export const APPLICANT_CLASS: Record<ApplicantStatus, string> = {
  submitted: 'border-transparent bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-200',
  in_process: 'border-transparent bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-200',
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

export const CONCEPTS: Record<Concept, string> = { favorable: 'Favorable', favorable_with_notes: 'Favorable con recomendaciones', not_favorable: 'No favorable' }

export const VALIDATIONS: Record<ValidationResult, string> = { approved: 'Cumple', with_commitments: 'Cumple con compromisos', not_approved: 'No cumple' }

export const INVITATION_STATE = { sent: 'Enviada', used: 'Inscrito', expired: 'Vencida', failed: 'Correo no enviado' } as const

export const money = (n: number) => `$ ${n.toLocaleString('es-CO')}`

/** Pasos de la ruta de admisión, en orden, con su estado para el aspirante. */
export function routeSteps(a: {
  status: ApplicantStatus
  progress: { required: number; approved: number }
  appointments: { psychology: { at: string | null }; coordination: { at: string | null } }
  interview: { done_at: string | null }
  validation: { at: string | null }
  payment: { complete: boolean }
}): { key: string; label: string; who: string; done: boolean }[] {
  const decided = ['admitted', 'enrolled'].includes(a.status)
  return [
    { key: 'docs', label: 'Documentos', who: 'Secretaría', done: a.progress.required > 0 && a.progress.approved >= a.progress.required },
    { key: 'citas', label: 'Citas agendadas', who: 'Secretaría', done: !!a.appointments.psychology.at && !!a.appointments.coordination.at },
    { key: 'test', label: 'Entrevista con psicología', who: 'Psicología', done: !!a.interview.done_at },
    { key: 'validacion', label: 'Validación y compromisos', who: 'Coordinación', done: !!a.validation.at },
    { key: 'estado', label: 'Admitido', who: 'Coordinación', done: decided },
    { key: 'pago', label: 'Pago verificado', who: 'Secretaría', done: a.payment.complete },
    { key: 'matricula', label: 'Matriculado', who: 'Coordinación', done: a.status === 'enrolled' },
  ]
}
