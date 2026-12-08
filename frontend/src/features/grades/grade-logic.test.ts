import { describe, expect, it } from 'vitest'
import { levelOf, parseScore, passes, periodScore, roundScore, validationError } from './grade-logic'
import type { GradingScale } from './types'

const scale: GradingScale = {
  name: 'Escala nacional',
  min_score: 1,
  max_score: 5,
  passing_score: 3,
  decimals: 1,
  rounding_mode: 'half_up',
  levels: [
    { name: 'Bajo', min_score: 1, max_score: 2.9 },
    { name: 'Básico', min_score: 3, max_score: 3.9 },
    { name: 'Alto', min_score: 4, max_score: 4.5 },
    { name: 'Superior', min_score: 4.6, max_score: 5 },
  ],
}

// Mismos casos que tests/Unit/GradeCalculatorTest.php del backend.
describe('cálculo de notas (espejo del backend)', () => {
  it('redondea según el modo de la escala', () => {
    expect(roundScore(2.95, scale)).toBe(3)
    expect(roundScore(3.45, scale)).toBe(3.5)
    expect(roundScore(3.725, scale)).toBe(3.7)
    expect(roundScore(2.99, { ...scale, rounding_mode: 'truncate' })).toBe(2.9)
    expect(roundScore(3.9999999999, { ...scale, rounding_mode: 'truncate' })).toBe(4)
    expect(roundScore(3.25, { ...scale, rounding_mode: 'half_even' })).toBe(3.2)
    expect(roundScore(3.75, { ...scale, rounding_mode: 'half_even' })).toBe(3.8)
  })

  it('asigna desempeño y aprobación en los límites', () => {
    expect(levelOf(2.9, scale)).toBe('Bajo')
    expect(levelOf(3.0, scale)).toBe('Básico')
    expect(levelOf(4.5, scale)).toBe('Alto')
    expect(levelOf(4.6, scale)).toBe('Superior')
    expect(passes(2.9, scale)).toBe(false)
    expect(passes(3, scale)).toBe(true)
  })

  it('calcula el promedio ponderado y lo marca parcial hasta tener el 100 %', () => {
    const w = { 1: 20, 2: 20, 3: 25, 4: 25, 5: 10 }
    expect(periodScore(w, { 1: 4, 2: 3, 3: null }, scale)).toMatchObject({ score: 3.5, complete: false, graded_weight: 40 })
    expect(periodScore(w, { 1: 4, 2: 3, 3: 2, 4: 5, 5: 4.5 }, scale)).toMatchObject({ score: 3.6, complete: true })
    expect(periodScore({ 1: 50, 2: 30 }, { 1: 4, 2: 4 }, scale).complete).toBe(false)
  })

  it('valida lo digitado con los mismos mensajes del servidor', () => {
    expect(parseScore('4,5')).toBe(4.5)
    expect(parseScore('')).toBeNull()
    expect(parseScore('abc')).toBeUndefined()
    expect(validationError(5.1, scale)).toBe('La nota debe estar entre 1,0 y 5,0.')
    expect(validationError(3.45, scale)).toBe('Use máximo 1 decimal(es).')
    expect(validationError(1, scale)).toBeNull()
  })
})
