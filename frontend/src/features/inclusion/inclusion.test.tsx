import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { accommodationLines } from './logic'
import type { PiarContent, PiarDetail } from './types'

const TEACHER = authUser(['dashboard.view', 'inclusion.view_own', 'inclusion.create'])
const COUNSELOR = authUser(['dashboard.view', 'inclusion.view', 'inclusion.create', 'inclusion.review'])
const GUARDIAN = authUser(['dashboard.view', 'inclusion.view_own', 'inclusion.acknowledge'])

const categories = [{ key: 'tea', label: 'Trastorno del espectro autista (TEA)', disability: true }, { key: 'tdah', label: 'TDAH', disability: false }]
const content: PiarContent = {
  generated_at: '2026-11-20T10:00:00-05:00', institution: 'Colegio Demo', academic_period: 'Año lectivo 2026',
  annex1: {
    student: { name: 'Laura Acuña', document: 'TI 1', birth_date: '2014-01-01', age: 12, sex: 'Femenino', code: '20260118', grade: 'Sexto', group: '601', campus: 'Principal', shift: 'Mañana', homeroom_teacher: 'Andrea Morales', admission_date: null, previous_school: null },
    guardians: [{ name: 'Marta Acuña', relationship: 'Madre', phone: '300', primary: true, lives_with: true }],
    health: { insurer: 'EPS Demo', diagnosis: 'Autismo F84.0', source: 'Psiquiatría', date: null, has_medical_support: true, categories: [{ key: 'tea', label: 'Trastorno del espectro autista (TEA)', disability: true }], multiple: false },
    education: { history: [{ year: '2026', group: '601', status: 'Matriculado' }], attendance_pct: 95 },
    reported_by: 'Andrea Morales',
  },
  annex2: {
    characterization: [{ label: 'TEA', text: 'Puede necesitar anticipación de cambios.' }], curricular_flexibility: false,
    barriers: ['Cambios de rutina sin aviso'], supports: ['Agenda visual'], curricular: ['Mismos aprendizajes'], didactic: ['Instrucciones cortas'], evaluative: ['Más tiempo'],
    subjects: [{ offering_id: 1, subject: 'Matemáticas', area: 'Matemáticas', teacher: 'Andrea Morales', objectives: 'Los mismos del grupo.', plan_source: 'Plan aprobado', area_adjustments: [] }],
    home: ['Rutina de estudio'], platform: ['Pruebas en línea: 25 % más del tiempo límite.'], review: 'Se revisa cada periodo.',
  },
  annex3: { commitments: { institution: ['Aplicar los ajustes'], family: ['Asistir a las reuniones'], student: ['Usar la agenda'] }, participants: [{ name: 'Andrea Morales', role: 'Docente que reporta' }] },
}
const detail = (over: Partial<PiarDetail> = {}, piar: Partial<NonNullable<PiarDetail['piar']>> | null = {}): PiarDetail => ({
  student: { id: 118, name: 'Laura Acuña', code: '20260118', group: '601' },
  academic_period: { id: 1, name: 'Año lectivo 2026' }, enrolled: true, categories,
  piar: piar === null ? null : {
    id: 7, status: 'in_review', status_label: 'En revisión', version: 1, categories: ['Trastorno del espectro autista (TEA)'], generated_at: content.generated_at, family_ack_at: null,
    diagnosis: 'Autismo F84.0', diagnosis_source: 'Psiquiatría', diagnosis_date: null, has_medical_support: true,
    accommodations: { extra_time_pct: 25, extra_days: 1, read_aloud: false, large_text: false }, content,
    author: 'Andrea Morales', reviewer: null, reviewed_at: null, review_comment: null, family_ack_by: null, events: [], ...piar,
  },
  followup: null,
  can: { create: true, review: false, acknowledge: false, see_diagnosis: true },
  ...over,
})

