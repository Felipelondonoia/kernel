import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import type { DocumentOptions, ReportCardStatus, Verification } from './types'

const SECRETARY = ['dashboard.view', 'students.view', 'documents.view', 'documents.issue']
const DIRECTOR = ['dashboard.view', 'students.view_own', 'documents.comment']

const options = (over: Partial<DocumentOptions> = {}): DocumentOptions => ({
  academic_period_id: 1,
  years: [{ id: 1, name: 'Año lectivo 2026', status: 'in_progress' }],
  assessment_periods: [
    { id: 3, name: 'Tercer periodo', sequence: 3, status: 'closed', closed: true },
    { id: 4, name: 'Cuarto periodo', sequence: 4, status: 'open', closed: false },
  ],
  groups: [{ id: 7, code: '601', name: 'Sexto A', level: 'Sexto', director: 'Andrea Morales' }],
  types: [{ value: 'report_card', label: 'Boletín de periodo' }, { value: 'study_certificate', label: 'Constancia de estudio' }, { value: 'grades_certificate', label: 'Certificado de notas' }],
  permissions: { view: true, issue: true, revoke: false, comment: false },
  ...over,
})

const status = (over: Partial<ReportCardStatus> = {}): ReportCardStatus => ({
  group: { id: 7, code: '601', name: 'Sexto A', director: 'Andrea Morales' },
  period: { id: 3, name: 'Tercer periodo', status: 'closed', closed: true },
  students: [
    { enrollment_id: 11, student: { id: 1, name: 'Benavídez, Paola', code: '20260001' }, comment: 'Muy buen periodo.', comment_updated_at: '2026-09-10T10:00:00Z', document: null },
    { enrollment_id: 12, student: { id: 2, name: 'Navarrete, Hugo', code: '20260002' }, comment: null, comment_updated_at: null, document: null },
  ],
  permissions: { comment: false, issue: true },
  ...over,
})

describe('documentos', () => {
  it('secretaría emite los boletines de un corte cerrado', async () => {
    let issued: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(SECRETARY) })),
      http.get(`${API}/documents/options`, () => HttpResponse.json({ data: options() })),
      http.get(`${API}/documents/report-cards`, ({ request }) => {
        expect(new URL(request.url).searchParams.get('assessment_period_id')).toBe('3')
        return HttpResponse.json({ data: status() })
      }),
      http.post(`${API}/documents/report-cards`, async ({ request }) => {
        issued = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { batch_id: 'b', count: 2, numbers: ['BOL-2026-000001', 'BOL-2026-000002'] }, message: 'Se emitieron 2 boletines.' }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/documentos')
    expect(await screen.findByText('1 de 2 con observación · 0 de 2 boletines emitidos')).toBeInTheDocument()
    expect(screen.getAllByText('Sin emitir')).toHaveLength(2)
    expect(screen.queryByRole('button', { name: /Observación de/ })).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /Emitir boletines/ }))
    const dialog = screen.getByRole('dialog')
    expect(dialog).toHaveTextContent('1 estudiantes aún no tienen observación del director.')
    await user.click(within(dialog).getByRole('button', { name: 'Emitir' }))
    await waitFor(() => expect(issued).toEqual({ group_id: 7, assessment_period_id: 3 }))
  })

  it('el director escribe la observación y no ve emisión ni registro', async () => {
    let saved: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(DIRECTOR) })),
      http.get(`${API}/documents/options`, () => HttpResponse.json({ data: options({ permissions: { view: false, issue: false, revoke: false, comment: true } }) })),
      http.get(`${API}/documents/report-cards`, () => HttpResponse.json({ data: status({ period: { id: 4, name: 'Cuarto periodo', status: 'open', closed: false }, permissions: { comment: true, issue: false } }) })),
      http.put(`${API}/documents/report-cards/comments`, async ({ request }) => {
        saved = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { comment: 'Avanza bien.', updated_at: null }, message: 'Observación guardada.' })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/documentos?corte=4')
    await user.click(await screen.findByRole('button', { name: 'Observación de Navarrete, Hugo' }))
    expect(screen.queryByRole('tab', { name: 'Registro' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Emitir boletines/ })).not.toBeInTheDocument()
    await user.type(screen.getByLabelText('Observación'), 'Avanza bien.')
    expect(screen.getByText('12/800')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Guardar' }))
    await waitFor(() => expect(saved).toEqual({ enrollment_id: 12, assessment_period_id: 4, comment: 'Avanza bien.' }))
  })

  it('emite una constancia de estudio para el estudiante elegido', async () => {
    let body: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(SECRETARY) })),
      http.get(`${API}/documents/options`, () => HttpResponse.json({ data: options() })),
      http.get(`${API}/students`, () => HttpResponse.json({ data: [{ id: 5, full_name: 'Paola Benavídez', student_code: '20260001', enrollment: { group: { code: '601' } } }], meta: {} })),
      http.post(`${API}/documents/certificates`, async ({ request }) => {
        body = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { id: 9, type: 'study_certificate', type_label: 'Constancia de estudio', number: 'CON-2026-000002', title: 'Constancia de estudio — Año lectivo 2026', verification_code: 'ABCD-EFGH-JKMN', student: { id: 5, name: 'Paola Benavídez', code: '20260001' }, issued_at: '2026-12-26T10:00:00Z', issued_by: 'Secretaría', status: 'valid', revoked_at: null, revoke_reason: null, batch_id: null, can_revoke: false }, message: 'Documento CON-2026-000002 emitido.' }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/documentos?tab=certificados')
    await user.type(await screen.findByLabelText('Buscar estudiante'), 'Pao')
    await user.click(await screen.findByRole('button', { name: /Paola Benavídez/ }))
    await user.type(screen.getByLabelText('Con destino a (opcional)'), 'EPS')
    await user.click(screen.getByRole('button', { name: 'Emitir documento' }))
    await waitFor(() => expect(body).toEqual({ student_id: 5, type: 'study_certificate', academic_period_id: 1, purpose: 'EPS' }))
    expect(await screen.findByText('ABCD-EFGH-JKMN')).toBeInTheDocument()
  })

  it('la verificación pública muestra si el documento es auténtico o fue anulado', async () => {
    const v: Verification = { valid: false, status: 'revoked', number: 'BOL-2026-000003', type: 'Boletín de periodo', title: 'Boletín Tercer periodo — 601', institution: 'IE Demo', city: 'Ciudad Demo', student: 'Paola Benavídez', document: 'TI ****001', issued_at: '2026-09-14T13:00:00Z', revoked_at: '2026-09-20T13:00:00Z', revoke_reason: 'Reemplazado por BOL-2026-000099', content_hash: 'x' }
    server.use(
      http.get(`${API}/public/documents/:code`, ({ params }) => params.code === 'QPDN-CKX3-T9KH' ? HttpResponse.json({ data: v }) : HttpResponse.json({ message: 'No existe' }, { status: 404 })),
    )
    const user = userEvent.setup()
    renderRoute('/verificar/QPDN-CKX3-T9KH')
    expect(await screen.findByText('Documento anulado')).toBeInTheDocument()
    expect(screen.getByText(/Reemplazado por BOL-2026-000099/)).toBeInTheDocument()
    expect(screen.getByText('TI ****001')).toBeInTheDocument()
    const input = screen.getByLabelText('Código de verificación')
    await user.clear(input)
    await user.type(input, 'AAAA-BBBB-CCCC')
    await user.click(screen.getByRole('button', { name: 'Verificar' }))
    expect(await screen.findByText('No existe un documento con ese código.')).toBeInTheDocument()
  })
})
