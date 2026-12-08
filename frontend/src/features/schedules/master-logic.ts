import type { ClassPeriod, MasterSchedule, ScheduleBlock } from '@/types/api'
import { toMinutes } from './time'

/** Lógica pura del horario general: índice de celdas ocupadas y guía visual al arrastrar. */
export type RowKind = 'teacher' | 'group'
export type PendingItem = MasterSchedule['pending'][number]
export type DragItem = { kind: 'block'; block: ScheduleBlock; row: RowKind } | { kind: 'pending'; pending: PendingItem }
export type CellStatus = 'self' | 'free' | 'swap' | 'blocked' | 'warn'
export interface CellData {
  row: RowKind
  rowId: number
  weekday: number
  period: ClassPeriod
}

export const cellKey = (id: number | undefined, day: number, seq: number) => `${id}:${day}:${seq}`

/** Horas clase que ocupa un bloque (normalmente una). */
function sequencesOf(block: { start_time: string; end_time: string }, periods: ClassPeriod[]): number[] {
  const s = toMinutes(block.start_time)
  const e = toMinutes(block.end_time)
  return periods.filter((p) => toMinutes(p.start_time) < e && toMinutes(p.end_time) > s).map((p) => p.sequence)
}

export interface GridIndex {
  byGroup: Map<string, ScheduleBlock[]>
  byTeacher: Map<string, ScheduleBlock[]>
  unavailable: (teacherId: number | undefined, day: number, p: ClassPeriod) => boolean
}

export function buildIndex(data: MasterSchedule): GridIndex {
  const byGroup = new Map<string, ScheduleBlock[]>()
  const byTeacher = new Map<string, ScheduleBlock[]>()
  const push = (m: Map<string, ScheduleBlock[]>, k: string, b: ScheduleBlock) => m.set(k, [...(m.get(k) ?? []), b])
  for (const b of data.blocks) {
    for (const seq of sequencesOf(b, data.class_periods)) {
      if (b.group) push(byGroup, cellKey(b.group.id, b.weekday, seq), b)
      if (b.teacher) push(byTeacher, cellKey(b.teacher.id, b.weekday, seq), b)
    }
  }
  const availability = new Map(data.teachers.map((t) => [t.id, t.availability]))
  const unavailable = (teacherId: number | undefined, day: number, p: ClassPeriod) => {
    const blocks = teacherId ? availability.get(teacherId) : undefined
    if (!blocks || blocks.length === 0) return false
    return !blocks.some((a) => a.weekday === day && a.start_time <= p.start_time && a.end_time >= p.end_time)
  }
  return { byGroup, byTeacher, unavailable }
}

/**
 * Qué pasaría al soltar el elemento arrastrado en una celda (solo como guía visual;
 * el servidor valida siempre). null = la celda no es un destino válido para este elemento.
 */
export function cellStatus(item: DragItem, cell: CellData, index: GridIndex): CellStatus | null {
  const { weekday: day, period } = cell
  const seq = period.sequence
  if (item.kind === 'pending') {
    const p = item.pending
    if (cell.row !== 'group' || cell.rowId !== p.group_id) return null
    if ((index.byGroup.get(cellKey(p.group_id, day, seq)) ?? []).length) return 'blocked'
    if (p.teacher_id && (index.byTeacher.get(cellKey(p.teacher_id, day, seq)) ?? []).length) return 'blocked'
    return index.unavailable(p.teacher_id ?? undefined, day, period) ? 'warn' : 'free'
  }

  const b = item.block
  const own = item.row === 'group' ? b.group?.id : b.teacher?.id
  if (cell.row !== item.row || cell.rowId !== own) return null
  const sameRow = (item.row === 'group' ? index.byGroup : index.byTeacher).get(cellKey(own, day, seq)) ?? []
  if (sameRow.some((x) => x.id === b.id)) return 'self'
  if (sameRow.length > 1) return 'blocked'
  // La otra dimensión: el docente (si arrastro en la fila del grupo) o el grupo (si arrastro en la del docente).
  const otherRow = item.row === 'group' ? index.byTeacher.get(cellKey(b.teacher?.id, day, seq)) : index.byGroup.get(cellKey(b.group?.id, day, seq))
  const otherBusy = (otherRow ?? []).filter((x) => x.id !== b.id && !sameRow.some((s) => s.id === x.id))
  if (otherBusy.length) return 'blocked'
  if (sameRow.length === 1) return 'swap'
  return index.unavailable(b.teacher?.id, day, period) ? 'warn' : 'free'
}

