import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import type { LessonPlan, PlanDetail, PlanningOverview } from './types'

const TEACHER = authUser(['dashboard.view', 'planning.create', 'grades.create'])
const COORD = authUser(['dashboard.view', 'planning.view', 'planning.review', 'grades.view'], { roles: [{ id: 3, name: 'coordinador', display_name: 'Coordinación' }] })

const corte = { id: 4, name: 'Cuarto periodo', sequence: 4, weight: 25, starts_on: '2026-09-14', ends_on: '2026-11-27', status: 'open' as const, closed_at: null }
const offering = { id: 2, subject: { id: 1, code: 'LEN', name: 'Lengua castellana' }, group: { id: 1, code: '601', name: 'Sexto A', level: 'Sexto' }, teacher: { id: 1, name: 'Paula Restrepo' }, academic_period_id: 1 }
const levels = [
  { name: 'Bajo', min_score: 1, max_score: 2.9 },
  { name: 'Básico', min_score: 3, max_score: 3.9 },
  { name: 'Alto', min_score: 4, max_score: 4.5 },
  { name: 'Superior', min_score: 4.6, max_score: 5 },
]
const emptyPlan: LessonPlan = {
  id: 9, status: 'draft', competencies: null, standards: null, dba: null, criteria: null, evidences: null, methodology: null, resources: null,
  performance_levels: { Bajo: '', Básico: '', Alto: '', Superior: '' }, units: [], submitted_at: null, reviewed_at: null, reviewer: null, review_comment: null,
  updated_at: '2026-09-20T10:00:00Z', updated_by: 'Paula Restrepo', events: [{ action: 'created', label: 'Creó el plan', comment: null, user: 'Paula Restrepo', at: '2026-09-20T10:00:00Z' }],
}
const detail = (over: Partial<PlanDetail> = {}): PlanDetail => ({
  offering, assessment_period: corte, assessment_periods: [corte], plan: emptyPlan, levels, activities: [], weight_total: 0,
  missing: ['las competencias', 'al menos una unidad o tema', 'actividades que sumen 100 % (van 0 %)'], can_edit: true, can_review: false, closed: false, ...over,
})

