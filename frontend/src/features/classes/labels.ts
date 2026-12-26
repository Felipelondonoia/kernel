import type { AttendanceStatus } from './types'

export const STATUS_LABELS: Record<AttendanceStatus, string> = { present: 'Presente', absent: 'Ausente', late: 'Tarde', excused: 'Excusado' }

/** Orden del toque: presente → ausente → tarde → excusado → presente. */
export const NEXT_STATUS: Record<AttendanceStatus, AttendanceStatus> = { present: 'absent', absent: 'late', late: 'excused', excused: 'present' }

export const STATUS_STYLES: Record<AttendanceStatus, string> = {
  present: 'border-success/40 bg-success/10 text-success',
  absent: 'border-destructive/50 bg-destructive/10 text-destructive',
  late: 'border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300',
  excused: 'border-sky-500/50 bg-sky-500/10 text-sky-700 dark:text-sky-300',
}

const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado']
const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']

/** «lunes 23 de noviembre» a partir de AAAA-MM-DD, sin depender de la zona horaria del navegador. */
export function longDate(iso: string, withYear = false): string {
  const [y, m, d] = iso.split('-').map(Number)
  const wd = new Date(Date.UTC(y, m - 1, d)).getUTCDay()
  return `${WEEKDAYS[wd]} ${d} de ${MONTHS[m - 1]}${withYear ? ` de ${y}` : ''}`
}

export function shiftDate(iso: string, days: number): string {
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10)
}

export const capitalize = (s: string) => s.charAt(0).toUpperCase() + s.slice(1)
