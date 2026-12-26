import { afterEach, describe, expect, it } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { longDate, shiftDate } from './labels'
import { outbox } from './offline'
import type { ClassSessionDetail, MyDay, SessionStudent } from './types'
import { parsePhrase } from './voice'

const TEACHER = ['dashboard.view', 'attendance.create', 'attendance.view_own', 'followups.create', 'grades.create']

const st = (id: number, name: string, short: string): SessionStudent => ({
  sse_id: 100 + id, student: { id, code: `2026000${id}`, name, short_name: short }, status: 'present', recorded: false, note: null, withdrawn: false, notes: [],
})

const roster = [st(1, 'Ríos Gómez, Valentina', 'Valentina Ríos'), st(2, 'Pérez Luna, Samuel', 'Samuel Pérez'), st(3, 'Ríos Mora, Tomás', 'Tomás Ríos')]

const session = (over: Partial<ClassSessionDetail> = {}): ClassSessionDetail => ({
  id: 9, date: '2026-11-23', start_time: '07:00', end_time: '07:55', classroom: { code: 'A1', name: 'Aula A1' },
  offering: { id: 4, subject: { id: 1, code: 'MAT', name: 'Matemáticas' }, group: { id: 7, code: '601', name: 'Sexto A', level: 'Sexto' }, teacher: 'Docente Demo' },
  corte: { id: 4, name: 'Cuarto periodo', status: 'open' }, attendance_taken_at: null, topic: null, diary: null, homework: null, homework_due_on: null, assessment: null,
  students: roster,
  note_types: [{ value: 'sin_tarea', label: 'No trajo la tarea', tone: 'negative' }, { value: 'participacion', label: 'Buena participación', tone: 'positive' }, { value: 'otra', label: 'Otra novedad', tone: 'neutral' }],
  can_record: true, blocked_reason: null, can_correct: false, can_create_assessment: true, assessment_weight_available: 0,
  ...over,
})

afterEach(() => {
  outbox.clear()
  localStorage.clear()
})

describe('frases de novedades', () => {
  it('reconoce estudiante, estado y novedades', () => {
    const p = parsePhrase('Valentina llegó tarde y sin tarea', roster)
    expect(p.student?.student.id).toBe(1)
    expect(p.status).toBe('late')
    expect(p.noteTypes).toEqual(['sin_tarea'])
    expect(parsePhrase('samuel no vino', roster)).toMatchObject({ status: 'absent', student: { sse_id: 102 } })
    expect(parsePhrase('Tomás participó muy bien', roster).noteTypes).toEqual(['participacion'])
  })

  it('pide aclarar cuando el nombre coincide con varios', () => {
    const p = parsePhrase('Ríos llegó tarde', roster)
    expect(p.student).toBeNull()
    expect(p.candidates.map((c) => c.student.id)).toEqual([1, 3])
    expect(parsePhrase('Valentina Ríos llegó tarde', roster).student?.student.id).toBe(1)
  })

  it('fechas sin depender de la zona horaria', () => {
    expect(longDate('2026-11-23')).toBe('lunes 23 de noviembre')
    expect(shiftDate('2026-11-30', 1)).toBe('2026-12-01')
  })
})

