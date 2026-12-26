import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import type { AnnouncementItem, CommunicationOptions, Thread, WeeklySummary } from './types'

const FAMILY = authUser(['dashboard.view', 'portal.view', 'students.view_own', 'messages.send', 'announcements.view'], {
  roles: [{ id: 8, name: 'acudiente', display_name: 'Acudiente' }],
})
const TEACHER = ['dashboard.view', 'messages.send', 'announcements.view', 'announcements.create_own']

const options = (over: Partial<CommunicationOptions['permissions']> = {}): CommunicationOptions => ({
  targets: [{ value: 'guardians', label: 'Acudientes' }, { value: 'students', label: 'Estudiantes' }],
  levels: [],
  groups: [{ id: 6, code: '601', name: 'Sexto A', level_id: 1 }, { id: 7, code: '701', name: 'Séptimo A', level_id: 2 }],
  event_types: [{ value: 'salida', label: 'Salida pedagógica' }],
  permissions: { publish: true, publish_all: false, manage_all: false, message: true, contact_any: false, is_family: false, ...over },
})

const thread = (over: Partial<Thread> = {}): Thread => ({
  id: 3,
  side: 'family',
  student: { id: 1, name: 'Paola Benavídez', group: '601' },
  other: { id: 6, name: 'Paula Restrepo' },
  staff_hours: { text: 'Lunes a viernes, 12:00 a 14:00', within: false, away_message: 'Respondo en mi horario.' },
  can_send: true,
  messages: [
    { id: 1, body: '¿Puede repasar fracciones?', mine: true, at: '2026-11-18T00:42:00Z', read: true },
    { id: 2, body: 'Claro que sí.', mine: false, at: '2026-11-18T17:15:00Z', read: false },
  ],
  ...over,
})

