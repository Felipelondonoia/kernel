import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { LEVEL_RAMP, levelColor, pct, withParam } from './logic'
import type { AlertsResponse, AnalyticsOptions, Commission, Overview, StudentAlert } from './types'

const COORD = authUser(['dashboard.view', 'analytics.view', 'analytics.alerts', 'analytics.followup', 'analytics.configure', 'analytics.reports'], { roles: [{ id: 3, name: 'coordinador', display_name: 'Coordinación' }] })
const TEACHER = authUser(['dashboard.view', 'analytics.view_own', 'analytics.followup'])

const cortes = [
  { id: 3, name: 'Tercer periodo', status: 'closed', starts_on: '2026-06-01', ends_on: '2026-09-11' },
  { id: 4, name: 'Cuarto periodo', status: 'open', starts_on: '2026-09-14', ends_on: '2026-11-27' },
]
const options = (all: boolean): AnalyticsOptions => ({
  academic_periods: [{ id: 1, name: 'Año lectivo 2026', status: 'in_progress' }], academic_period_id: 1,
  assessment_periods: cortes, assessment_period_id: 4,
  levels: [{ id: 1, name: 'Sexto' }, { id: 2, name: 'Séptimo' }],
  groups: [{ id: 1, code: '601', name: 'Sexto A', level_id: 1, homeroom: !all }, { id: 2, code: '701', name: 'Séptimo A', level_id: 2, homeroom: false }],
  scope: { all },
  can: { dashboard: true, alerts: true, followup: true, configure: all, commission: true, dane: all },
  followup_actions: [{ value: 'citacion_acudiente', label: 'Citación al acudiente' }, { value: 'plan_apoyo', label: 'Plan de apoyo académico' }],
})
const stats = { students: 30, average: 3.6, graded: 300, failing: 39, failing_pct: 13, failing_students: 15, failing_students_pct: 50 }
const overview: Overview = {
  scope: { all: true, homeroom_groups: [] }, assessment_period: cortes[1], partial: true,
  kpis: { ...stats, students: 60, attendance_pct: 95.7, absences: 12, classes: 280, cases: { total: 2, type_1: 1, type_2: 1, type_3: 0 }, risk: { red: 4, yellow: 9, green: 47, attended: 2 } },
  levels: [{ name: 'Bajo', count: 39 }, { name: 'Básico', count: 160 }, { name: 'Alto', count: 80 }, { name: 'Superior', count: 21 }],
  trend: [{ id: 3, name: 'Tercer periodo', status: 'closed', average: 3.7, failing_students_pct: 35.2 }, { id: 4, name: 'Cuarto periodo', status: 'open', average: 3.6, failing_students_pct: 50 }],
  by_group: [{ ...stats, id: 1, name: '601', level: 'Sexto', risk_red: 3 }],
  by_subject: [{ ...stats, id: 6, name: 'Física' }],
  by_teacher: [{ ...stats, id: 1, name: 'Andrea Morales', offerings: 5 }],
  critical: [{ ...stats, id: 7, subject: 'Educación artística', group: '601', teacher: 'Diana Cárdenas' }],
  scale: { min_score: 1, max_score: 5, passing_score: 3, decimals: 1 },
}
const alert: StudentAlert = {
  student_id: 118, student: 'Laura Acuña', student_code: '20260118', group_id: 1, group: '601', risk: 'red',
  reasons: [
    { code: 'failing', severity: 'red', text: 'Desempeño Bajo en 4 asignaturas: Ciencias sociales 2,0' },
    { code: 'absence', severity: 'yellow', text: 'Fallas sin excusa: 14,3 % (13 de 91 clases)' },
  ],
  actions: [{ code: 'plan_apoyo', label: 'Acordar un plan de apoyo académico con los docentes' }],
  metrics: { average: 3, previous_average: 2.9, failing: 4, subjects: 10, absence_pct: 14.3, absent: 13, classes: 91, cases: 0, missing: 0 },
  followups: { count: 0, last: null },
}
const alerts: AlertsResponse = {
  assessment_period: cortes[1], partial: true, counts: { red: 1, yellow: 0, green: 29, attended: 0 }, students: [alert], can_followup: true,
  rules: { red_failing_subjects: 3, yellow_failing_subjects: 1, red_absence_pct: 20, yellow_absence_pct: 10, yellow_score_drop: 0.5, yellow_missing_work: 2, red_coexistence_type: 3, yellow_coexistence_type: 2, fail_year_subjects: 3 },
}

