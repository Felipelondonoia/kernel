import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { easyReadText, minutesText } from './logic'
import type { AiStatus, AiUsage } from './types'

const FEATURES = ['plan_draft', 'quiz_questions', 'report_comment', 'submission_feedback', 'commission_minutes', 'piar_easy_read'] as const
const status = (over: Partial<AiStatus> = {}): AiStatus => ({
  configured: true, enabled: true, model: 'modelo-prueba', simulated: false, monthly_budget_usd: 20, month_spent_usd: 4.5,
  features: Object.fromEntries(FEATURES.map((f) => [f, { available: true, reason: null, message: null }])) as AiStatus['features'], ...over,
})
const templates = FEATURES.map((k) => ({ key: k, version: '1', label: `Función ${k}`, description: 'Descripción.', module: 'Módulo' }))
const usage: AiUsage = {
  month: '2026-12',
  summary: { total: 5, completed: 4, failed: 1, accepted: 3, discarded: 1, tokens: 12000, cost_usd: 0.0812, cost_cop: 325, budget_usd: 20, cop_per_usd: 4000 },
  by_feature: [{ feature: 'plan_draft', label: 'Copiloto de planeación', total: 5, completed: 4, failed: 1, accepted: 3, discarded: 1, tokens: 12000, cost_usd: 0.0812 }],
  generations: [
    { id: 2, created_at: '2026-12-10T15:00:00-05:00', user: 'Docente Demo', feature: 'plan_draft', label: 'Copiloto de planeación', template_version: 'plan_draft@1', model: 'modelo-prueba', status: 'completed', error_code: null, tokens: 3000, cost_usd: 0.02, duration_ms: 18000, anonymized_count: 0, decision: 'accepted' },
    { id: 1, created_at: '2026-12-09T15:00:00-05:00', user: 'Docente Demo', feature: 'plan_draft', label: 'Copiloto de planeación', template_version: 'plan_draft@1', model: 'modelo-prueba', status: 'failed', error_code: 'refused', tokens: 0, cost_usd: 0, duration_ms: 900, anonymized_count: 0, decision: 'pending' },
  ],
  meta: { current_page: 1, last_page: 1, total: 2 },
}
const settings = { enabled: true, features: Object.fromEntries(FEATURES.map((f) => [f, true])), monthly_budget_usd: 20 }

