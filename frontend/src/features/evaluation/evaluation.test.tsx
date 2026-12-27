import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { rubricScore } from './logic'
import type { ActivityHeader, Attempt, RecoveriesOverview, Rubric, RubricSheet, StudentActivityDetail } from './types'

const TEACHER = authUser(['dashboard.view', 'grades.create', 'evaluation.manage'])
const COORD = authUser(['dashboard.view', 'grades.view', 'grades.close', 'evaluation.view', 'evaluation.homologate'], { roles: [{ id: 3, name: 'coordinador', display_name: 'Coordinación' }] })
const STUDENT = authUser(['dashboard.view', 'evaluation.submit'], { roles: [{ id: 8, name: 'estudiante', display_name: 'Estudiante' }] })

const scale = {
  name: 'Escala 1 a 5', min_score: 1, max_score: 5, passing_score: 3, decimals: 1, rounding_mode: 'half_up' as const,
  levels: [
    { name: 'Bajo', min_score: 1, max_score: 2.9 },
    { name: 'Básico', min_score: 3, max_score: 3.9 },
    { name: 'Alto', min_score: 4, max_score: 4.5 },
    { name: 'Superior', min_score: 4.6, max_score: 5 },
  ],
}
const corte = { id: 4, name: 'Cuarto periodo', sequence: 4, weight: 25, starts_on: '2026-09-14', ends_on: '2026-11-27', status: 'open' as const, closed_at: null }
const closedCorte = { ...corte, id: 3, name: 'Tercer periodo', sequence: 3, status: 'closed' as const }
const offering = { id: 2, subject: { id: 1, code: 'LEN', name: 'Lengua castellana' }, group: { id: 1, code: '601', name: 'Sexto A', level: 'Sexto' }, teacher: { id: 1, name: 'Paula Restrepo' } }
const rubric: Rubric = {
  id: 5, title: 'Exposición', description: null, updated_at: null,
  levels: [{ name: 'Bajo', score: 2 }, { name: 'Básico', score: 3.5 }, { name: 'Alto', score: 4.3 }, { name: 'Superior', score: 5 }],
  criteria: [
    { id: 11, title: 'Dominio del tema', weight: 2, descriptors: ['a', 'b', 'c', 'd'] },
    { id: 12, title: 'Claridad', weight: 1, descriptors: ['a', 'b', 'c', 'd'] },
  ],
}

