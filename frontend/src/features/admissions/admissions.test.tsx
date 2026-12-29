import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { fileProblem, routeSteps, seatTone, trackingUrl } from './logic'
import type { ApplicantDetail, FamilyRenewals, PublicOptions } from './types'

const GUARDIAN = authUser(['dashboard.view', 'admissions.renew'])
const SECRETARY = authUser(['dashboard.view', 'admissions.view', 'admissions.manage'])
const COUNSELOR = authUser(['dashboard.view', 'admissions.view', 'admissions.interview'])

const options: PublicOptions = {
  institution: { name: 'Colegio Demo', code: 'DEMO' }, open: true, access: 'invitation', needs_invitation: true, invitation: { guardian_name: 'Luz Prueba', email: 'luz@familia.test', academic_level_id: 1 }, message: 'Inscripciones hasta el 31 de enero.',
  academic_period: { name: 'Año lectivo 2027', starts_on: '2027-01-18' },
  levels: [{ id: 1, name: 'Sexto', has_seats: true }, { id: 6, name: 'Undécimo', has_seats: false }],
  requirements: [{ id: 1, name: 'Registro civil', description: null, required: true, level_ids: null }],
  relationships: [{ value: 'madre', label: 'Madre' }], document_types: ['TI', 'RC', 'CC'], accept: ['pdf', 'jpg', 'jpeg', 'png'], max_kb: 5120,
}

const renewal = (over: Partial<FamilyRenewals['children'][number]> = {}): FamilyRenewals['children'][number] => ({
  id: 1, student_id: 1, student: 'Prueba, Ana', code: '20260001', from_group: '601', from_level: 'Sexto', proposed_level_id: 2, proposed_level: 'Séptimo',
  promotion: 'promoted', promotion_label: 'Promovido', failing_subjects: 0, resolved: false, status: 'pending', status_label: 'Espera a la familia',
  family_confirmed_at: null, confirmed_by: null, decline_reason: null, group: null, enrollment_id: null,
  name: 'Ana Prueba', data: { address: 'Calle 1', health_insurer: 'EPS Demo' }, can_answer: true, ...over,
})

