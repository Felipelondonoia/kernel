import type { PiarStatus } from './types'

export const STATUS_LABEL: Record<PiarStatus, string> = { in_review: 'En revisión', approved: 'Aprobado', returned: 'Devuelto' }

export const STATUS_CLASS: Record<PiarStatus, string> = {
  in_review: 'border-transparent bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
  approved: 'border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
  returned: 'border-transparent bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-200',
}

/** Texto de los ajustes que aplica la plataforma. */
export function accommodationLines(a: { extra_time_pct: number; extra_days: number; read_aloud: boolean; large_text: boolean }): string[] {
  const out: string[] = []
  if (a.extra_time_pct) out.push(`${a.extra_time_pct} % más de tiempo en las pruebas en línea`)
  if (a.extra_days) out.push(`${a.extra_days} ${a.extra_days === 1 ? 'día adicional' : 'días adicionales'} para las entregas`)
  if (a.read_aloud) out.push('Lectura en voz alta de los enunciados')
  if (a.large_text) out.push('Letra más grande en sus actividades')
  return out
}