describe('Motor de IA', () => {
  it('arma el texto del acta y de la lectura fácil', () => {
    const t = minutesText({ introduction: 'Se reunió la comisión.', general_analysis: 'Promedio 3,8.', cases: [{ student: 'Ana Prueba', situation: 'Bajo en Matemáticas.', recommendation: 'Plan de apoyo.' }], commitments: ['Citar a la familia'], closing: 'Se levanta la sesión.' }, 'Acta · Grupo 601')
    expect(t.split('\n')[0]).toBe('Acta · Grupo 601')
    expect(t).toContain('1. Ana Prueba. Bajo en Matemáticas. Recomendación: Plan de apoyo.')
    expect(t).toContain('- Citar a la familia')
    expect(t).not.toMatch(/\n{3}/)
    expect(easyReadText({ summary: 'Hola.', school_actions: ['Te damos más tiempo'], family_actions: [], student_actions: ['Pido ayuda'] }))
      .toBe('Hola. Lo que hará el colegio: Te damos más tiempo. Lo que haré yo: Pido ayuda.')
  })

  it('rectoría ve el consumo, los costos y la bitácora, pero no cambia los ajustes', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'ai.use', 'ai.usage']) })),
      http.get(`${API}/ai/status`, () => HttpResponse.json({ data: status() })),
      http.get(`${API}/ai/settings`, () => HttpResponse.json({ data: { settings, templates, status: status(), can_manage: false } })),
      http.get(`${API}/ai/usage`, () => HttpResponse.json({ data: usage })),
    )
    renderRoute('/motor-ia')
    expect(await screen.findByText('Disponible')).toBeInTheDocument()
    expect(screen.getByRole('meter', { name: 'Presupuesto usado' })).toHaveAttribute('aria-valuenow', '23')
    expect(await screen.findByText('75 %')).toBeInTheDocument()
    expect(screen.getAllByText('Copiloto de planeación').length).toBeGreaterThan(1)
    expect(screen.getByText('El modelo no lo redactó')).toBeInTheDocument()
    expect(screen.getAllByText('plan_draft@1').length).toBe(2)

    await userEvent.click(screen.getByRole('tab', { name: 'Ajustes y plantillas' }))
    expect(screen.getByText(/Solo la administración/)).toBeInTheDocument()
    expect(screen.getByRole('switch', { name: 'Usar IA en la institución' })).toBeDisabled()
    expect(screen.queryByRole('button', { name: 'Guardar ajustes' })).not.toBeInTheDocument()
  }, 20000)

  it('la administración apaga una función y fija el presupuesto; sin llave avisa qué falta', async () => {
    let sent: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'ai.use', 'ai.usage', 'ai.manage']) })),
      http.get(`${API}/ai/status`, () => HttpResponse.json({ data: status({ configured: false }) })),
      http.get(`${API}/ai/settings`, () => HttpResponse.json({ data: { settings, templates, status: status({ configured: false }), can_manage: true } })),
      http.get(`${API}/ai/usage`, () => HttpResponse.json({ data: { ...usage, generations: [], by_feature: [] } })),
      http.put(`${API}/ai/settings`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ message: 'Ajustes de IA guardados.', data: {} })
      }),
    )
    renderRoute('/motor-ia?vista=ajustes')
    expect(await screen.findByText('Sin configurar')).toBeInTheDocument()
    expect(screen.getByText(/ANTHROPIC_API_KEY/)).toBeInTheDocument()
    await userEvent.click(await screen.findByRole('switch', { name: 'Función quiz_questions' }))
    const budget = screen.getByLabelText('Presupuesto mensual (USD)')
    await userEvent.clear(budget)
    await userEvent.type(budget, '-3')
    expect(screen.getByText(/entre 0 y 10.000/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Guardar ajustes' })).toBeDisabled()
    await userEvent.clear(budget)
    await userEvent.type(budget, '7,5')
    await userEvent.click(screen.getByRole('button', { name: 'Guardar ajustes' }))
    await screen.findByText('Ajustes de IA guardados.')
    expect(sent).toMatchObject({ enabled: true, monthly_budget_usd: 7.5, features: { quiz_questions: false, plan_draft: true } })
  }, 20000)

  it('el docente propone el plan con IA, revisa el borrador y lo aplica al formulario sin guardar', async () => {
    const decisions: string[] = []
    let body: Record<string, unknown> | null = null
    const corte = { id: 4, name: 'Cuarto periodo', sequence: 4, weight: 25, starts_on: '2026-09-14', ends_on: '2026-11-27', status: 'open' as const, closed_at: null }
    const plan = {
      id: 9, status: 'draft', competencies: 'Ya escrito por el docente.', standards: null, dba: null, criteria: null, evidences: null, methodology: null, resources: null,
      performance_levels: { Bajo: '', Básico: '', Alto: '', Superior: '' }, units: [], submitted_at: null, reviewed_at: null, reviewer: null, review_comment: null,
      updated_at: '2026-09-20T10:00:00Z', updated_by: 'Docente', events: [],
    }
    const detail = {
      offering: { id: 2, subject: { id: 1, code: 'LEN', name: 'Lengua castellana' }, group: { id: 1, code: '601', name: 'Sexto A', level: 'Sexto' }, teacher: { id: 1, name: 'Docente' }, academic_period_id: 1 },
      assessment_period: corte, assessment_periods: [corte], plan,
      levels: [{ name: 'Bajo', min_score: 1, max_score: 2.9 }, { name: 'Básico', min_score: 3, max_score: 3.9 }, { name: 'Alto', min_score: 4, max_score: 4.5 }, { name: 'Superior', min_score: 4.6, max_score: 5 }],
      activities: [], weight_total: 0, missing: [], can_edit: true, can_review: false, closed: false,
    }
    const draft = {
      competencies: 'Competencia propuesta.', standards: 'Estándar propuesto.', dba: '', criteria: 'Criterio propuesto.', evidences: 'Evidencia propuesta.', methodology: '', resources: '',
      performance_levels: { Bajo: 'Desempeño bajo.', Básico: 'Desempeño básico.', Alto: 'Desempeño alto.', Superior: 'Desempeño superior.' },
      units: [{ title: 'Unidad propuesta', topics: 'Temas', starts_on: '2026-09-14', ends_on: '2026-10-20' }],
    }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'planning.create', 'grades.create', 'ai.use']) })),
      http.get(`${API}/ai/status`, () => HttpResponse.json({ data: status({ simulated: true }) })),
      http.get(`${API}/planning/2/4`, () => HttpResponse.json({ data: detail })),
      http.post(`${API}/ai/lesson-plans/9/draft`, async ({ request }) => {
        body = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { generation_id: 31, draft, context: { previous_plans: 2 } } })
      }),
      http.post(`${API}/ai/generations/:id/decision`, async ({ request }) => {
        decisions.push(((await request.json()) as { decision: string }).decision)
        return HttpResponse.json({ data: { decision: 'accepted' } })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/planeacion/2/4')
    await user.click(await screen.findByRole('button', { name: 'Proponer con IA' }))
    const dialog = await screen.findByRole('dialog')
    await user.type(within(dialog).getByLabelText('Indicaciones (opcional)'), 'Por proyectos')
    await user.click(within(dialog).getByRole('button', { name: 'Generar borrador' }))
    expect(await within(dialog).findByText(/Borrador generado con IA/)).toBeInTheDocument()
    expect(within(dialog).getByText(/Proveedor simulado/)).toBeInTheDocument()
    expect(within(dialog).getByText(/2 planes anteriores/)).toBeInTheDocument()
    expect(body).toEqual({ focus: 'Por proyectos' })
    // Por defecto solo completa lo vacío: conserva lo que ya escribió el docente.
    await user.click(within(dialog).getByRole('button', { name: 'Usar en el formulario' }))
    expect(screen.getByLabelText('Competencias *')).toHaveValue('Ya escrito por el docente.')
    expect(screen.getByLabelText(/Criterios de evaluación/)).toHaveValue('Criterio propuesto.')
    expect(screen.getByLabelText('Nombre de la unidad')).toHaveValue('Unidad propuesta')
    await waitFor(() => expect(decisions).toEqual(['accepted']))
  }, 20000)
})