describe('planeación', () => {
  it('el docente ve sus asignaturas con el estado por corte y filtra por estado', async () => {
    const overview: PlanningOverview = {
      assessment_periods: [corte], assessment_period_id: 4, counts: { none: 1, draft: 0, submitted: 0, approved: 1, returned: 0 }, can_review: false, all: false,
      rows: [
        { offering, statuses: { 4: 'none' }, plan: null, activities: { count: 0, weight: 0 } },
        { offering: { ...offering, id: 3, group: { ...offering.group, code: '701' } }, statuses: { 4: 'approved' }, plan: { id: 1, status: 'approved', units: 3, submitted_at: null, updated_at: '2026-09-22T10:00:00Z' }, activities: { count: 5, weight: 100 } },
      ],
    }
    const seen: (string | null)[] = []
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/planning`, ({ request }) => {
        seen.push(new URL(request.url).searchParams.get('status'))
        return HttpResponse.json({ data: overview })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/planeacion')
    expect(await screen.findByRole('link', { name: 'Planear plan de Lengua castellana 601' })).toHaveAttribute('href', '/planeacion/2/4')
    expect(screen.getByRole('link', { name: 'Abrir plan de Lengua castellana 701' })).toBeInTheDocument()
    expect(screen.queryByRole('columnheader', { name: 'Docente' })).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /Sin plan/ }))
    await waitFor(() => expect(seen.at(-1)).toBe('none'))
  })

  it('crea el plan, agrega una unidad y guarda; no deja enviar mientras falte algo', async () => {
    let current = detail({ plan: null, missing: [] })
    let saved: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/planning/2/4`, () => HttpResponse.json({ data: current })),
      http.post(`${API}/planning/2/4`, () => {
        current = detail()
        return HttpResponse.json({ data: current }, { status: 201 })
      }),
      http.put(`${API}/lesson-plans/9`, async ({ request }) => {
        saved = (await request.json()) as Record<string, unknown>
        current = detail({ plan: { ...emptyPlan, competencies: 'Comprende textos.', units: [{ id: 1, title: 'El cuento', topics: null, starts_on: '2026-09-14', ends_on: '2026-11-27' }], updated_at: '2026-09-21T10:00:00Z' }, missing: ['actividades que sumen 100 % (van 0 %)'] })
        return HttpResponse.json({ data: current })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/planeacion/2/4')
    await user.click(await screen.findByRole('button', { name: 'Crear plan en blanco' }))
    expect(await screen.findByRole('list', { name: 'Pendientes del plan' })).toHaveTextContent('al menos una unidad o tema')
    expect(screen.getByRole('button', { name: 'Enviar a revisión' })).toBeDisabled()

    await user.type(screen.getByLabelText('Competencias *'), 'Comprende textos.')
    await user.click(screen.getByRole('button', { name: 'Agregar unidad' }))
    await user.type(screen.getByLabelText('Nombre de la unidad'), 'El cuento')
    await user.click(screen.getByRole('button', { name: 'Guardar plan' }))
    await waitFor(() => expect(saved).toMatchObject({ competencies: 'Comprende textos.', criteria: null, units: [{ title: 'El cuento', topics: null, starts_on: '2026-09-14', ends_on: '2026-11-27' }] }))
    expect(await screen.findByText('actividades que sumen 100 % (van 0 %)')).toBeInTheDocument()
  })

  it('agrega una actividad a la planilla desde el plan, ligada a una unidad', async () => {
    let posted: Record<string, unknown> | undefined
    const plan = { ...emptyPlan, units: [{ id: 5, title: 'El cuento', topics: null, starts_on: '2026-09-14', ends_on: '2026-10-09' }] }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/planning/2/4`, () => HttpResponse.json({ data: detail({ plan, weight_total: 60, activities: [{ id: 1, title: 'Quiz', description: null, category: 'saber', weight: 60, due_date: '2026-09-30', lesson_plan_unit_id: 5, graded_count: 12 }] }) })),
      http.post(`${API}/assessments`, async ({ request }) => {
        posted = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { id: 2 } }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/planeacion/2/4')
    expect(await screen.findByText('12 notas registradas')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Eliminar Quiz' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'Actividad' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText('Porcentaje (%)')).toHaveValue('40')
    await user.type(within(dialog).getByLabelText('Nombre'), 'Taller')
    await user.click(within(dialog).getByRole('combobox', { name: 'Unidad' }))
    await user.click(await screen.findByRole('option', { name: '1. El cuento' }))
    await user.click(within(dialog).getByRole('button', { name: 'Guardar' }))
    // Sin fecha, se toma el fin de la unidad.
    await waitFor(() => expect(posted).toMatchObject({ subject_offering_id: 2, assessment_period_id: 4, title: 'Taller', weight: 40, lesson_plan_unit_id: 5, due_date: '2026-10-09' }))
  })

  it('coordinación devuelve con observación obligatoria y aprueba', async () => {
    const calls: Record<string, unknown>[] = []
    const submitted = { ...emptyPlan, status: 'submitted' as const, competencies: 'Comprende textos.', submitted_at: '2026-09-18T18:30:00Z' }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: COORD })),
      http.get(`${API}/planning/2/4`, () => HttpResponse.json({ data: detail({ plan: submitted, can_edit: false, can_review: true, missing: [] }) })),
      http.post(`${API}/lesson-plans/9/review`, async ({ request }) => {
        const body = (await request.json()) as Record<string, unknown>
        calls.push(body)
        return HttpResponse.json({ data: detail({ plan: { ...submitted, status: body.approve ? 'approved' : 'returned' }, can_edit: false, can_review: false, missing: [] }) })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/planeacion/2/4')
    expect(await screen.findByText('Comprende textos.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Guardar plan' })).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Devolver con observaciones' }))
    expect(await screen.findByText(/al menos 10 caracteres/)).toBeInTheDocument()
    expect(calls).toHaveLength(0)
    await user.click(screen.getByRole('button', { name: 'Aprobar' }))
    await waitFor(() => expect(calls).toEqual([{ approve: true }]))
    expect(await screen.findByText('Aprobado')).toBeInTheDocument()
  })
})
