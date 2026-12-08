import { describe, expect, it } from 'vitest'
import type { MasterSchedule, ScheduleBlock } from '@/types/api'
import { buildIndex, cellStatus, type CellData, type DragItem } from './master-logic'

const periods = [
  { sequence: 1, start_time: '06:30', end_time: '07:25' },
  { sequence: 2, start_time: '07:25', end_time: '08:20' },
  { sequence: 3, start_time: '08:20', end_time: '09:15' },
]
const T = { id: 1, name: 'Docente T' }
const U = { id: 2, name: 'Docente U' }
const G1 = { id: 10, code: '601', name: 'Sexto A' }
const G2 = { id: 20, code: '701', name: 'Séptimo A' }

const block = (id: number, group: typeof G1, teacher: typeof T | null, weekday: number, seq: number): ScheduleBlock => ({
  id, weekday, start_time: periods[seq - 1].start_time, end_time: periods[seq - 1].end_time, minutes: 55, valid_from: '', valid_to: '',
  is_override: false, override_reason: null, offering_id: id, subject: { id, code: `S${id}`, name: `Asignatura ${id}` }, group, teacher, classroom: null,
})

// b1: 601 con T lunes 1.ª · b2: 601 con U lunes 2.ª · b3: 701 con T lunes 2.ª. T solo trabaja de lunes a jueves.
const b1 = block(1, G1, T, 1, 1)
const b2 = block(2, G1, U, 1, 2)
const b3 = block(3, G2, T, 1, 2)
const data: MasterSchedule = {
  period: { id: 1, name: 'Año lectivo 2026', is_closed: false }, shift: { id: 1, name: 'Mañana' }, shifts: [], days: [1, 2, 3, 4, 5],
  class_periods: periods,
  teachers: [
    { id: T.id, name: T.name, short_name: T.name, availability: [1, 2, 3, 4].map((weekday) => ({ weekday, start_time: '06:30', end_time: '12:30' })) },
    { id: U.id, name: U.name, short_name: U.name, availability: [] },
  ],
  groups: [{ ...G1, level: 'Sexto', classroom: null }, { ...G2, level: 'Séptimo', classroom: null }],
  blocks: [b1, b2, b3], pending: [], can_edit: true, can_override: true,
}
const index = buildIndex(data)
const cell = (row: 'group' | 'teacher', rowId: number, weekday: number, seq: number): CellData => ({ row, rowId, weekday, period: periods[seq - 1] })
const drag = (b: ScheduleBlock, row: 'group' | 'teacher'): DragItem => ({ kind: 'block', block: b, row })

describe('guía visual al arrastrar en el horario general', () => {
  it('su propia celda, una libre y otra fila', () => {
    expect(cellStatus(drag(b1, 'group'), cell('group', G1.id, 1, 1), index)).toBe('self')
    expect(cellStatus(drag(b1, 'group'), cell('group', G1.id, 1, 3), index)).toBe('free')
    expect(cellStatus(drag(b1, 'group'), cell('group', G2.id, 1, 3), index)).toBeNull()
  })

  it('intercambio dentro del grupo bloqueado si el docente ya está ocupado en otro grupo', () => {
    // 601 lunes 2.ª está ocupada por b2 (posible intercambio), pero T dicta en 701 a esa hora.
    expect(cellStatus(drag(b1, 'group'), cell('group', G1.id, 1, 2), index)).toBe('blocked')
    // b2 (docente U) sí puede intercambiarse con b1: U está libre el lunes 1.ª y T libre... a su hora original.
    expect(cellStatus(drag(b2, 'group'), cell('group', G1.id, 1, 1), index)).toBe('swap')
  })

  it('en la fila del docente se valida que el grupo esté libre', () => {
    // T en lunes 2.ª ya tiene b3 (intercambio), pero el grupo 601 está ocupado por b2 a esa hora.
    expect(cellStatus(drag(b1, 'teacher'), cell('teacher', T.id, 1, 2), index)).toBe('blocked')
    expect(cellStatus(drag(b1, 'teacher'), cell('teacher', T.id, 2, 2), index)).toBe('free')
  })

  it('fuera de la disponibilidad del docente es advertencia', () => {
    expect(cellStatus(drag(b1, 'group'), cell('group', G1.id, 5, 1), index)).toBe('warn')
    expect(index.unavailable(T.id, 5, periods[0])).toBe(true)
    expect(index.unavailable(U.id, 5, periods[0])).toBe(false)
  })

  it('horas pendientes solo en la fila de su grupo y en celdas libres', () => {
    const pending: DragItem = { kind: 'pending', pending: { offering_id: 99, group_id: G2.id, teacher_id: T.id, subject: { id: 99, code: 'ING', name: 'Inglés' }, remaining: 2 } }
    expect(cellStatus(pending, cell('group', G2.id, 1, 2), index)).toBe('blocked')
    expect(cellStatus(pending, cell('group', G2.id, 1, 1), index)).toBe('blocked') // T dicta en 601 a esa hora
    expect(cellStatus(pending, cell('group', G2.id, 2, 1), index)).toBe('free')
    expect(cellStatus(pending, cell('group', G1.id, 2, 1), index)).toBeNull()
  })
})
