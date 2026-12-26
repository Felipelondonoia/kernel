import type { PlanStatusOrNone } from './types'

export const STATUS_LABELS: Record<PlanStatusOrNone, string> = {
  none: 'Sin plan',
  draft: 'Borrador',
  submitted: 'En revisión',
  approved: 'Aprobado',
  returned: 'Devuelto',
}

export const STATUS_CLASSES: Record<PlanStatusOrNone, string> = {
  none: 'border-dashed text-muted-foreground',
  draft: 'bg-muted text-foreground',
  submitted: 'border-primary/40 bg-primary/10 text-primary',
  approved: 'border-success/40 bg-success/10 text-success',
  returned: 'border-amber-500/40 bg-amber-500/10 text-amber-800 dark:text-amber-300',
}

export const CONTENT_FIELDS = [
  { key: 'competencies', label: 'Competencias', hint: 'Qué será capaz de hacer el estudiante al terminar el corte.', required: true },
  { key: 'standards', label: 'Estándares básicos de competencias (EBC)', hint: 'Estándares del MEN que se trabajan.', required: false },
  { key: 'dba', label: 'Derechos básicos de aprendizaje (DBA)', hint: 'DBA del grado relacionados, si aplica.', required: false },
  { key: 'criteria', label: 'Criterios de evaluación', hint: 'Cómo se valorará el aprendizaje.', required: true },
  { key: 'evidences', label: 'Evidencias de aprendizaje', hint: 'Productos o desempeños que mostrará el estudiante.', required: true },
  { key: 'methodology', label: 'Metodología y estrategias', hint: 'Opcional.', required: false },
  { key: 'resources', label: 'Recursos', hint: 'Opcional.', required: false },
] as const

export type ContentKey = (typeof CONTENT_FIELDS)[number]['key']

const dateFmt = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short' })
export function shortRange(from: string, to: string): string {
  const f = dateFmt.format(new Date(`${from}T12:00:00`))
  const t = dateFmt.format(new Date(`${to}T12:00:00`))
  return f === t ? f : `${f} – ${t}`
}

export function weeksBetween(from: string, to: string): number {
  const ms = new Date(`${to}T12:00:00`).getTime() - new Date(`${from}T12:00:00`).getTime()
  return Math.max(1, Math.round(ms / (7 * 86_400_000) + 1 / 7))
}
