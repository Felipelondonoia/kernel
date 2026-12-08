import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import type { Group, Offering } from '@/types/api'

const offering = (id: number, code: string, name: string, teacher: Offering['teacher'] = null): Offering => ({
  id, subject: { id, code, name, area: null }, weekly_hours: 3, status: 'active', teacher,
})

function group(offerings: Offering[]): Group {
  return {
    id: 7, code: '602', name: 'Sexto B', capacity: 36, is_active: true,
    academic_period: { id: 1, name: 'Año lectivo 2026', status: 'in_progress', is_closed: false },
    academic_level: { id: 1, name: 'Sexto', program: 'Básica' }, campus: { id: 1, name: 'Sede Principal' }, shift: { id: 1, name: 'Tarde' },
    classroom: null, homeroom_teacher: null, subjects_count: offerings.length, pending_teachers_count: offerings.filter((o) => !o.teacher).length, weekly_hours: 6, offerings,
  }
}

describe('asignación docente en el detalle del grupo', () => {
  it('muestra candidatos del servidor, bloquea los no elegibles y asigna al elegido', async () => {
    let assigned: unknown = null
    let current = group([offering(11, 'ING', 'Inglés'), offering(12, 'MAT', 'Matemáticas', { id: 3, name: 'Andrea Morales', assigned_since: '2026-01-19', assignment_id: 1 })])
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'groups.view', 'groups.update', 'teaching_assignments.manage']) })),
      http.get(`${API}/groups/7`, () => HttpResponse.json({ data: current })),
      http.get(`${API}/subject-offerings/11/candidates`, () =>
        HttpResponse.json({ data: [
          { id: 4, name: 'Camilo Herrera', employee_code: 'DOC-004', status: 'active', assigned_hours: 18, max_weekly_hours: 22, is_current: false, eligible: true, reason: null },
          { id: 9, name: 'Lucía Montoya', employee_code: 'DOC-009', status: 'active', assigned_hours: 12, max_weekly_hours: 12, is_current: false, eligible: false, reason: 'Supera la carga máxima del docente: 12 h asignadas + 3 h = 15 h (máximo 12 h).' },
        ] }),
      ),
      http.put(`${API}/subject-offerings/11/teacher`, async ({ request }) => {
        assigned = await request.json()
        current = group([offering(11, 'ING', 'Inglés', { id: 4, name: 'Camilo Herrera', assigned_since: '2026-11-18', assignment_id: 2 }), current.offerings![1]])
        return HttpResponse.json({ data: current.offerings![0] })
      }),
    )

    renderRoute('/grupos/7')
    expect(await screen.findByText('Grupo 602 · Sexto B')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('combobox', { name: 'Docente de Inglés' }))
    const listbox = await screen.findByRole('listbox')
    const lucia = await within(listbox).findByRole('option', { name: /Lucía Montoya/ })
    expect(lucia).toHaveAttribute('aria-disabled', 'true')
    expect(within(listbox).getByText(/máximo 12 h/)).toBeInTheDocument()
    expect(within(listbox).getByText(/quedaría en 21 h/)).toBeInTheDocument()

    await userEvent.click(within(listbox).getByRole('option', { name: /Camilo Herrera/ }))

    await waitFor(() => expect(assigned).toEqual({ teacher_id: 4 }))
    expect(await screen.findByText('Camilo Herrera asignado a Inglés')).toBeInTheDocument()
    await waitFor(() => expect(screen.getByRole('combobox', { name: 'Docente de Inglés' })).toHaveTextContent('Camilo Herrera'))
  })

  it('un rol de solo consulta ve los docentes sin poder cambiarlos', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'groups.view', 'teaching_assignments.view']) })),
      http.get(`${API}/groups/7`, () => HttpResponse.json({ data: group([offering(11, 'ING', 'Inglés')]) })),
    )
    renderRoute('/grupos/7')
    expect(await screen.findByText('Grupo 602 · Sexto B')).toBeInTheDocument()
    expect(screen.queryByRole('combobox', { name: 'Docente de Inglés' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Agregar asignaturas/ })).not.toBeInTheDocument()
    expect(screen.getAllByText('Sin docente').length).toBeGreaterThan(0)
  })
})
