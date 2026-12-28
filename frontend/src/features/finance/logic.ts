import type { Bucket, ChargeRow } from './types'

const pesos = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 })

/** $ 1.250.000 */
export const money = (v: number) => pesos.format(v).replace(/\s/g, ' ')

/** "2026-11-05" → "5 nov. 2026" sin desfase de zona horaria. */
export function shortDate(iso: string) {
  const [y, m, d] = iso.slice(0, 10).split('-').map(Number)
  return new Date(y, m - 1, d).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' })
}

export const BUCKET_TONE: Record<Bucket, string> = {
  current: 'text-muted-foreground',
  d30: 'text-amber-700 dark:text-amber-400',
  d60: 'text-orange-700 dark:text-orange-400',
  d90: 'text-red-700 dark:text-red-400',
  d90plus: 'text-red-800 dark:text-red-300',
}

export const BUCKET_LABEL: Record<Bucket, string> = {
  current: 'Por vencer',
  d30: '1–30 días',
  d60: '31–60 días',
  d90: '61–90 días',
  d90plus: '+90 días',
}

export function statusVariant(c: Pick<ChargeRow, 'status' | 'overdue'>): 'default' | 'secondary' | 'destructive' | 'outline' {
  if (c.status === 'paid') return 'secondary'
  if (c.overdue) return 'destructive'
  return 'outline'
}

/** Suma lo que falta por pagar de las cuotas elegidas. */
export const sumBalance = (charges: ChargeRow[], ids: number[]) => charges.filter((c) => ids.includes(c.id)).reduce((a, c) => a + c.balance, 0)

/** Lee un valor escrito como "1.250.000" o "1250000" → 1250000. */
export function parseMoney(raw: string): number {
  const digits = raw.replace(/[^\d]/g, '')
  return digits ? Number(digits) : 0
}
