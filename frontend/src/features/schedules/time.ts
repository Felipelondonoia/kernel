export const WEEKDAYS = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'] as const
export const WEEKDAYS_SHORT = ['', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as const

export const toMinutes = (t: string) => {
  const [h, m] = t.split(':').map(Number)
  return h * 60 + m
}

export const toTime = (mins: number) => `${String(Math.floor(mins / 60)).padStart(2, '0')}:${String(mins % 60).padStart(2, '0')}`

/** Hora en formato colombiano de 12 horas: 7:25 a. m. */
export const formatClock = (t: string) => {
  const m = toMinutes(t)
  const h = Math.floor(m / 60)
  const suffix = h < 12 ? 'a. m.' : 'p. m.'
  return `${((h + 11) % 12) + 1}:${String(m % 60).padStart(2, '0')} ${suffix}`
}
