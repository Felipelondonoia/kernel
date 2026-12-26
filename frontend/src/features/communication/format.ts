const tz = undefined // la zona del navegador

/** «lunes 23 de noviembre» */
export function longDate(isoDate: string): string {
  return new Intl.DateTimeFormat('es-CO', { weekday: 'long', day: 'numeric', month: 'long', timeZone: tz }).format(new Date(isoDate.length === 10 ? `${isoDate}T12:00:00` : isoDate))
}

/** «23 nov.» */
export function shortDate(isoDate: string): string {
  return new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short' }).format(new Date(isoDate.length === 10 ? `${isoDate}T12:00:00` : isoDate))
}

/** Hora local de un «YYYY-MM-DDTHH:mm» sin zona: «7:00 a. m.» */
export function timeOf(local: string): string {
  const [h, m] = local.slice(11, 16).split(':').map(Number)
  const suffix = h < 12 ? 'a. m.' : 'p. m.'
  return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${suffix}`
}

/** Hace cuánto: «hace 5 min», «ayer», «23 nov.» */
export function relative(iso: string, now = new Date()): string {
  const d = new Date(iso)
  const mins = Math.round((now.getTime() - d.getTime()) / 60000)
  if (mins < 1) return 'ahora'
  if (mins < 60) return `hace ${mins} min`
  const sameDay = d.toDateString() === now.toDateString()
  if (sameDay) return new Intl.DateTimeFormat('es-CO', { hour: 'numeric', minute: '2-digit' }).format(d)
  const yesterday = new Date(now)
  yesterday.setDate(now.getDate() - 1)
  if (d.toDateString() === yesterday.toDateString()) return 'ayer'
  return new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short', year: d.getFullYear() === now.getFullYear() ? undefined : 'numeric' }).format(d)
}

export const DAYS = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo']

export function isoDate(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
