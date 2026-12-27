import type { Risk } from './types'

const n1 = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 1 })

export const pct = (v: number | null | undefined) => (v === null || v === undefined ? '—' : `${n1.format(v)} %`)

export const num = (v: number | null | undefined, decimals = 1) =>
  v === null || v === undefined ? '—' : new Intl.NumberFormat('es-CO', { minimumFractionDigits: decimals, maximumFractionDigits: decimals }).format(v)

export const RISK_LABEL: Record<Risk, string> = { red: 'Riesgo alto', yellow: 'En observación', green: 'Sin alertas' }

/** Pasos de la rampa azul ordinal (validada: el más claro supera 2:1 sobre fondo claro y el más oscuro sobre fondo oscuro). */
export const LEVEL_RAMP = ['#84b9f3', '#519ced', '#2370cd', '#1757ac']

export const levelColor = (i: number, total: number) => LEVEL_RAMP[Math.round((i * (LEVEL_RAMP.length - 1)) / Math.max(1, total - 1))]

/** Construye los parámetros de la URL quitando los vacíos. */
export function withParam(p: URLSearchParams, key: string, value: string | number | undefined | null): URLSearchParams {
  const n = new URLSearchParams(p)
  if (value === undefined || value === null || value === '') n.delete(key)
  else n.set(key, String(value))
  return n
}