describe('mis clases', () => {
  it('«Mi día» sin clases ofrece ir al último día con clases', async () => {
    const day: MyDay = { date: '2026-12-26', today: '2026-12-26', is_today: true, teacher: { id: 1, name: 'Docente' }, classes: [], previous_class_date: '2026-11-27', next_class_date: null, pending: [] }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER, { teacher_id: 1 }) })),
      http.get(`${API}/my-day`, () => HttpResponse.json({ data: day })),
    )
    renderRoute('/mis-clases')
    expect(await screen.findByText('Hoy no tiene clases programadas')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Ir al viernes 27 de noviembre' })).toBeInTheDocument()
  })

  it('toma asistencia con un toque: todos presentes salvo los marcados', async () => {
    let sent: { records: { sse_id: number; status: string }[] } | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER, { teacher_id: 1 }) })),
      http.get(`${API}/class-sessions/9`, () => HttpResponse.json({ data: session() })),
      http.put(`${API}/class-sessions/9/attendance`, async ({ request }) => {
        sent = (await request.json()) as typeof sent
        return HttpResponse.json({ data: { changed: 0, first_time: true, summary: {} }, message: 'Asistencia registrada.' })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/mis-clases/clase/9')
    const samuel = await screen.findByRole('button', { name: 'Pérez Luna, Samuel: Presente' })
    await user.click(samuel)
    expect(screen.getByRole('button', { name: 'Pérez Luna, Samuel: Ausente' })).toBeInTheDocument()
    expect(screen.getByText('Ausente: 1')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /Guardar asistencia/ }))
    await waitFor(() => expect(sent).toBeDefined())
    expect(sent!.records).toEqual([
      { sse_id: 101, status: 'present' },
      { sse_id: 102, status: 'absent' },
      { sse_id: 103, status: 'present' },
    ])
  })

  it('sin conexión guarda la asistencia en el dispositivo', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER, { teacher_id: 1 }) })),
      http.get(`${API}/class-sessions/9`, () => HttpResponse.json({ data: session() })),
      http.put(`${API}/class-sessions/9/attendance`, () => HttpResponse.error()),
    )
    const user = userEvent.setup()
    renderRoute('/mis-clases/clase/9')
    await user.click(await screen.findByRole('button', { name: 'Ríos Gómez, Valentina: Presente' }))
    await user.click(screen.getByRole('button', { name: /Guardar asistencia/ }))
    expect(await screen.findByText(/la asistencia quedó guardada en este dispositivo/)).toBeInTheDocument()
    const queued = outbox.items().filter((i) => i.kind === 'attendance')
    expect(queued).toHaveLength(1)
    expect(queued[0].kind === 'attendance' && queued[0].body.records.find((r) => r.sse_id === 101)?.status).toBe('absent')
    expect(screen.getByText(/Hay 1 registro guardado en este dispositivo/)).toBeInTheDocument()
  })

  it('la frase marca la llegada tarde y envía la novedad', async () => {
    const notes: unknown[] = []
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER, { teacher_id: 1 }) })),
      http.get(`${API}/class-sessions/9`, () => HttpResponse.json({ data: session() })),
      http.post(`${API}/class-sessions/9/notes`, async ({ request }) => {
        notes.push(await request.json())
        return HttpResponse.json({ data: { id: 1, type: 'sin_tarea', label: 'No trajo la tarea', tone: 'negative', description: null, in_observer: false, author: 'Docente', created_at: '', can_delete: true } }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/mis-clases/clase/9')
    await user.type(await screen.findByRole('textbox', { name: 'Novedad rápida' }), 'Valentina llegó tarde y sin tarea')
    await user.click(screen.getByRole('button', { name: 'Aplicar' }))
    expect(await screen.findByRole('button', { name: 'Ríos Gómez, Valentina: Tarde' })).toBeInTheDocument()
    await waitFor(() => expect(notes).toHaveLength(1))
    expect(notes[0]).toMatchObject({ student_id: 1, type: 'sin_tarea' })
  })

  it('en un corte cerrado el docente solo consulta', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER, { teacher_id: 1 }) })),
      http.get(`${API}/class-sessions/9`, () => HttpResponse.json({ data: session({ can_record: false, blocked_reason: 'El Tercer periodo está cerrado.', corte: { id: 3, name: 'Tercer periodo', status: 'closed' } }) })),
    )
    renderRoute('/mis-clases/clase/9')
    expect(await screen.findByText(/El Tercer periodo está cerrado/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Ríos Gómez, Valentina: Presente' })).toBeDisabled()
    expect(screen.queryByRole('button', { name: /Guardar asistencia/ })).not.toBeInTheDocument()
    expect(screen.queryByRole('textbox', { name: 'Novedad rápida' })).not.toBeInTheDocument()
  })
})
