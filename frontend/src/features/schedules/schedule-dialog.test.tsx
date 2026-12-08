import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import type { ScheduleConflict, ScheduleResponse } from '@/types/api'

const catalog = {
  academic_periods: [{ id: 1, name: 'Año lectivo 2026', year: '2026', period_type: 'annual', starts_on: '2026-01-19', ends_on: '2026-11-27', status: 'in_progress', status_label: 'En curso', is_current: true }],
  programs: [], campuses: [{ id: 1, name: 'Sede Principal' }], shifts: [], knowledge_areas: [], contract_types: [], teacher_statuses: [], document_types: [], education_levels: [],
  current_period_id: 1, class_minutes: 55,
}

const schedule: ScheduleResponse = {
  data: [{ id: 50, weekday: 1, start_time: '06:30', end_time: '07:25', minutes: 55, valid_from: '2026-01-19', valid_to: '2026-11-27', is_override: false, override_reason: null, offering_id: 11,
    subject: { id: 1, code: 'MAT', name: 'Matemáticas' }, group: { id: 7, code: '601', name: 'Sexto A' }, teacher: { id: 3, name: 'Andrea Morales' }, classroom: { id: 9, code: 'A101', name: 'Aula 101' } }],
  meta: {
    view: 'group', entity: { id: 7, label: 'Grupo 601 · Sexto', shift: 'Mañana', capacity: 38, classroom: { id: 9, name: 'Aula 101' } },
    period: { id: 1, name: 'Año lectivo 2026', starts_on: '2026-01-19', ends_on: '2026-11-27', is_closed: false }, class_minutes: 55,
    window: { start: '06:30', end: '12:30' }, availability: null,
    offerings: [
      { offering_id: 11, subject: { id: 1, code: 'MAT', name: 'Matemáticas' }, group: { id: 7, code: '601' }, teacher: { id: 3, name: 'Andrea Morales' }, weekly_hours: 5, scheduled_minutes: 55, scheduled_hours: 1 },
      { offering_id: 12, subject: { id: 2, code: 'EFI', name: 'Educación física' }, group: { id: 7, code: '601' }, teacher: null, weekly_hours: 2, scheduled_minutes: 0, scheduled_hours: 0 },
    ],
    can_edit: true, can_override: true,
  },
}

function setup(conflicts: ScheduleConflict[]) {
  const posted: unknown[] = []
  server.use(
    http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'schedules.view', 'schedules.create', 'schedules.override', 'groups.view']) })),
    http.get(`${API}/academic-catalog`, () => HttpResponse.json({ data: catalog })),
    http.get(`${API}/groups`, () => HttpResponse.json({ data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0, from: null, to: null, academic_period_id: 1 } })),
    http.get(`${API}/teachers`, () => HttpResponse.json({ data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0, from: null, to: null } })),
    http.get(`${API}/classrooms`, () => HttpResponse.json({ data: [{ id: 9, code: 'A101', name: 'Aula 101', classroom_type: 'classroom', classroom_type_label: 'Aula', capacity: 40, is_active: true, campus: { id: 1, name: 'Sede Principal' } }], meta: { types: [] } })),
    http.get(`${API}/schedules`, () => HttpResponse.json(schedule)),
    http.post(`${API}/schedules/check`, () => HttpResponse.json({ data: { conflicts, can_override: true } })),
    http.post(`${API}/schedules`, async ({ request }) => {
      posted.push(await request.json())
      return HttpResponse.json({ data: schedule.data[0] }, { status: 201 })
    }),
  )
  return posted
}

describe('programación de clases', () => {
  it('muestra el horario a escala y la intensidad pendiente', async () => {
    setup([])
    renderRoute('/horarios?vista=grupo&id=7')
    expect(await screen.findByRole('button', { name: /Matemáticas, Lunes de 06:30 a 07:25, Andrea Morales/ })).toBeInTheDocument()
    expect(screen.getByText('1/5 h')).toBeInTheDocument()
    expect(screen.getByText('1 de 7 horas clase programadas')).toBeInTheDocument()
  })

  it('bloquea un conflicto duro', async () => {
    setup([{ type: 'teacher', message: 'Andrea Morales ya dicta Matemáticas en 602 el lunes 06:30–07:25.', overridable: false }])
    renderRoute('/horarios?vista=grupo&id=7')
    await userEvent.click(await screen.findByRole('button', { name: /Programar clase/ }))
    const dialog = await screen.findByRole('dialog')
    expect(await within(dialog).findByText(/ya dicta Matemáticas en 602/)).toBeInTheDocument()
    expect(within(dialog).queryByText('Autorizar excepción')).not.toBeInTheDocument()
    expect(within(dialog).getByRole('button', { name: 'Programar' })).toBeDisabled()
  })

  it('permite autorizar un conflicto excepcionable solo con motivo, y lo envía al servidor', async () => {
    const posted = setup([{ type: 'classroom', message: 'Polideportivo está ocupada por 602 el lunes 07:25–08:20.', overridable: true }])
    renderRoute('/horarios?vista=grupo&id=7')
    await userEvent.click(await screen.findByRole('button', { name: /Programar clase/ }))
    const dialog = await screen.findByRole('dialog')
    await within(dialog).findByText(/Polideportivo está ocupada/)
    const submit = within(dialog).getByRole('button', { name: 'Programar' })
    expect(submit).toBeDisabled()

    await userEvent.click(within(dialog).getByRole('checkbox', { name: /Autorizar excepción/ }))
    await userEvent.type(within(dialog).getByLabelText(/Motivo/), 'Cancha compartida por dos grupos')
    await waitFor(() => expect(submit).toBeEnabled())
    await userEvent.click(submit)

    await waitFor(() => expect(posted).toHaveLength(1))
    // Se preselecciona la primera asignatura con horas pendientes (Matemáticas, 1 de 5).
    expect(posted[0]).toMatchObject({ subject_offering_id: 11, override: true, override_reason: 'Cancha compartida por dos grupos', classroom_id: 9 })
  })
})