describe('comunicar', () => {
  it('la campana muestra los avisos sin leer y abre el aviso', async () => {
    let read = 0
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: FAMILY })),
      http.get(`${API}/dashboard/summary`, () => HttpResponse.json({ data: { filters: { from: '2026-11-01', to: '2026-11-30' }, generated_at: new Date().toISOString(), widgets: [] } })),
      http.get(`${API}/communication/counters`, () => HttpResponse.json({ data: { notifications: 2, messages: 1, announcements: 0 } })),
      http.get(`${API}/notifications`, () => HttpResponse.json({
        data: [{ id: 9, type: 'absence', type_label: 'Inasistencia', title: 'Paola no asistió a 2 clases el lunes 23 de noviembre', body: 'Matemáticas, Inglés.', url: '/avisos', read: false, at: new Date().toISOString() }],
        meta: { current_page: 1, last_page: 1, per_page: 8, total: 1, from: 1, to: 1 },
      })),
      http.post(`${API}/notifications/9/read`, () => { read++; return HttpResponse.json({ message: 'ok' }) }),
    )
    const user = userEvent.setup()
    renderRoute('/dashboard')
    const link = await screen.findByRole('link', { name: /Mensajes/ })
    await waitFor(() => expect(link).toHaveTextContent('Mensajes1'))
    await user.click(await screen.findByRole('button', { name: 'Avisos: 2 sin leer' }))
    await user.click(await screen.findByRole('button', { name: /Paola no asistió a 2 clases/ }))
    await waitFor(() => expect(read).toBe(1))
    expect(await screen.findByRole('heading', { name: 'Avisos' })).toBeInTheDocument()
  })

  it('la familia escribe al docente de su hija y ve el horario de atención', async () => {
    let sent: Record<string, unknown> | undefined
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: FAMILY })),
      http.get(`${API}/messages/conversations`, () => HttpResponse.json({ data: [] })),
      http.get(`${API}/students`, () => HttpResponse.json({ data: [{ id: 1, full_name: 'Paola Benavídez', enrollment: { group: { code: '601' } } }], meta: {} })),
      http.get(`${API}/messages/contacts`, () => HttpResponse.json({ data: { side: 'family', contacts: [
        { user_id: 6, name: 'Paula Restrepo', kind: 'teacher', detail: 'Matemáticas', office_hours: 'Lunes a viernes, 12:00 a 14:00' },
        { user_id: 4, name: 'Coordinación Académica', kind: 'institutional', detail: 'Coordinación', office_hours: null },
      ] } })),
      http.post(`${API}/messages/conversations`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { id: 3 }, message: 'Mensaje enviado.' }, { status: 201 })
      }),
      http.get(`${API}/messages/conversations/3`, () => HttpResponse.json({ data: thread() })),
    )
    const user = userEvent.setup()
    renderRoute('/mensajes')
    await user.click(await screen.findByRole('button', { name: 'Nuevo mensaje' }))
    const dialog = await screen.findByRole('dialog')
    expect(await within(dialog).findByText('Atiende: Lunes a viernes, 12:00 a 14:00')).toBeInTheDocument()
    await user.click(within(dialog).getByRole('radio', { name: /Paula Restrepo/ }))
    await user.type(within(dialog).getByLabelText('Mensaje'), '¿Puede repasar fracciones?')
    await user.click(within(dialog).getByRole('button', { name: 'Enviar' }))
    await waitFor(() => expect(sent).toEqual({ student_id: 1, recipient_id: 6, body: '¿Puede repasar fracciones?' }))
    // Se abre la conversación con el aviso de horario y la confirmación de lectura.
    expect(await screen.findByText(/Fuera del horario de atención/)).toBeInTheDocument()
    expect(screen.getByText('Leído')).toBeInTheDocument()
  })

  it('Enter envía el mensaje en la conversación', async () => {
    let body: unknown
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER) })),
      http.get(`${API}/messages/conversations`, () => HttpResponse.json({ data: [] })),
      http.get(`${API}/messages/conversations/3`, () => HttpResponse.json({ data: thread({ side: 'staff', other: { id: 8, name: 'Acudiente Demo' } }) })),
      http.post(`${API}/messages/conversations/3/messages`, async ({ request }) => {
        body = await request.json()
        return HttpResponse.json({ data: { id: 5, body: 'Con gusto.', mine: true, at: new Date().toISOString(), read: false } }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/mensajes?c=3')
    expect(await screen.findByText('Claro que sí.')).toBeInTheDocument()
    expect(screen.queryByText(/Fuera del horario/)).not.toBeInTheDocument()
    await user.type(screen.getByLabelText('Escriba un mensaje'), 'Con gusto.{Enter}')
    await waitFor(() => expect(body).toEqual({ body: 'Con gusto.' }))
    expect(await screen.findByText('Con gusto.')).toBeInTheDocument()
  })

  it('el docente publica una circular solo para sus grupos', async () => {
    let posted: Record<string, unknown> | undefined
    const created: AnnouncementItem = { id: 4, title: 'Salida', excerpt: '', body: 'Autorice.', author: 'Paula Restrepo', published_at: new Date().toISOString(),
      audience: 'Acudientes · 701', audience_raw: null, requires_ack: true, status: 'published', withdrawn_at: null, withdraw_reason: null, receipt: null,
      stats: { recipients: 27, read: 0, acknowledged: 0 }, can_manage: true }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(TEACHER) })),
      http.get(`${API}/communication/options`, () => HttpResponse.json({ data: options() })),
      http.post(`${API}/announcements`, async ({ request }) => {
        posted = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: created, message: 'Circular publicada para 27 destinatarios.' }, { status: 201 })
      }),
      http.get(`${API}/announcements/4`, () => HttpResponse.json({ data: created })),
      http.get(`${API}/announcements/4/recipients`, () => HttpResponse.json({ data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0, from: null, to: null } })),
    )
    const user = userEvent.setup()
    renderRoute('/circulares/nueva')
    expect(await screen.findByText(/grupos donde dicta clase o es director/)).toBeInTheDocument()
    expect(screen.queryByRole('radiogroup', { name: 'Alcance' })).not.toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: '701' }))
    await user.type(screen.getByLabelText('Título'), 'Salida')
    await user.type(screen.getByLabelText('Contenido'), 'Autorice.')
    await user.click(screen.getByRole('switch', { name: 'Pedir confirmación de lectura' }))
    await user.click(screen.getByRole('button', { name: 'Publicar' }))
    await waitFor(() => expect(posted).toEqual({ title: 'Salida', body: 'Autorice.', requires_ack: true, audience: { targets: ['guardians'], level_ids: [], group_ids: [7] } }))
    expect(await screen.findByText('Lectura')).toBeInTheDocument()
    expect(screen.getByText('27')).toBeInTheDocument()
  })

  it('la familia confirma la lectura de una circular', async () => {
    let acked = false
    const a: AnnouncementItem = { id: 1, title: 'Ceremonia de clausura', excerpt: '', body: 'Les invitamos.', author: 'Rectoría', published_at: '2026-11-03T12:30:00Z',
      audience: 'Acudientes · toda la institución', audience_raw: null, requires_ack: true, status: 'published', withdrawn_at: null, withdraw_reason: null,
      receipt: { read_at: '2026-11-03T13:00:00Z', acknowledged_at: null }, stats: null, can_manage: false }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: FAMILY })),
      http.get(`${API}/announcements/1`, () => HttpResponse.json({ data: acked ? { ...a, receipt: { ...a.receipt, acknowledged_at: '2026-11-03T13:05:00Z' } } : a })),
      http.post(`${API}/announcements/1/acknowledge`, () => { acked = true; return HttpResponse.json({ message: 'Confirmó que leyó la circular.' }) }),
    )
    const user = userEvent.setup()
    renderRoute('/circulares/1')
    await user.click(await screen.findByRole('button', { name: 'Confirmo que la leí' }))
    expect(await screen.findByText(/Confirmó la lectura el/)).toBeInTheDocument()
    expect(screen.queryByText('Lectura')).not.toBeInTheDocument()
  })

  it('el resumen semanal reúne asistencia, tareas, notas y fechas', async () => {
    const s: WeeklySummary = {
      student: { id: 1, name: 'Paola Benavídez', first_name: 'Paola', group: '601' },
      week: { start: '2026-11-23', end: '2026-11-29', previous: '2026-11-16', next: null, is_current: false },
      attendance: { classes: 10, present: 8, absent: 1, late: 1, excused: 0, rate: 90, incidents: [{ date: '2026-11-25', subject: 'Matemáticas', status: 'absent', label: 'Ausente' }] },
      notes: { positive: 1, negative: 0, items: [{ date: '2026-11-24', subject: 'Inglés', label: 'Buena participación', tone: 'positive' }] },
      homework: [{ subject: 'Matemáticas', text: 'Taller de fracciones', assigned_on: '2026-11-23', due_on: '2026-11-26' }],
      grades: { published: [], current: { name: 'Cuarto periodo', ends_on: '2026-11-27' } },
      citations: [],
      events: [],
      unread_announcements: [{ id: 5, title: 'Proceso de matrícula 2027' }],
    }
    let week: string | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: FAMILY })),
      http.get(`${API}/students`, () => HttpResponse.json({ data: [{ id: 1, full_name: 'Paola Benavídez', enrollment: { group: { code: '601' } } }], meta: {} })),
      http.get(`${API}/students/1/weekly-summary`, ({ request }) => {
        week = new URL(request.url).searchParams.get('week')
        return HttpResponse.json({ data: s })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/resumen-semanal')
    expect(await screen.findByText('90 %')).toBeInTheDocument()
    expect(screen.getByText('Taller de fracciones')).toBeInTheDocument()
    expect(screen.getByText('Buena participación')).toBeInTheDocument()
    expect(screen.getByText(/se publican al cierre del corte/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Proceso de matrícula 2027' })).toHaveAttribute('href', '/circulares/5')
    expect(screen.getByRole('button', { name: 'Semana siguiente' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'Semana anterior' }))
    await waitFor(() => expect(week).toBe('2026-11-16'))
  })
})
