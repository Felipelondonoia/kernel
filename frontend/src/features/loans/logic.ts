import { Camera, Laptop, Package, Projector, Speaker, Tablet, Warehouse, type LucideIcon } from 'lucide-react'

export const CATEGORY_ICON: Record<string, LucideIcon> = { video_beam: Projector, laptop: Laptop, tablet: Tablet, speaker: Speaker, camera: Camera, kit: Warehouse, other: Package }

/** Fecha corta en español a partir de AAAA-MM-DD, sin desfases de zona horaria. */
export function formatDay(date: string, weekday = true): string {
  const [y, m, d] = date.split('-').map(Number)
  const t = new Date(y, m - 1, d).toLocaleDateString('es-CO', { ...(weekday ? { weekday: 'long' } : {}), day: 'numeric', month: 'long' })
  return t.charAt(0).toUpperCase() + t.slice(1)
}

export function addDays(date: string, n: number): string {
  const [y, m, d] = date.split('-').map(Number)
  const t = new Date(y, m - 1, d + n)
  return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-${String(t.getDate()).padStart(2, '0')}`
}

export function slotError(date: string, start: string, end: string, today: string, maxDays: number): string | null {
  if (!date || !start || !end) return 'Elija la fecha y la franja.'
  if (end <= start) return 'La hora final debe ser posterior a la inicial.'
  if (start < '06:00' || end > '21:00') return 'Las reservas son entre las 6:00 y las 21:00.'
  if (date < today) return 'Esa fecha ya pasó.'
  if (date > addDays(today, maxDays)) return `Se reserva con máximo ${maxDays} días de anticipación.`
  const [y, m, d] = date.split('-').map(Number)
  if (new Date(y, m - 1, d).getDay() === 0) return 'No se reserva los domingos.'
  return null
}