describe('analítica', () => {
  it('formatea porcentajes, arma filtros y escoge pasos de la rampa ordinal', () => {
    expect(pct(14.3)).toBe('14,3 %')
    expect(pct(null)).toBe('—')
    expect(withParam(new URLSearchParams('a=1&b=2'), 'a', '').toString()).toBe('b=2')
    expect(levelColor(0, 4)).toBe(LEVEL_RAMP[0])
    expect(levelColor(3, 4)).toBe(LEVEL_RAMP[3])
  })

  it('coordinación ve el tablero del colegio con semáforo y mortalidad por grupo', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: COORD })),
      http.get(`${API}/analytics/options`, () => HttpResponse.json({ data: options(true) })),
      http.get(`${API}/analytics/overview`, () => HttpResponse.json({ data: overview })),
    )
    renderRoute('/analitica')
    expect(await screen.findByText('Estudiantes con alguna asignatura en Bajo')).toBeInTheDocument()
    expect(screen.getByRole('tab', { name: /Reporte DANE/ })).toBeInTheDocument()
    expect(screen.getByText(/Cuarto periodo sigue abierto/)).toBeInTheDocument()
    const risk = screen.getByText('Semáforo de riesgo').closest('[data-slot="card"]') as HTMLElement
    expect(within(risk).getByRole('link', { name: /4 Riesgo alto/ })).toHaveAttribute('href', expect.stringContaining('riesgo=red'))
    expect(screen.getByRole('meter', { name: '601: 50 % en Bajo' })).toBeInTheDocument()
    expect(screen.getByText('Por docente')).toBeInTheDocument()
  })

  it('el docente registra un seguimiento sobre una alerta con sus causas', async () => {
    let sent: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/analytics/options`, () => HttpResponse.json({ data: options(false) })),
      http.get(`${API}/analytics/alerts`, () => HttpResponse.json({ data: alerts })),
      http.post(`${API}/analytics/students/118/followups`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { id: 1 } }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/analitica?vista=alertas')
    expect(await screen.findByText(/Desempeño Bajo en 4 asignaturas/)).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: /Reporte DANE/ })).not.toBeInTheDocument()
    expect(screen.getByText(/Sugerido: Acordar un plan de apoyo/)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Registrar seguimiento' }))
    const dialog = await screen.findByRole('dialog')
    await user.type(within(dialog).getByLabelText('Qué se hizo o se acordó'), 'corto')
    await user.click(within(dialog).getByRole('button', { name: 'Guardar seguimiento' }))
    expect(within(dialog).getByRole('alert')).toHaveTextContent('mínimo 10 caracteres')
    await user.type(within(dialog).getByLabelText('Qué se hizo o se acordó'), ': se acordó un plan de estudio en casa.')
    await user.click(within(dialog).getByRole('button', { name: 'Guardar seguimiento' }))
    await waitFor(() => expect(sent).toBeDefined())
    expect(sent).toMatchObject({ action: 'plan_apoyo', assessment_period_id: 4 })
    expect(String(sent!.notes)).toContain('plan de estudio')
  })

  it('el consolidado de comisión marca las notas en Bajo y el estado de promoción', async () => {
    const commission: Commission = {
      group: { id: 1, code: '601', name: 'Sexto A', level: 'Sexto', homeroom_teacher: 'Andrea Morales' }, academic_period: { id: 1, name: 'Año lectivo 2026' },
      assessment_period: null, final: true, projection: true, partial_view: false, rule: { fail_year_subjects: 3, passing_score: 3 },
      subjects: [{ offering_id: 4, name: 'Matemáticas', teacher: 'Luis' }, { offering_id: 5, name: 'Lengua', teacher: 'Ana' }],
      students: [
        { student_id: 1, student: 'Arreola Pedro', code: 'E1', scores: { 4: 4.6, 5: 4.4 }, average: 4.5, failing: 0, status: 'promoted', status_label: 'Promovido', rank: 1 },
        { student_id: 2, student: 'Banda Laia', code: 'E2', scores: { 4: 2.4, 5: 3.1 }, average: 2.8, failing: 1, status: 'pending', status_label: 'Pendiente de nivelación', rank: 2 },
      ],
      by_subject: [{ offering_id: 4, average: 3.5, failing: 1 }, { offering_id: 5, average: 3.8, failing: 0 }],
      summary: { students: 2, with_failing: 1, promoted: 1, pending: 1, not_promoted: 0 }, scale: { passing_score: 3, decimals: 1 },
    }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: COORD })),
      http.get(`${API}/analytics/options`, () => HttpResponse.json({ data: options(true) })),
      http.get(`${API}/analytics/commission`, () => HttpResponse.json({ data: commission })),
    )
    renderRoute('/analitica?vista=comision&grupo=1')
    const row = (await screen.findByText('Banda Laia')).closest('tr') as HTMLElement
    expect(within(row).getByText('2,4')).toHaveClass('text-destructive')
    expect(within(row).getByText('Pendiente de nivelación')).toBeInTheDocument()
    expect(screen.getByText(/Proyección: hay cortes abiertos/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Excel/ })).toBeInTheDocument()
  })
})
