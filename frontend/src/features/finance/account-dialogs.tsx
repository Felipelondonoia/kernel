import { useState } from 'react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { financeApi, useFinanceAction } from './api'
import { money, parseMoney, sumBalance } from './logic'
import type { Statement } from './types'

const today = () => new Date().toLocaleDateString('sv-SE')
const fail = (e: unknown) => toast.error(errorText(e))

type Props = { s: Statement; open: boolean; onOpenChange: (v: boolean) => void }

const METHODS = [
  { value: 'cash', label: 'Efectivo' }, { value: 'transfer', label: 'Transferencia' }, { value: 'deposit', label: 'Consignación' },
  { value: 'card', label: 'Tarjeta (datáfono)' }, { value: 'other', label: 'Otro' },
]

/** Registrar un pago. Sin cuotas elegidas se aplica a las más antiguas. */
export function PayDialog({ s, open, onOpenChange, chargeIds, onDone }: Props & { chargeIds: number[]; onDone: () => void }) {
  const due = chargeIds.length ? sumBalance(s.charges, chargeIds) : s.totals.balance
  const [amount, setAmount] = useState(due ? due.toLocaleString('es-CO') : '')
  const [method, setMethod] = useState('cash')
  const [paidOn, setPaidOn] = useState(today())
  const [ref, setRef] = useState('')
  const [notes, setNotes] = useState('')
  const pay = useFinanceAction(financeApi.pay)
  const value = parseMoney(amount)
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Registrar pago</DialogTitle>
          <DialogDescription>{chargeIds.length ? `${chargeIds.length} cuota(s) elegida(s): saldo ${money(due)}.` : `Se aplica a las cuotas más antiguas. Saldo total: ${money(due)}.`}</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1.5"><Label htmlFor="pay-amount">Valor</Label><Input id="pay-amount" inputMode="numeric" value={amount} onChange={(e) => setAmount(parseMoney(e.target.value).toLocaleString('es-CO'))} className="text-right tabular-nums" /></div>
          <div className="space-y-1.5"><Label htmlFor="pay-date">Fecha del pago</Label><Input id="pay-date" type="date" max={today()} value={paidOn} onChange={(e) => setPaidOn(e.target.value)} /></div>
          <div className="space-y-1.5"><Label htmlFor="pay-method">Medio de pago</Label><Choice id="pay-method" value={method} onChange={setMethod} options={METHODS} /></div>
          <div className="space-y-1.5"><Label htmlFor="pay-ref">Referencia bancaria</Label><Input id="pay-ref" value={ref} maxLength={80} onChange={(e) => setRef(e.target.value)} placeholder={method === 'cash' ? 'No aplica' : 'N.º de comprobante'} /></div>
          <div className="space-y-1.5 sm:col-span-2"><Label htmlFor="pay-notes">Observación (opcional)</Label><Textarea id="pay-notes" rows={2} maxLength={500} value={notes} onChange={(e) => setNotes(e.target.value)} /></div>
        </div>
        {value > due && <p className="text-destructive text-sm">El valor supera el saldo ({money(due)}).</p>}
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
          <Button disabled={!value || value > due || pay.isPending} onClick={() => pay.mutate(
            { studentId: s.student.id, paid_on: paidOn, amount: value, method, bank_reference: ref || null, notes: notes || null, charge_ids: chargeIds.length ? chargeIds : undefined },
            { onSuccess: (r) => { toast.success(r.message); onOpenChange(false); onDone() }, onError: fail },
          )}>Registrar {value ? money(value) : ''}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Acuerdo de pago con las cuotas vencidas elegidas. */
export function PlanDialog({ s, open, onOpenChange, chargeIds, onDone }: Props & { chargeIds: number[]; onDone: () => void }) {
  const ids = chargeIds.length ? chargeIds : s.charges.filter((c) => c.overdue && !c.in_plan).map((c) => c.id)
  const total = sumBalance(s.charges, ids)
  const [n, setN] = useState('3')
  const [first, setFirst] = useState(() => {
    const next = new Date()
    next.setDate(next.getDate() + 15)
    return next.toLocaleDateString('sv-SE')
  })
  const [notes, setNotes] = useState('')
  const plan = useFinanceAction(financeApi.createPlan)
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Acuerdo de pago</DialogTitle>
          <DialogDescription>Refinancia {ids.length} cuota(s) por {money(total)} en cuotas mensuales nuevas. Mientras el acuerdo esté vigente no se cobra recargo, pero no se expide paz y salvo.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1.5"><Label htmlFor="plan-n">Número de cuotas</Label><Choice id="plan-n" value={n} onChange={setN} options={[2, 3, 4, 5, 6, 8, 10, 12].map((x) => ({ value: String(x), label: `${x} cuotas de ${money(Math.floor(total / x))}` }))} /></div>
          <div className="space-y-1.5"><Label htmlFor="plan-first">Primera cuota</Label><Input id="plan-first" type="date" min={today()} value={first} onChange={(e) => setFirst(e.target.value)} /></div>
          <div className="space-y-1.5 sm:col-span-2"><Label htmlFor="plan-notes">Condiciones y observaciones</Label><Textarea id="plan-notes" rows={2} maxLength={500} value={notes} onChange={(e) => setNotes(e.target.value)} /></div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
          <Button disabled={!ids.length || plan.isPending} onClick={() => plan.mutate({ studentId: s.student.id, charge_ids: ids, installments: Number(n), first_due_on: first, notes: notes || null },
            { onSuccess: (r) => { toast.success(r.message); onOpenChange(false); onDone() }, onError: fail })}>Crear acuerdo</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Cobro adicional (salida pedagógica, carné, reposición…). */
export function ChargeDialog({ s, open, onOpenChange, periodId }: Props & { periodId: number }) {
  const [description, setDescription] = useState('')
  const [amount, setAmount] = useState('')
  const [due, setDue] = useState(today())
  const [concept, setConcept] = useState('none')
  const add = useFinanceAction(financeApi.addCharge)
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader><DialogTitle>Cobro adicional</DialogTitle><DialogDescription>Para cobros que no salen de las tarifas del año.</DialogDescription></DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1.5 sm:col-span-2"><Label htmlFor="ch-desc">Descripción</Label><Input id="ch-desc" maxLength={150} value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Salida pedagógica al museo" /></div>
          <div className="space-y-1.5"><Label htmlFor="ch-concept">Concepto</Label><Choice id="ch-concept" value={concept} onChange={setConcept} options={[{ value: 'none', label: 'Otro cobro' }, ...(s.concepts ?? []).map((c) => ({ value: String(c.id), label: c.name }))]} /></div>
          <div className="space-y-1.5"><Label htmlFor="ch-amount">Valor</Label><Input id="ch-amount" inputMode="numeric" value={amount} onChange={(e) => setAmount(parseMoney(e.target.value).toLocaleString('es-CO'))} className="text-right tabular-nums" /></div>
          <div className="space-y-1.5"><Label htmlFor="ch-due">Vence</Label><Input id="ch-due" type="date" value={due} onChange={(e) => setDue(e.target.value)} /></div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
          <Button disabled={description.trim().length < 3 || !parseMoney(amount) || add.isPending} onClick={() => add.mutate(
            { studentId: s.student.id, academic_period_id: periodId, fee_concept_id: concept === 'none' ? null : Number(concept), description: description.trim(), amount: parseMoney(amount), due_on: due },
            { onSuccess: (r) => { toast.success(r.message); onOpenChange(false); setDescription(''); setAmount('') }, onError: fail },
          )}>Agregar cobro</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Descuento o beca del estudiante en un año. */
export function BenefitDialog({ s, open, onOpenChange, periodId }: Props & { periodId: number }) {
  const [kind, setKind] = useState('percent')
  const [value, setValue] = useState('')
  const [concept, setConcept] = useState('all')
  const [reason, setReason] = useState('')
  const add = useFinanceAction(financeApi.addBenefit)
  const v = parseMoney(value)
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader><DialogTitle>Descuento o beca</DialogTitle><DialogDescription>Se aplica a las cuotas sin pagos del año y a las que se generen después.</DialogDescription></DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="space-y-1.5"><Label htmlFor="b-concept">Aplica a</Label><Choice id="b-concept" value={concept} onChange={setConcept} options={[{ value: 'all', label: 'Todos los conceptos' }, ...(s.concepts ?? []).map((c) => ({ value: String(c.id), label: c.name }))]} /></div>
          <div className="space-y-1.5"><Label htmlFor="b-kind">Tipo</Label><Choice id="b-kind" value={kind} onChange={setKind} options={[{ value: 'percent', label: 'Porcentaje' }, { value: 'fixed', label: 'Valor fijo por cuota' }]} /></div>
          <div className="space-y-1.5"><Label htmlFor="b-value">{kind === 'percent' ? 'Porcentaje' : 'Valor por cuota'}</Label><Input id="b-value" inputMode="numeric" value={value} onChange={(e) => setValue(kind === 'percent' ? e.target.value.replace(/\D/g, '').slice(0, 3) : parseMoney(e.target.value).toLocaleString('es-CO'))} /></div>
          <div className="space-y-1.5"><Label htmlFor="b-reason">Motivo</Label><Input id="b-reason" maxLength={150} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Descuento por hermanos" /></div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
          <Button disabled={!v || (kind === 'percent' && v > 100) || reason.trim().length < 3 || add.isPending} onClick={() => add.mutate(
            { studentId: s.student.id, academic_period_id: periodId, fee_concept_id: concept === 'all' ? null : Number(concept), kind, value: v, reason: reason.trim() },
            { onSuccess: (r) => { toast.success(r.message); onOpenChange(false); setValue(''); setReason('') }, onError: fail },
          )}>Guardar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
