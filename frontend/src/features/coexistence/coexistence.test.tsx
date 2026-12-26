import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import type { CaseDetail, CaseListMeta, CaseStep, CoexistenceOptions } from './types'

const COORD = ['dashboard.view', 'students.view', 'coexistence.view', 'coexistence.create', 'coexistence.manage']
const GUARDIAN = ['dashboard.view', 'students.view_own', 'coexistence.view_own']

const step = (id: number, code: string, title: string, over: Partial<CaseStep> = {}): CaseStep => ({
  id, sequence: id, code, title, guidance: 'Orientación del paso', responsible: null, due_on: '2026-11-16', status: 'pending', status_label: 'Pendiente',
  notes: null, completed_at: null, completed_by: null, overdue: false, ...over,
})

const detail = (over: Partial<CaseDetail> = {}): CaseDetail => ({
  id: 2, code: 'CONV-2026-0002', access: 'full', situation_type: 2, type_label: 'Tipo II · Agresión, acoso o ciberacoso', category: 'acoso_escolar', category_label: 'Acoso escolar',
  title: 'Burlas repetidas en el descanso', occurred_on: '2026-11-10', status: 'follow_up', status_label: 'En seguimiento',
  responsible: { id: 4, name: 'Coordinación Demo' },
  students: [
    { id: 1, name: 'Paola Benavídez', code: '20260001', group: '601', role: 'afectado', role_label: 'Afectado(a)' },
    { id: 2, name: 'Hugo Navarrete', code: '20260002', group: '601', role: 'presunto_responsable', role_label: 'Presunto responsable' },
  ],
  steps: [
    step(1, 'informar_acudientes', 'Informar a los acudientes', { status: 'done', status_label: 'Cumplido', completed_at: '2026-11-11T15:00:00-05:00', completed_by: 'Coordinación Demo' }),
    step(2, 'descargos', 'Escuchar a las partes (descargos)', { overdue: true }),
  ],
  description: 'Durante varias semanas un compañero se burla de la estudiante.', place: 'Patio', reporter: 'Coordinación Demo', reported_at: '2026-11-11T10:00:00-05:00', source_note: null,
  closing_summary: null, closed_at: null,
  actions: [{ id: 1, type: 'event', summary: 'Caso abierto', body: null, student: null, author: 'Coordinación Demo', created_at: '2026-11-11T10:00:00-05:00' }],
  citations: [], commitments: [],
  referrals: [{ id: 5, case_id: 2, student: { id: 1, name: 'Paola Benavídez' }, destination: 'orientacion', destination_label: 'Orientación escolar', reason: 'Acompañamiento emocional.', status: 'attended', status_label: 'Atendida', response: null, has_response: true, sent_by: 'Coordinación Demo', created_at: '2026-11-12T10:00:00-05:00', responded_at: null, can_respond: false }],
  permissions: { manage: true, reopen: false },
  options: { managers: [{ id: 4, name: 'Coordinación Demo' }], guardians: { '1': [], '2': [] } },
  ...over,
})

const options: CoexistenceOptions = {
  types: [{ value: '1', label: 'Tipo I' }, { value: '2', label: 'Tipo II' }, { value: '3', label: 'Tipo III' }],
  categories: [{ value: 'conflicto', label: 'Conflicto' }, { value: 'agresion_verbal', label: 'Agresión verbal' }],
  roles: [{ value: 'afectado', label: 'Afectado(a)' }, { value: 'presunto_responsable', label: 'Presunto responsable' }, { value: 'testigo', label: 'Testigo' }, { value: 'involucrado', label: 'Involucrado(a)' }],
  destinations: [{ value: 'orientacion', label: 'Orientación escolar' }], parties: [{ value: 'student', label: 'Estudiante' }],
  managers: [], today: '2026-11-25',
}

const meta = (over: Partial<CaseListMeta> = {}): CaseListMeta => ({
  current_page: 1, last_page: 1, per_page: 25, total: 1, from: 1, to: 1, counts: { open: 1, overdue: 1, mine: 1, referrals: 0 }, can_create: true, can_manage: true, can_attend_referrals: false, ...over,
})