describe('Inclusión (PIAR)', () => {
  it('el docente solo escribe el diagnóstico y la plataforma genera el PIAR', async () => {
    let sent: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/inclusion/students/118`, () => HttpResponse.json({ data: detail({}, null) })),
      http.post(`${API}/inclusion/analyze`, () => HttpResponse.json({ data: { detected: [{ ...categories[0], kind: 'discapacidad', matches: ['autismo'] }], categories } })),
      http.post(`${API}/inclusion/students/118`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: detail() }, { status: 201 })
      }),
    )
    renderRoute('/inclusion/118')
    const box = await screen.findByLabelText('Diagnóstico')
    // No hay campos de los anexos para diligenciar: solo el diagnóstico y sus datos de soporte.
    expect(screen.queryByLabelText(/Barreras/)).toBeNull()
    await userEvent.type(box, 'Autismo F84.0')
    expect(await screen.findByText('La plataforma reconoce:')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Generar el PIAR/ }))
    await waitFor(() => expect(sent).toMatchObject({ diagnosis: 'Autismo F84.0', has_medical_support: false }))
    expect(await screen.findByRole('tab', { name: /Anexo 2/ })).toBeInTheDocument()
    expect(screen.getByText('En revisión')).toBeInTheDocument()
  })

  it('si no reconoce el diagnóstico, pide elegir la categoría', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/inclusion/students/118`, () => HttpResponse.json({ data: detail({}, null) })),
      http.post(`${API}/inclusion/analyze`, () => HttpResponse.json({ data: { detected: [], categories } })),
    )
    renderRoute('/inclusion/118')
    await userEvent.type(await screen.findByLabelText('Diagnóstico'), 'Condición en estudio')
    expect(await screen.findByText(/Elija la categoría/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Generar el PIAR/ })).toBeDisabled()
  })

  it('orientación aprueba; la familia confirma el acta', async () => {
    let decision: unknown = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: COUNSELOR })),
      http.get(`${API}/inclusion/students/118`, () => HttpResponse.json({ data: detail({ can: { create: true, review: true, acknowledge: false, see_diagnosis: true } }) })),
      http.post(`${API}/inclusion/piars/7/review`, async ({ request }) => {
        decision = await request.json()
        return HttpResponse.json({ data: detail({}, { status: 'approved', status_label: 'Aprobado', reviewer: 'Orientación' }) })
      }),
    )
    renderRoute('/inclusion/118?anexo=anexo2')
    expect(await screen.findByText('Cambios de rutina sin aviso')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Aprobar' }))
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Aprobar' }))
    await waitFor(() => expect(decision).toMatchObject({ decision: 'approve' }))
    expect(await screen.findByText(/Ajustes que ya aplica la plataforma/)).toBeInTheDocument()
  })

  it('el acudiente confirma que conoce el PIAR', async () => {
    let acked = false
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: GUARDIAN })),
      http.get(`${API}/inclusion/students/118`, () => HttpResponse.json({ data: detail({ can: { create: false, review: false, acknowledge: true, see_diagnosis: true } }, { status: 'approved', status_label: 'Aprobado' }) })),
      http.post(`${API}/inclusion/piars/7/acknowledge`, () => {
        acked = true
        return HttpResponse.json({ data: detail({ can: { create: false, review: false, acknowledge: false, see_diagnosis: true } }, { status: 'approved', status_label: 'Aprobado', family_ack_at: '2026-11-21T10:00:00-05:00' }) })
      }),
    )
    renderRoute('/inclusion/118')
    await userEvent.click(await screen.findByRole('button', { name: /Conozco y acepto/ }))
    await waitFor(() => expect(acked).toBe(true))
    expect(await screen.findByText(/Familia confirmó/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Cambiar el diagnóstico/ })).toBeNull()
  })

  it('describe los ajustes automáticos', () => {
    expect(accommodationLines({ extra_time_pct: 50, extra_days: 1, read_aloud: true, large_text: false })).toEqual([
      '50 % más de tiempo en las pruebas en línea', '1 día adicional para las entregas', 'Lectura en voz alta de los enunciados',
    ])
  })
})
