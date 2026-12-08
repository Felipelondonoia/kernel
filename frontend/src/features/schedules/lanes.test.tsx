import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import type { ScheduleBlock } from '@/types/api'
import { WeeklyTimetable } from './weekly-timetable'

const block = (id: number, start: string, end: string, override = false): ScheduleBlock => ({
  id, weekday: 1, start_time: start, end_time: end, minutes: 55, valid_from: '2026-01-19', valid_to: '2026-11-27', is_override: override, override_reason: override ? 'Cancha compartida' : null,
  offering_id: id, subject: { id, code: `S${id}`, name: `Asignatura ${id}` }, group: { id, code: `G${id}`, name: '' }, teacher: null, classroom: null,
})

describe('bloques superpuestos', () => {
  it('se ubican lado a lado y la excepción se anuncia', () => {
    render(<WeeklyTimetable view="classroom" window={{ start: '06:30', end: '12:30' }} blocks={[block(1, '07:25', '08:20'), block(2, '07:25', '08:20', true), block(3, '09:45', '10:40')]} />)
    const [a, b, c] = ['Asignatura 1', 'Asignatura 2', 'Asignatura 3'].map((n) => screen.getByLabelText(new RegExp(`^${n},`)))
    expect(a.style.width).toBe('calc(50% - 8px)')
    expect(b.style.left).toBe('calc(50% + 4px)')
    expect(c.style.width).toBe('calc(100% - 8px)')
    expect(screen.getByText(/Excepción autorizada: Cancha compartida/)).toBeInTheDocument()
  })
})