describe('convivencia', () => {
  it('lista los casos y avisa de los pasos vencidos', async () => {
    let lastParams: URLSearchParams | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(COORD) })),
      http.get(`${API}/coexistence/cases`, ({ request }) => {
        lastParams = new URL(request.url).searchParams
        return HttpResponse.json({ data: [{ id: 2, code: 'CONV-2026-0002', situation_type: 2, category: 'acoso_escolar', category_label: 'Acoso escolar', title: 'Burlas repetidas en el descanso', status: 'follow_up', status_label: 'En seguimiento', occurred_on: '2026-11-10', students: [{ id: 1, name: 'Paola Benavídez', role: 'afectado' }], responsible: 'Coordinación Demo', steps_total: 7, steps_done: 3, overdue_steps: 2, next_due_on: '2026-11-16', access: 'full' }], meta: meta() })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/convivencia')
    expect(await screen.findByRole('link', { name: 'Burlas repetidas en el descanso' })).toHaveAttribute('href', '/convivencia/2')
    expect(screen.getByText('2 vencidos')).toBeInTheDocument()
    expect(screen.getByRole('status')).toHaveTextContent('Hay 1 caso con pasos de la ruta vencidos.')
    expect(lastParams?.get('status')).toBe('active')
    await user.click(screen.getByRole('tab', { name: /Con pasos vencidos/ }))
    await waitFor(() => expect(lastParams?.get('overdue')).toBe('1'))
  })

  it('muestra la ruta con el paso vencido y registra un paso', async () => {
    let body: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(COORD) })),
      http.get(`${API}/coexistence/cases/2`, () => HttpResponse.json({ data: detail() })),
      http.patch(`${API}/coexistence/steps/2`, async ({ request }) => {
        body = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: detail({ steps: [detail().steps[0], { ...detail().steps[1], status: 'done', status_label: 'Cumplido', overdue: false }] }), message: 'Ruta actualizada.' })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/convivencia/2')
    const descargos = await screen.findByTestId('step-descargos')
    expect(within(descargos).getByText('Vencido')).toBeInTheDocument()
    expect(screen.getByText('Respuesta reservada de orientación escolar.')).toBeInTheDocument()
    await user.click(within(descargos).getByRole('button', { name: 'Registrar' }))
    await user.type(screen.getByLabelText('Constancia (opcional)'), 'Se escuchó a ambos estudiantes.')
    await user.click(screen.getByRole('button', { name: 'Guardar' }))
    await waitFor(() => expect(body).toEqual({ status: 'done', notes: 'Se escuchó a ambos estudiantes.', due_on: '2026-11-16' }))
    await waitFor(() => expect(within(screen.getByTestId('step-descargos')).queryByText('Vencido')).not.toBeInTheDocument())
  })

  it('al cerrar con pasos pendientes muestra cuáles faltan', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(COORD) })),
      http.get(`${API}/coexistence/cases/2`, () => HttpResponse.json({ data: detail() })),
      http.post(`${API}/coexistence/cases/2/close`, () =>
        HttpResponse.json({ message: 'No se puede cerrar: hay pasos de la ruta pendientes.', code: 'pending_steps', details: { steps: ['Escuchar a las partes (descargos)'] } }, { status: 422 })),
    )
    const user = userEvent.setup()
    renderRoute('/convivencia/2')
    await user.click(await screen.findByRole('button', { name: /Cerrar caso/ }))
    await user.type(screen.getByLabelText('Resumen de cierre'), 'Las partes se reconciliaron con acompañamiento.')
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: /Cerrar caso/ }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Pendientes: Escuchar a las partes (descargos).')
  })

  it('el acudiente ve una vista limitada sin bitácora ni acciones', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(GUARDIAN) })),
      http.get(`${API}/coexistence/cases/2`, () => HttpResponse.json({
        data: detail({ access: 'family', title: 'Acoso escolar', students: [detail().students[0]], description: undefined, actions: undefined, referrals: undefined, permissions: { manage: false }, options: null,
          citations: [{ id: 3, student: { id: 1, name: 'Paola Benavídez' }, guardian: null, scheduled_at: '2027-01-20T07:00', place: 'Coordinación', reason: 'Revisar la situación.', status: 'scheduled', status_label: 'Programada', outcome: null }] }),
      })),
    )
    renderRoute('/convivencia/2')
    expect(await screen.findByRole('heading', { name: 'Acoso escolar' })).toBeInTheDocument()
    expect(screen.getByText('Revisar la situación.')).toBeInTheDocument()
    expect(screen.queryByText('Bitácora')).not.toBeInTheDocument()
    expect(screen.queryByText('Hugo Navarrete')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Registrar' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Cerrar caso/ })).not.toBeInTheDocument()
  })

  it('reporta desde una novedad con el estudiante precargado', async () => {
    let sent: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'students.view_own', 'coexistence.view_own', 'coexistence.create']) })),
      http.get(`${API}/coexistence/options`, () => HttpResponse.json({ data: options })),
      http.get(`${API}/students/2`, () => HttpResponse.json({ data: { id: 2, full_name: 'Hugo Navarrete', student_code: '20260002', enrollment: { group: { code: '601' } } } })),
      http.post(`${API}/coexistence/cases`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ message: 'Los datos enviados no son válidos.', code: 'validation_error', errors: { category: ['El campo la categoría es obligatorio.'] } }, { status: 422 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/convivencia/nuevo?nota=77&estudiante=2')
    expect(await screen.findByText('Hugo Navarrete')).toBeInTheDocument()
    expect(screen.getByText(/vinculado a la novedad/)).toBeInTheDocument()
    await user.click(screen.getByRole('radio', { name: /Tipo III/ }))
    expect(screen.getByRole('alert')).toHaveTextContent('Policía de Infancia y Adolescencia')
    await user.type(screen.getByLabelText('Título breve'), 'Amenaza en clase')
    await user.click(screen.getByRole('button', { name: 'Abrir caso' }))
    await waitFor(() => expect(sent).toMatchObject({ situation_type: 3, class_session_note_id: 77, students: [{ student_id: 2, role: 'presunto_responsable' }] }))
    expect(await screen.findByText('El campo la categoría es obligatorio.')).toBeInTheDocument()
  })
})
