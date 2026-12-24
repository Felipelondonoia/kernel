import { describe, expect, it } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { clean } from './form-utils'
import { buildTemplate, TEMPLATE_COLUMNS } from './import-template'
import type { Student } from './types'

const person = {
  id: 5, document_type: 'TI', document_number: '1098765432', first_name: 'Valentina', middle_name: null, last_name: 'Ríos', second_last_name: 'Gómez',
  birth_date: '2014-03-10', sex: 'F' as const, email: null, phone: null, mobile: null, address: null, city: null, emergency_contact_name: null, emergency_contact_phone: null,
}

const student = (over: Partial<Student> = {}): Student => ({
  id: 1, student_code: '20260001', full_name: 'Valentina Ríos Gómez', sort_name: 'Ríos Gómez, Valentina', status: 'active', status_label: 'Activo', age: 12,
  admission_date: '2026-01-19', previous_school: null, person,
  enrollment: { id: 9, status: 'enrolled', academic_period_id: 1, group: { id: 7, code: '601', name: 'Sexto A', level: 'Sexto' }, enrolled_at: '2026-01-19', withdrawn_at: null, withdrawal_reason: null },
  guardians: [{
    id: 3, full_name: 'Marta Gómez', relationship: 'madre', relationship_label: 'Madre', is_primary: true, lives_with_student: true, can_pick_up: true, is_financial_responsible: false,
    occupation: null, workplace: null, siblings: [],
    person: { document_type: null, document_number: null, first_name: 'Marta', middle_name: null, last_name: 'Gómez', second_last_name: null, mobile: '3001234567', phone: null, email: null, address: null, city: null },
  }],
  permissions: { update: false, change_status: false, enroll: false, view_sensitive: false, update_sensitive: false, view_contact: false, view_observations: true, create_observation: true },
  ...over,
})

const listMeta = { current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1, academic_period: { id: 1, name: 'Año lectivo 2026' } }

describe('estudiantes', () => {
  it('lista con grupo y oculta acciones de secretaría a un docente', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'students.view_own', 'grades.create', 'followups.create']) })),
      http.get(`${API}/students/group-options`, () => HttpResponse.json({ data: { academic_period: null, groups: [] } })),
      http.get(`${API}/students`, () => HttpResponse.json({ data: [student()], meta: { ...listMeta, can_create: false, can_import: false } })),
    )
    renderRoute('/estudiantes')
    expect(await screen.findByText('Ríos Gómez, Valentina')).toBeInTheDocument()
    expect(screen.getByText('601')).toBeInTheDocument()
    expect(screen.queryByText('Nuevo estudiante')).not.toBeInTheDocument()
    expect(screen.queryByText('Importar CSV')).not.toBeInTheDocument()
  })

  it('la ficha de un docente no muestra salud ni edición, y sí el celular del acudiente', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'students.view_own', 'grades.create', 'followups.create']) })),
      http.get(`${API}/students/1`, () => HttpResponse.json({ data: student() })),
    )
    renderRoute('/estudiantes/1')
    expect(await screen.findByRole('heading', { name: 'Valentina Ríos Gómez' })).toBeInTheDocument()
    expect(screen.getByText('3001234567')).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: 'Salud y contexto' })).not.toBeInTheDocument()
    expect(screen.getByRole('tab', { name: 'Observador' })).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /Editar/ })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Trasladar/ })).not.toBeInTheDocument()
  })

  it('traslada de grupo exigiendo el motivo', async () => {
    const posted: unknown[] = []
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'students.view', 'enrollments.update']) })),
      http.get(`${API}/students/1`, () => HttpResponse.json({ data: student({ permissions: { ...student().permissions!, enroll: true, view_contact: true } }) })),
      http.get(`${API}/students/group-options`, () => HttpResponse.json({ data: { academic_period: { id: 1, name: 'Año lectivo 2026', is_closed: false }, groups: [
        { id: 7, code: '601', name: 'Sexto A', level: { id: 1, name: 'Sexto' }, campus: 'Principal', shift: 'Mañana', capacity: 35, enrolled: 30 },
        { id: 8, code: '602', name: 'Sexto B', level: { id: 1, name: 'Sexto' }, campus: 'Principal', shift: 'Mañana', capacity: 35, enrolled: 20 },
      ] } })),
      http.post(`${API}/students/1/enrollments/9/transfer`, async ({ request }) => {
        posted.push(await request.json())
        return HttpResponse.json({ data: student({ enrollment: { ...student().enrollment!, group: { id: 8, code: '602', name: 'Sexto B', level: 'Sexto' } } }) })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/estudiantes/1')
    await user.click(await screen.findByRole('button', { name: /Trasladar/ }))
    await user.click(screen.getByLabelText('Nuevo grupo'))
    await user.click(await screen.findByRole('option', { name: /602/ }))
    const submit = screen.getAllByRole('button', { name: /Trasladar de grupo/ }).at(-1)!
    expect(submit).toBeDisabled()
    await user.type(screen.getByLabelText('Motivo'), 'Cambio de jornada')
    await user.click(submit)
    await waitFor(() => expect(posted).toEqual([{ academic_group_id: 8, reason: 'Cambio de jornada' }]))
  })

  it('la plantilla CSV trae las columnas que espera el backend', () => {
    const [header] = buildTemplate().replace('\uFEFF', '').split('\n')
    expect(header.split(';')).toEqual(TEMPLATE_COLUMNS)
    expect(TEMPLATE_COLUMNS.slice(0, 2)).toEqual(['tipo_documento', 'numero_documento'])
  })

  it('clean convierte vacíos en null de forma recursiva', () => {
    expect(clean({ a: ' x ', b: '', c: [{ d: '' }], e: true })).toEqual({ a: 'x', b: null, c: [{ d: null }], e: true })
  })
})