describe('Admisiones y matrícula', () => {
  it('validaciones locales de archivos, cupos y enlace de seguimiento', () => {
    expect(fileProblem(new File(['x'], 'virus.exe'), ['pdf', 'png'], 100)).toMatch(/Formato/)
    expect(fileProblem(new File([new Uint8Array(2048)], 'doc.pdf'), ['pdf'], 1)).toMatch(/MB/)
    expect(fileProblem(new File(['x'], 'Doc.PDF'), ['pdf'], 100)).toBeNull()
    expect(seatTone(0, 30)).toBe('none')
    expect(seatTone(2, 30)).toBe('low')
    expect(seatTone(10, 30)).toBe('ok')
    expect(trackingUrl('https://x.test', 'DEMO', 'A27-ABC123', 't o')).toBe('https://x.test/inscripciones/DEMO/seguimiento?codigo=A27-ABC123&clave=t%20o')
  })

  it('la ruta de admisión marca cada paso en orden', () => {
    const base = { status: 'in_process' as const, progress: { required: 2, approved: 2 }, appointments: { psychology: { at: 'x' }, coordination: { at: null } }, interview: { done_at: null }, validation: { at: null }, payment: { complete: false } }
    expect(routeSteps(base).map((s) => s.done)).toEqual([true, false, false, false, false, false, false])
    const all = routeSteps({ ...base, status: 'enrolled', appointments: { psychology: { at: 'x' }, coordination: { at: 'y' } }, interview: { done_at: 'x' }, validation: { at: 'x' }, payment: { complete: true } })
    expect(all.every((s) => s.done)).toBe(true)
    expect(all.map((s) => s.who)).toEqual(['Secretaría', 'Secretaría', 'Psicología', 'Coordinación', 'Coordinación', 'Secretaría', 'Coordinación'])
  })

  it('sin el enlace de secretaría la familia no puede inscribirse', async () => {
    server.use(http.get(`${API}/public/admissions/DEMO`, () => HttpResponse.json({ data: { ...options, open: false, invitation: null } })))
    renderRoute('/inscripciones/demo')
    expect(await screen.findByTestId('closed')).toHaveTextContent(/enlace personal que envía la secretaría/)
    expect(screen.queryByRole('button', { name: /Enviar pre-inscripción/ })).not.toBeInTheDocument()
  })

  it('la pre-inscripción pública exige la autorización de datos y entrega el código de seguimiento', async () => {
    let sent: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/public/admissions/DEMO`, ({ request }) => HttpResponse.json({ data: new URL(request.url).searchParams.get('invitacion') === 'tok' ? options : { ...options, open: false, invitation: null } })),
      http.post(`${API}/public/admissions/DEMO`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { code: 'A27-ABC123', token: 'secreto', mail_sent: true } }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/inscripciones/demo?invitacion=tok')
    expect(await screen.findByText('Inscripciones hasta el 31 de enero.')).toBeInTheDocument()
    expect(screen.getByText('Luz Prueba')).toBeInTheDocument()
    // El correo y el grado llegan prellenados desde la invitación.
    await waitFor(() => expect(screen.getByLabelText('Correo electrónico')).toHaveValue('luz@familia.test'))
    await user.click(screen.getByRole('button', { name: /Enviar pre-inscripción/ }))
    expect(await screen.findByText('Revise los campos marcados.')).toBeInTheDocument()
    expect(screen.getByText(/Debe autorizar el tratamiento/)).toBeInTheDocument()
    expect(sent).toBeNull()

    await user.type(screen.getByLabelText('Número de documento', { selector: '#f-document_number' }), '1100223344')
    await user.type(screen.getByLabelText('Primer nombre'), 'Ana')
    await user.type(screen.getByLabelText('Primer apellido'), 'Prueba')
    await user.type(screen.getByLabelText('Fecha de nacimiento'), '2015-05-05')
    await user.type(screen.getByLabelText('Número de documento', { selector: '#f-guardian_document_number' }), '43123456')
    await user.type(screen.getByLabelText('Nombres'), 'Luz')
    await user.type(screen.getByLabelText('Apellidos'), 'Prueba')
    await user.click(screen.getByRole('combobox', { name: 'Parentesco' }))
    await user.click(await screen.findByRole('option', { name: 'Madre' }))
    await user.type(screen.getByLabelText('Celular'), '3001112233')
    await user.click(screen.getByRole('checkbox', { name: 'Autorizo el tratamiento de datos' }))
    await user.click(screen.getByRole('button', { name: /Enviar pre-inscripción/ }))

    expect(await screen.findByTestId('tracking-code')).toHaveTextContent('A27-ABC123')
    expect(sent).toMatchObject({ academic_level_id: 1, first_name: 'Ana', guardian_email: 'luz@familia.test', consent: true, website: '', invitation: 'tok' })
    expect(screen.getByText(/También le enviamos el enlace/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Cargar los documentos' })).toHaveAttribute('href', '/inscripciones/DEMO/seguimiento?codigo=A27-ABC123&clave=secreto')
  })

  it('la familia confirma la renovación y actualiza sus datos', async () => {
    let sent: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: GUARDIAN })),
      http.get(`${API}/admissions/family`, () => HttpResponse.json({ data: { target: { id: 2, name: 'Año lectivo 2027', starts_on: '2027-01-18' }, guardian: { mobile: '300', email: 'a@b.test' }, children: [renewal()] } })),
      http.post(`${API}/admissions/renewals/1/answer`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { target: { id: 2, name: 'Año lectivo 2027', starts_on: '2027-01-18' }, children: [renewal({ status: 'confirmed', status_label: 'Confirmada', can_answer: false, family_confirmed_at: '2026-12-28T10:00:00-05:00' })] } })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/renovar-matricula')
    const card = await screen.findByText('Ana Prueba')
    expect(screen.getByText(/Pasa a séptimo/)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Sí, continúa en el colegio' }))
    const addr = screen.getByLabelText('Dirección de Ana')
    await user.clear(addr)
    await user.type(addr, 'Carrera 9')
    await user.click(screen.getByRole('button', { name: /Confirmar la renovación/ }))
    await waitFor(() => expect(sent).toMatchObject({ continue: true, address: 'Carrera 9', guardian_mobile: '300' }))
    expect(await screen.findByText(/Confirmó la renovación/)).toBeInTheDocument()
    expect(card).toBeInTheDocument()
  })

  it('secretaría agenda las citas y revisa documentos, pero no hace el test ni cambia el estado', async () => {
    let rejected: Record<string, unknown> | null = null
    let scheduled: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: SECRETARY })),
      http.get(`${API}/admissions/applicants/5`, () => HttpResponse.json({ data: detail() })),
      http.post(`${API}/admissions/applicants/5/documents/9/review`, async ({ request }) => {
        rejected = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: detail() })
      }),
      http.post(`${API}/admissions/applicants/5/appointments`, async ({ request }) => {
        scheduled = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: detail({ status: 'in_process' }) })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/matricula/aspirantes/5')
    expect(await screen.findByRole('heading', { name: 'Ana Prueba' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Admitir/ })).not.toBeInTheDocument()
    expect(screen.getByText('El estado lo cambia coordinación académica.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Guardar test' })).not.toBeInTheDocument()
    const row = screen.getByText('Registro civil').closest('[data-requirement]') as HTMLElement
    await user.click(within(row).getByRole('button', { name: /Rechazar/ }))
    const btn = within(row).getAllByRole('button', { name: 'Rechazar' }).at(-1)!
    expect(btn).toBeDisabled()
    await user.type(within(row).getByLabelText(/Motivo del rechazo/), 'Borroso')
    await user.click(btn)
    await waitFor(() => expect(rejected).toEqual({ status: 'rejected', comment: 'Borroso' }))

    await user.type(screen.getByLabelText('Fecha de la entrevista con psicología'), '2027-01-10T08:00')
    await user.type(screen.getByLabelText('Fecha de la cita con coordinación'), '2027-01-11T09:30')
    await user.click(screen.getByRole('button', { name: /Agendar citas/ }))
    await waitFor(() => expect(scheduled).toMatchObject({ interview_at: '2027-01-10 08:00', interviewer_id: 7, coord_at: '2027-01-11 09:30', coordinator_id: 8 }))
  })

  it('psicología diligencia el test completo antes de guardarlo', async () => {
    let sent: Record<string, unknown> | null = null
    const d = detail({
      status: 'in_process', can: { ...detail().can, review: false, upload: false, schedule: false, interview: true, withdraw: false },
      interview: { ...detail().interview, template: [{ key: 'motivo', text: '¿Por qué eligen el colegio?', type: 'text' }, { key: 'normas', text: 'Acepta las normas', type: 'scale' }] },
    })
    let current = d
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: COUNSELOR })),
      http.get(`${API}/admissions/applicants/5`, () => HttpResponse.json({ data: current })),
      http.post(`${API}/admissions/applicants/5/interview`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        current = { ...d, interview: { ...d.interview, done_at: '2027-01-10T09:00:00-05:00', by: 'Psicóloga', concept: 'favorable', concept_label: 'Favorable' } }
        return HttpResponse.json({ data: current })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/matricula/aspirantes/5')
    const save = await screen.findByRole('button', { name: 'Guardar test' })
    expect(save).toBeDisabled()
    expect(screen.getByText('Faltan 2 respuesta(s).')).toBeInTheDocument()
    await user.type(screen.getByLabelText('1. ¿Por qué eligen el colegio?'), 'Cercanía')
    await user.click(screen.getByRole('radio', { name: '4' }))
    await user.click(screen.getByRole('combobox', { name: 'Concepto de la entrevista' }))
    await user.click(await screen.findByRole('option', { name: 'Favorable' }))
    await user.click(save)
    await waitFor(() => expect(sent).toMatchObject({ answers: { motivo: 'Cercanía', normas: 4 }, concept: 'favorable' }))
    expect(await screen.findByTestId('interview-concept')).toHaveTextContent('Favorable')
  }, 15000)
})

function detail(over: Partial<ApplicantDetail> = {}): ApplicantDetail {
  return {
    id: 5, code: 'A27-ABC123', status: 'submitted', status_label: 'Pre-inscrito', academic_period: 'Año lectivo 2027', level: { id: 1, name: 'Sexto' }, created_at: null,
    student: { name: 'Ana Prueba', document_type: 'TI', document_number: '1100', birth_date: '2015-05-05', age: 11, sex: 'F', address: null, previous_school: null, health_insurer: null, has_disability: false, family_notes: null },
    guardian: { name: 'Luz Prueba', document: 'CC 43', relationship: 'Madre', email: 'luz@familia.test', mobile: '300' }, consent_at: '2026-12-20T10:00:00-05:00',
    documents: [{ id: 1, name: 'Registro civil', description: null, required: true, level_ids: null, document: { id: 9, file_name: 'rc.pdf', size: 10, status: 'pending', status_label: 'Por revisar', comment: null, uploaded_at: null } }],
    progress: { required: 1, approved: 0, pending_review: 1, rejected: 0, missing: [] },
    invited: true,
    appointments: { psychology: { at: null, place: null, user_id: null, user: null }, coordination: { at: null, place: null, user_id: null, user: null } },
    staff: { psychology: [{ id: 7, name: 'Psicóloga Demo' }], coordination: [{ id: 8, name: 'Coordinador Demo' }] },
    interview: { done_at: null, by: null, concept: null, concept_label: null, recommendations: null, test: null, notes: null, template: null },
    validation: { at: null, by: null, result: null, result_label: null, notes: null, commitments: [], accepted: false },
    payment: { expected: 500000, verified: 0, pending: 0, complete: false, supports: [] },
    blockers: ['Falta aprobar documentos'],
    decision: { by: null, at: null, note: null }, free_seats: 10, groups: [], enrollment: null, events: [],
    can: { review: true, upload: true, schedule: true, interview: false, validate: false, decide: false, verify_payment: true, upload_payment: false, enroll: false, withdraw: true },
    ...over,
  }
}
