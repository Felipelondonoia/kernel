import { roundScore } from '@/features/grades/grade-logic'
import type { GradingScale } from '@/features/grades/types'
import type { QuizQuestion, Rubric, StudentActivityStatus, SubmissionStatus } from './types'

/** Nota de la rúbrica: promedio de la nota de cada nivel elegido, ponderado por el peso del criterio (igual que el servidor). */
export function rubricScore(rubric: Pick<Rubric, 'levels' | 'criteria'>, levels: Record<string, number | undefined>, scale: Pick<GradingScale, 'decimals' | 'rounding_mode'>): number | null {
  let sum = 0
  let weights = 0
  for (const c of rubric.criteria) {
    const idx = levels[c.id]
    if (idx === undefined) return null
    sum += c.weight * rubric.levels[idx].score
    weights += c.weight
  }
  return weights > 0 ? roundScore(sum / weights, scale) : null
}

export const SUBMISSION_STATUS: Record<SubmissionStatus, { label: string; className: string }> = {
  missing: { label: 'Sin entregar', className: 'bg-muted text-muted-foreground' },
  submitted: { label: 'Entregada', className: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' },
  late: { label: 'Entregada tarde', className: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' },
  reviewed: { label: 'Revisada', className: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' },
}

export const STUDENT_STATUS: Record<StudentActivityStatus, { label: string; className: string }> = {
  available: { label: 'Disponible', className: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' },
  in_progress: { label: 'En curso', className: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' },
  pending: { label: 'Por entregar', className: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' },
  overdue: { label: 'Vencida', className: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200' },
  upcoming: { label: 'Próximamente', className: 'bg-muted text-muted-foreground' },
  closed: { label: 'Cerrada', className: 'bg-muted text-muted-foreground' },
  submitted: { label: 'Enviada', className: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' },
  reviewed: { label: 'Revisada', className: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' },
}

export const QUESTION_TYPES: Record<QuizQuestion['type'], string> = { single: 'Selección múltiple', true_false: 'Verdadero o falso', short: 'Respuesta corta' }

export function emptyQuestion(type: QuizQuestion['type'] = 'single'): QuizQuestion {
  if (type === 'true_false') return { type, prompt: '', points: 1, options: [{ text: 'Verdadero', correct: true }, { text: 'Falso', correct: false }], accepted_answers: null }
  if (type === 'short') return { type, prompt: '', points: 1, options: null, accepted_answers: [''] }
  return { type, prompt: '', points: 1, options: [{ text: '', correct: true }, { text: '', correct: false }, { text: '', correct: false }], accepted_answers: null }
}

/** Valida una pregunta antes de enviarla; el servidor repite estas reglas. */
export function questionError(q: QuizQuestion): string | null {
  if (!q.prompt.trim()) return 'Escriba el enunciado.'
  if (!(q.points > 0)) return 'Asigne puntos a la pregunta.'
  if (q.type === 'single') {
    const opts = (q.options ?? []).filter((o) => o.text.trim())
    if (opts.length < 2) return 'Escriba al menos dos opciones.'
    if (opts.filter((o) => o.correct).length !== 1) return 'Marque exactamente una opción correcta.'
  }
  if (q.type === 'short' && !(q.accepted_answers ?? []).some((a) => a.trim())) return 'Escriba al menos una respuesta válida.'
  return null
}

/** Convierte una fecha ISO a valor de <input type="datetime-local"> en hora local, y viceversa. */
export function toLocalInput(iso: string | null): string {
  if (!iso) return ''
  const d = new Date(iso)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function fromLocalInput(v: string): string | null {
  return v ? new Date(v).toISOString() : null
}

export function formatBytes(n: number): string {
  return n < 1024 * 1024 ? `${Math.max(1, Math.round(n / 1024))} KB` : `${(n / 1024 / 1024).toFixed(1).replace('.', ',')} MB`
}

export function formatDate(iso: string | null, withTime = false): string {
  if (!iso) return '—'
  const d = iso.length === 10 ? new Date(`${iso}T12:00:00`) : new Date(iso)
  return d.toLocaleString('es-CO', withTime ? { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' } : { day: 'numeric', month: 'short', year: 'numeric' })
}

/** Minutos adicionales de una prueba según el PIAR (mismo redondeo que el servidor). */
export function extraMinutes(limit: number, pct: number | undefined): number {
  return pct ? Math.round((limit * pct) / 100) : 0
}
