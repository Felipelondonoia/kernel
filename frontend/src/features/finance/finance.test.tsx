import { describe, expect, it } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { money, parseMoney, sumBalance } from './logic'
import type { ChargeRow, Statement } from './types'

const GUARDIAN = authUser(['dashboard.view', 'finance.view_own'])
const TREASURER = authUser(['dashboard.view', 'finance.view', 'finance.collect', 'finance.void', 'finance.manage', 'finance.reports'])

const charge = (over: Partial<ChargeRow>): ChargeRow => ({
  id: 1, academic_period_id: 1, description: 'Pensión febrero 2026', concept: 'Pensión', kind: 'tuition', due_on: '2026-02-05', amount: 420000, discount: 0, late_fee: 0,
  total: 420000, paid: 420000, balance: 0, status: 'paid', status_label: 'Pagado', overdue: false, in_plan: false, ...over,
})

const statement = (over: Partial<Statement> = {}): Statement => ({
  student: { id: 7, name: 'Ana Prueba', code: '20260007', group: '601' }, reference: '20260007',
  bank: { name: 'Banco Demostración', account: '000-1', type: 'Corriente', instructions: 'Use el código como referencia.' },
  totals: { balance: 431340, overdue: 431340, late_fees: 11340, paid_year: 3780000 }, next_due: null,
  charges: [charge({}), charge({ id: 2, description: 'Pensión noviembre 2026', due_on: '2026-11-05', late_fee: 11340, total: 431340, paid: 0, balance: 431340, status: 'pending', status_label: 'Pendiente', overdue: true })],
  payments: [{ id: 3, number: 'RC-2026-000010', paid_on: '2026-02-04', amount: 420000, method: 'transfer', method_label: 'Transferencia', bank_reference: null, status: 'valid', void_reason: null, received_by: null, applied_to: [{ description: 'Pensión febrero 2026', amount: 420000 }] }],
  plans: [], clearance: null, can_clear: false, periods: [{ id: 1, name: 'Año lectivo 2026' }], current_period_id: 1, ...over,
})

describe('Finanzas y cartera', () => {
  it('formatea pesos y suma saldos de cuotas elegidas', () => {
    expect(money(1250000)).toMatch(/1\.250\.000/)
    expect(parseMoney('$ 1.250.000')).toBe(1250000)
    expect(parseMoney('')).toBe(0)
    expect(sumBalance(statement().charges, [1, 2])).toBe(431340)
  })

  it('la familia ve el saldo vencido, la referencia y cómo pagar', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: GUARDIAN })),
      http.get(`${API}/finance/family`, () => HttpResponse.json({ data: { children: [statement()] } })),
    )
    renderRoute('/estado-de-cuenta')
    expect(await screen.findByText('Ana Prueba')).toBeInTheDocument()
    expect(screen.getByText('Saldo vencido', { selector: 'span' })).toBeInTheDocument()
    expect(screen.getByText(/Banco Demostración/)).toBeInTheDocument()
    expect(screen.getByText(/Use el código como referencia/)).toBeInTheDocument()
    expect(screen.getByText(/Incluye .*11\.340 de recargo/)).toBeInTheDocument()
    expect(screen.getByText('Vencida')).toBeInTheDocument()
    // La familia no ve botones de cobro.
    expect(screen.queryByRole('button', { name: /Registrar pago/ })).not.toBeInTheDocument()
  }, 20000)

  it('tesorería registra un pago sobre las cuotas elegidas y no deja pasar más del saldo', async () => {
    let sent: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TREASURER })),
      http.get(`${API}/finance/students/7`, () => HttpResponse.json({ data: statement({ can: { collect: true, void: true, manage: true }, benefits: [], subscriptions: [], optional_concepts: [], concepts: [] }) })),
      http.post(`${API}/finance/students/7/payments`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ data: { id: 9, number: 'RC-2026-000011' }, message: 'Pago registrado. Recibo RC-2026-000011.' }, { status: 201 })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/finanzas/estudiantes/7')
    await screen.findByRole('heading', { name: 'Ana Prueba' })
    await user.click(screen.getByRole('checkbox', { name: 'Elegir Pensión noviembre 2026' }))
    await user.click(screen.getByRole('button', { name: /Registrar pago \(1\)/ }))
    const dialog = await screen.findByRole('dialog')
    const amount = within(dialog).getByLabelText('Valor')
    expect(amount).toHaveValue('431.340')
    await user.clear(amount)
    await user.type(amount, '500000')
    expect(within(dialog).getByText(/supera el saldo/)).toBeInTheDocument()
    await user.clear(amount)
    await user.type(amount, '431340')
    await user.click(within(dialog).getByRole('button', { name: /^Registrar/ }))
    expect(await screen.findByText('Pago registrado. Recibo RC-2026-000011.')).toBeInTheDocument()
    expect(sent).toMatchObject({ amount: 431340, method: 'cash', charge_ids: [2] })
  }, 20000)

  it('anular un recibo exige un motivo', async () => {
    let reason = ''
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TREASURER })),
      http.get(`${API}/finance/students/7`, () => HttpResponse.json({ data: statement({ can: { collect: true, void: true, manage: true }, benefits: [], subscriptions: [], optional_concepts: [], concepts: [] }) })),
      http.post(`${API}/finance/payments/3/void`, async ({ request }) => {
        reason = ((await request.json()) as { reason: string }).reason
        return HttpResponse.json({ message: 'Recibo RC-2026-000010 anulado.' })
      }),
    )
    const user = userEvent.setup()
    renderRoute('/finanzas/estudiantes/7')
    await screen.findByRole('heading', { name: 'Ana Prueba' })
    await user.click(screen.getByRole('button', { name: 'Anular' }))
    const dialog = await screen.findByRole('dialog')
    const confirm = within(dialog).getByRole('button', { name: 'Anular' })
    expect(confirm).toBeDisabled()
    await user.type(within(dialog).getByLabelText('Motivo'), 'Error de digitación en el valor')
    await user.click(confirm)
    expect(await screen.findByText('Recibo RC-2026-000010 anulado.')).toBeInTheDocument()
    expect(reason).toBe('Error de digitación en el valor')
  }, 20000)
})
