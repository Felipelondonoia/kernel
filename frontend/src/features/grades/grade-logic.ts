import type { Gradebook, GradingScale } from './types'

/**
 * Cálculos de la planilla en el navegador. Replican App\Services\Grading\GradeCalculator
 * para mostrar el promedio en vivo mientras se digita; el valor oficial siempre lo calcula el backend.
 */
const EPS = 1e-9

export function roundScore(value: number | null, scale: Pick<GradingScale, 'decimals' | 'rounding_mode'>): number | null {
  if (value === null || Number.isNaN(value)) return null
  const f = 10 ** scale.decimals
  const x = value * f
  switch (scale.rounding_mode) {
    case 'truncate':
      return Math.floor(x + 1e-6) / f
    case 'half_even': {
      const fl = Math.floor(x)
      if (Math.abs(x - fl - 0.5) < 1e-7) return (fl % 2 === 0 ? fl : fl + 1) / f
      return Math.round(x) / f
    }
    default:
      return Math.round(x + EPS) / f
  }
}

export function levelOf(score: number | null, scale: Pick<GradingScale, 'levels'>): string | null {
  if (score === null) return null
  return scale.levels.find((l) => score >= l.min_score - EPS && score <= l.max_score + EPS)?.name ?? null
}

export function passes(score: number | null, scale: Pick<GradingScale, 'passing_score'>): boolean | null {
  return score === null ? null : score >= scale.passing_score - EPS
}

/** Promedio ponderado de las actividades calificadas (proyección mientras falten notas). */
export function periodScore(weights: Record<number, number>, scores: Record<number, number | null | undefined>, scale: GradingScale) {
  let sum = 0
  let graded = 0
  let total = 0
  for (const [id, w] of Object.entries(weights)) {
    total += w
    const s = scores[Number(id)]
    if (s !== null && s !== undefined) {
      sum += s * w
      graded += w
    }
  }
  return {
    score: graded > 0 ? roundScore(sum / graded, scale) : null,
    graded_weight: Math.round(graded * 100) / 100,
    total_weight: Math.round(total * 100) / 100,
    complete: graded > 0 && Math.abs(graded - 100) < 0.001 && Math.abs(total - 100) < 0.001,
  }
}

const fmt = (v: number, d: number) => v.toFixed(d).replace('.', ',')

/** Convierte lo digitado ("4,5", "4.5", "") en número; `undefined` si no es un número. */
export function parseScore(input: string): number | null | undefined {
  const t = input.trim().replace(',', '.')
  if (t === '') return null
  if (!/^\d+(\.\d+)?$/.test(t)) return undefined
  return Number(t)
}

/** Mismo mensaje que el backend (GradeCalculator::validationError). */
export function validationError(score: number, scale: GradingScale): string | null {
  if (score < scale.min_score - EPS || score > scale.max_score + EPS) {
    return `La nota debe estar entre ${fmt(scale.min_score, scale.decimals)} y ${fmt(scale.max_score, scale.decimals)}.`
  }
  const f = 10 ** scale.decimals
  if (Math.abs(Math.round(score * f) / f - score) > EPS) {
    return scale.decimals === 0 ? 'Use notas enteras.' : `Use máximo ${scale.decimals} decimal(es).`
  }
  return null
}

export function formatScore(score: number | null | undefined, decimals = 1): string {
  return score === null || score === undefined ? '' : fmt(score, decimals)
}

export function formatWeight(w: number): string {
  return `${Number.isInteger(w) ? w : w.toFixed(2).replace(/0+$/, '').replace('.', ',')} %`
}

/** Clase de color según el desempeño (Bajo/Básico/Alto/Superior). */
export function levelTone(level: string | null): string {
  switch (level) {
    case 'Bajo':
      return 'bg-destructive/10 text-destructive'
    case 'Básico':
      return 'bg-warning/20 text-amber-800 dark:text-amber-200'
    case 'Alto':
      return 'bg-sky-500/15 text-sky-700 dark:text-sky-300'
    case 'Superior':
      return 'bg-success/15 text-success'
    default:
      return 'bg-muted text-muted-foreground'
  }
}

export const CATEGORY_LABELS: Record<string, string> = { saber: 'Saber', hacer: 'Hacer', ser: 'Ser' }

export const cellKey = (sseId: number, assessmentId: number) => `${sseId}:${assessmentId}`

/** Valor efectivo de una celda: lo digitado (si hay borrador) o lo guardado. */
export function effectiveScore(book: Gradebook, drafts: Record<string, string>, sseId: number, aid: number): number | null | undefined {
  const k = cellKey(sseId, aid)
  if (k in drafts) return parseScore(drafts[k])
  return book.students.find((s) => s.sse_id === sseId)?.grades[aid]?.score ?? null
}