describe('evaluación', () => {
  it('la nota de la rúbrica es el promedio ponderado de los niveles', () => {
    expect(rubricScore(rubric, { 11: 3, 12: 1 }, scale)).toBe(4.5)
    expect(rubricScore(rubric, { 11: 3 }, scale)).toBeNull()
  })

  it('el docente califica con la rúbrica tocando un nivel por criterio', async () => {
    const header: ActivityHeader = {
      assessment: { id: 30, title: 'Exposición oral', description: null, category: 'oral', weight: 20, due_date: null, accepts_submissions: false, has_rubric: true, quiz: null },
      offering: { ...offering, academic_period_id: 1 } as ActivityHeader['offering'], assessment_period: corte, scale, can_manage: true, closed: false,
    }
    const sheet: RubricSheet = { rubric, default_levels: rubric.levels, scored: false, students: [{ sse_id: 7, name: 'Ana Gómez', levels: {}, score: null }, { sse_id: 8, name: 'Luis Díaz', levels: {}, score: null }] }
    let sent: unknown
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/evaluation/assessments/30`, () => HttpResponse.json({ data: header })),
      http.get(`${API}/evaluation/assessments/30/rubric`, () => HttpResponse.json({ data: sheet })),
      http.get(`${API}/evaluation/rubrics`, () => HttpResponse.json({ data: [], meta: { default_levels: rubric.levels } })),
      http.put(`${API}/evaluation/assessments/30/rubric/scores/7`, async ({ request }) => {
        sent = await request.json()
        return HttpResponse.json({ data: { sse_id: 7, score: 4.5 } })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/calificaciones/2/actividad/30')
    await user.click(await screen.findByRole('button', { name: 'Calificar a Ana Gómez' }))
    const dialog = await screen.findByRole('dialog')
    await user.click(within(dialog).getByRole('button', { name: 'Dominio del tema: Superior' }))
    expect(within(dialog).getByText(/falta elegir/)).toBeInTheDocument()
    await user.click(within(dialog).getByRole('button', { name: 'Claridad: Básico' }))
    expect(within(dialog).getByText('4,5')).toBeInTheDocument()
    await user.click(within(dialog).getByRole('button', { name: /Guardar y siguiente/ }))
    await waitFor(() => expect(sent).toEqual({ levels: { 11: 3, 12: 1 } }))
    expect(await screen.findByRole('heading', { name: 'Luis Díaz' })).toBeInTheDocument()
  })

  it('el estudiante presenta la prueba, la envía y ve su resultado', async () => {
    const quiz = { id: 1, instructions: 'Lea con calma.', time_limit_minutes: 30, opens_at: null, closes_at: null, shuffle_questions: true, shuffle_options: true, show_results: true, published_at: '2026-11-01T00:00:00Z', questions_count: 2, total_points: 2, questions: null }
    const base = { id: 40, title: 'Evaluación de periodo', description: null, subject: 'Lengua castellana', teacher: 'Paula Restrepo', assessment_period: 'Cuarto periodo', closed: false, due_date: null, weight: 25 }
    const attempt: Attempt = {
      id: 3, status: 'in_progress', started_at: '2026-11-20T15:00:00Z', deadline_at: '2026-11-20T15:30:00Z', submitted_at: null, server_now: '2026-11-20T15:00:05Z', score: null, answered: 0,
      questions: [
        { id: 1, type: 'single', prompt: '¿Qué es un sustantivo?', points: 1, answer: null, options: [{ key: 1, text: 'Una acción' }, { key: 0, text: 'Un nombre' }] },
        { id: 2, type: 'true_false', prompt: 'La tilde es opcional.', points: 1, answer: null, options: null },
      ],
    }
    let detail: StudentActivityDetail = { ...base, kind: 'quiz', quiz, state: 'available', attempt: null }
    let answers: unknown
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: STUDENT })),
      http.get(`${API}/my-activities/40`, () => HttpResponse.json({ data: detail })),
      http.post(`${API}/my-activities/40/quiz/start`, () => {
        detail = { ...base, kind: 'quiz', quiz, state: 'in_progress', attempt }
        return HttpResponse.json({ data: detail })
      }),
      http.put(`${API}/my-activities/40/quiz`, async ({ request }) => {
        const body = (await request.json()) as { answers: unknown; submit: boolean }
        answers = body.answers
        detail = {
          ...base, kind: 'quiz', quiz, state: 'submitted',
          attempt: { ...attempt, status: 'submitted', submitted_at: '2026-11-20T15:10:00Z', score: 3, answered: 2, questions: attempt.questions.map((q) => ({ ...q, answer: q.id === 1 ? 0 : true, earned: q.id === 1 ? 1 : 0, correct: q.id === 1 ? 0 : false })) },
        }
        return HttpResponse.json({ data: detail })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/mis-actividades/40')
    await user.click(await screen.findByRole('button', { name: 'Iniciar prueba' }))
    expect(await screen.findByRole('timer')).toHaveAccessibleName(/Tiempo restante 29:5/)
    await user.click(screen.getByRole('radio', { name: 'Un nombre' }))
    await user.click(screen.getByRole('radio', { name: 'Verdadero' }))
    expect(screen.getByText('2 de 2 respondidas')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /Enviar prueba/ }))
    await user.click(await screen.findByRole('button', { name: 'Enviar' }))
    await waitFor(() => expect(answers).toEqual({ 1: 0, 2: true }))
    expect(await screen.findByText('Prueba enviada')).toBeInTheDocument()
    expect(screen.getByText('3,0')).toBeInTheDocument()
    expect(screen.getByLabelText('Incorrecta')).toBeInTheDocument()
  })

  it('coordinación califica una recuperación y ve la nota con el tope institucional', async () => {
    const overview: RecoveriesOverview = {
      assessment_periods: [closedCorte, corte], assessment_period_id: 3, rule: { passing_score: 3, recovery_cap: 3.5, min_score: 1, max_score: 5 }, can_configure: true, all: true, scale,
      counts: { eligible: 0, pending: 1, graded: 0, passed: 0 },
      rows: [{
        sse_id: 7, offering_id: 2, student_id: 70, student: 'Ana Gómez', original_score: 2.4, level: 'Bajo', subject: 'Lengua castellana', group: '601', teacher: 'Paula Restrepo', can_edit: true,
        recovery: { id: 9, activity: 'Taller de comprensión lectora', due_date: '2026-12-01', status: 'pending', original_score: 2.4, score: null, result_score: null, passed: false, graded_by: null, graded_at: null },
      }],
    }
    let graded: unknown
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: COORD })),
      http.get(`${API}/recoveries`, () => HttpResponse.json({ data: overview })),
      http.post(`${API}/recoveries/9/grade`, async ({ request }) => {
        graded = await request.json()
        return HttpResponse.json({ data: {} })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/evaluacion?vista=recuperaciones')
    expect(await screen.findByText(/con tope de 3,5/)).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: /Mis rúbricas/ })).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Calificar recuperación de Ana Gómez' }))
    const dialog = await screen.findByRole('dialog')
    await user.type(within(dialog).getByLabelText('Nota de la recuperación'), '4.8')
    expect(within(dialog).getByText(/tope institucional 3,5/)).toBeInTheDocument()
    await user.click(within(dialog).getByRole('button', { name: /Guardar nota/ }))
    await waitFor(() => expect(graded).toEqual({ score: 4.8 }))
  })
})
