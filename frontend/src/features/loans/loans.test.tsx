import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { addDays, slotError } from './logic'
import type { Availability, BookingRow, LoanOptions } from './types'

const TEACHER = authUser(['dashboard.view', 'loans.book'])
const STAFF = authUser(['dashboard.view', 'loans.book', 'loans.manage'])

const options = (manage = false): LoanOptions => ({
  rooms: [{ id: 8, name: 'Sala de sistemas', code: 'SIS1', type: 'Sala de sistemas', capacity: 30, campus: 'Sede Principal', campus_id: 1 }],
  campuses: [{ id: 1, name: 'Sede Principal' }],
  categories: [{ value: 'video_beam', label: 'Video beam' }, { value: 'laptop', label: 'Portátil' }],
  item_statuses: [{ value: 'available', label: 'Disponible' }, { value: 'maintenance', label: 'En mantenimiento' }, { value: 'retired', label: 'Dado de baja' }],
  periods: [{ label: 'Mañana · hora 1', start: '06:30', end: '07:25' }, { label: 'Mañana · hora 2', start: '07:25', end: '08:20' }],
  offerings: [], people: [], today: '2026-10-13', max_days: 60, can: { manage },
})
const item = (id: number, code: string, busy: string | null) => ({ id, code, name: code.startsWith('VB') ? 'Video beam' : 'Portátil', category: code.startsWith('VB') ? 'video_beam' : 'laptop',
  category_label: code.startsWith('VB') ? 'Video beam' : 'Portátil', serial: null, description: null, status: 'available' as const, status_label: 'Disponible', status_note: null, campus: null, busy })
const booking = (over: Partial<BookingRow> = {}): BookingRow => ({
  id: 5, date: '2026-10-13', start: '09:45', end: '10:40', status: 'reserved', status_label: 'Reservada', overdue: false, requester: { id: 2, name: 'Paula Restrepo' }, is_mine: true,
  room: null, items: [{ id: 1, code: 'VB-01', name: 'Video beam', category: 'video_beam' }], offering: null, purpose: null, delivered_at: null, returned_at: null,
  return_condition: null, return_notes: null, cancel_reason: null, can: { cancel: true, deliver: false, receive: false }, ...over,
})

describe('Reservas y préstamos', () => {
  it('valida la franja', () => {
    expect(slotError('2026-10-14', '08:00', '07:00', '2026-10-13', 60)).toMatch(/posterior/)
    expect(slotError('2026-10-18', '08:00', '09:00', '2026-10-13', 60)).toMatch(/domingos/)
    expect(slotError('2026-10-12', '08:00', '09:00', '2026-10-13', 60)).toMatch(/pasó/)
    expect(slotError(addDays('2026-10-13', 61), '08:00', '09:00', '2026-10-13', 60)).toMatch(/anticipación/)
    expect(slotError('2026-10-14', '08:00', '09:00', '2026-10-13', 60)).toBeNull()
  })

  it('el docente ve lo ocupado y reserva lo libre', { timeout: 20000 }, async () => {
    let body: Record<string, unknown> | null = null
    const avail: Availability = { rooms: [{ id: 8, busy: 'Clase de Tecnología con 601 (06:30–07:25)' }], items: [item(1, 'VB-01', 'Reservado por Andrea Morales (06:30–08:20)'), item(2, 'PC-01', null)] }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/loans/options`, () => HttpResponse.json({ data: options() })),
      http.get(`${API}/loans/mine`, () => HttpResponse.json({ data: { upcoming: [booking()], past: [] } })),
      http.get(`${API}/loans/availability`, () => HttpResponse.json({ data: avail })),
      http.post(`${API}/loans/bookings`, async ({ request }) => { body = (await request.json()) as Record<string, unknown>; return HttpResponse.json({ data: booking({ id: 6 }) }, { status: 201 }) }),
    )
    renderRoute('/reservas')
    expect(await screen.findByRole('list', { name: 'Próximas reservas' })).toHaveTextContent('VB-01')
    expect(screen.queryByRole('tab', { name: /Inventario/ })).not.toBeInTheDocument()
    const user = userEvent.setup()
    await user.click(screen.getByRole('button', { name: /hora 1/ }))
    await user.click(screen.getByRole('button', { name: /hora 2/ }))
    const room = await screen.findByRole('button', { name: /Sala de sistemas/ })
    expect(room).toBeDisabled()
    expect(room).toHaveTextContent('Clase de Tecnología')
    expect(screen.getByRole('checkbox', { name: 'VB-01 Video beam' })).toBeDisabled()
    await user.click(screen.getByRole('button', { name: 'Reservar' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Elija una sala o al menos un equipo.')
    await user.click(screen.getByRole('checkbox', { name: 'PC-01 Portátil' }))
    await user.click(screen.getByRole('button', { name: 'Reservar' }))
    await waitFor(() => expect(body).toMatchObject({ start_time: '06:30', end_time: '08:20', item_ids: [2], classroom_id: null }))
  })

  it('administración entrega y recibe con novedad', { timeout: 20000 }, async () => {
    let received: Record<string, unknown> | null = null
    const out = booking({ id: 7, status: 'delivered', status_label: 'Entregada', is_mine: false, overdue: true, items: [{ id: 2, code: 'PC-01', name: 'Portátil', category: 'laptop' }], can: { cancel: false, deliver: false, receive: true } })
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: STAFF })),
      http.get(`${API}/loans/options`, () => HttpResponse.json({ data: options(true) })),
      http.get(`${API}/loans/desk`, () => HttpResponse.json({ data: { to_deliver: [booking({ is_mine: false, can: { cancel: true, deliver: true, receive: false } })], out: [], overdue: [out], returned: [] } })),
      http.post(`${API}/loans/bookings/7/receive`, async ({ request }) => { received = (await request.json()) as Record<string, unknown>; return HttpResponse.json({ data: out }) }),
    )
    renderRoute('/reservas?vista=prestamos')
    const overdue = await screen.findByRole('list', { name: 'Vencidos' })
    expect(within(overdue).getByText('Vencido')).toBeInTheDocument()
    expect(within(screen.getByRole('list', { name: 'Por entregar hoy' })).getByRole('button', { name: 'Entregar' })).toBeInTheDocument()
    const user = userEvent.setup()
    await user.click(within(overdue).getByRole('button', { name: 'Recibir' }))
    await user.click(screen.getByLabelText(/Con novedad/))
    await user.click(screen.getByRole('button', { name: 'Registrar devolución' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Describa la novedad')
    await user.type(screen.getByLabelText('Novedad'), 'Llegó sin cargador')
    await user.click(screen.getByRole('checkbox', { name: /PC-01/ }))
    await user.click(screen.getByRole('button', { name: 'Registrar devolución' }))
    await waitFor(() => expect(received).toEqual({ condition: 'issue', notes: 'Llegó sin cargador', maintenance_item_ids: [2] }))
  })
})
