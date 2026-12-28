import { useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, BadgePercent, FileCheck2, FileDown, HandCoins, Handshake, Plus, X } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { downloadClearance, financeApi, useAccount, useFinanceAction } from './api'
import { BenefitDialog, ChargeDialog, PayDialog, PlanDialog } from './account-dialogs'
import { money, shortDate } from './logic'
import { ReasonDialog, Stat } from './shared'
import { ChargesTable, PaymentsTable } from './statement-view'

const fail = (e: unknown) => toast.error(errorText(e))

/** Estado de cuenta de un estudiante para tesorería: cuotas, pagos, descuentos, servicios, acuerdos y paz y salvo. */
export function AccountPage() {
  const id = Number(useParams().studentId)
  const q = useAccount(id)
  const s = q.data
  useBreadcrumbLabel(`/finanzas/estudiantes/${id}`, s?.student.name)
  useBreadcrumbLabel('/finanzas/estudiantes', 'Cartera')
  const [periodId, setPeriodId] = useState<number | null>(null)
  const [selected, setSelected] = useState<number[]>([])
  const [dialog, setDialog] = useState<null | 'pay' | 'plan' | 'charge' | 'benefit'>(null)
  const [voiding, setVoiding] = useState<null | { kind: 'payment' | 'charge' | 'plan'; id: number; label: string }>(null)
  const voidPayment = useFinanceAction(financeApi.voidPayment)
  const voidCharge = useFinanceAction(financeApi.voidCharge)
  const cancelPlan = useFinanceAction(financeApi.cancelPlan)
  const removeBenefit = useFinanceAction(financeApi.removeBenefit)
  const subs = useFinanceAction(financeApi.subscriptions)
  const clearance = useFinanceAction(financeApi.clearance)

  const period = periodId ?? s?.current_period_id ?? s?.periods.at(-1)?.id ?? 0
  const charges = useMemo(() => s?.charges.filter((c) => c.academic_period_id === period || c.in_plan && c.status !== 'agreement' && c.academic_period_id === period) ?? [], [s, period])
  if (q.isError) return <ErrorState error={q.error} onRetry={() => q.refetch()} />
  if (!s) return <Skeleton className="h-96 w-full" />
  const can = s.can ?? { collect: false, void: false, manage: false }
  const toggle = (cid: number) => setSelected((x) => (x.includes(cid) ? x.filter((y) => y !== cid) : [...x, cid]))
  const subscribed = (s.subscriptions ?? []).filter((x) => x.academic_period_id === period).map((x) => x.fee_concept_id)
  const benefits = (s.benefits ?? []).filter((b) => b.academic_period_id === period)
  const activePlan = s.plans.find((p) => p.status === 'active')

  return (
    <div className="space-y-4">
      <Button variant="ghost" size="sm" asChild><Link to="/finanzas?vista=cartera"><ArrowLeft className="size-4" /> Cartera</Link></Button>
      <PageHeader title={s.student.name} description={`Código ${s.student.code}${s.student.group ? ` · grupo ${s.student.group}` : ''} · referencia de pago ${s.reference}`} />
      <div className="flex flex-wrap gap-2">
        {can.collect && <Button onClick={() => setDialog('pay')} disabled={s.totals.balance === 0}><HandCoins className="size-4" /> Registrar pago{selected.length > 0 && ` (${selected.length})`}</Button>}
        {can.collect && <Button variant="outline" onClick={() => setDialog('plan')} disabled={s.totals.overdue === 0}><Handshake className="size-4" /> Acuerdo de pago</Button>}
        {can.collect && (
          <Button variant="outline" disabled={!s.can_clear || clearance.isPending} title={s.can_clear ? undefined : 'Tiene saldo vencido o un acuerdo vigente'}
            onClick={() => clearance.mutate(s.student.id, { onSuccess: (r) => { toast.success(r.message); downloadClearance(r.data.id, r.data.number).catch(fail) }, onError: fail })}>
            <FileCheck2 className="size-4" /> Expedir paz y salvo
          </Button>
        )}
        {can.collect && <Button variant="outline" onClick={() => setDialog('charge')}><Plus className="size-4" /> Cobro adicional</Button>}
        {can.manage && <Button variant="outline" onClick={() => setDialog('benefit')}><BadgePercent className="size-4" /> Descuento</Button>}
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label="Saldo vencido" value={money(s.totals.overdue)} tone={s.totals.overdue ? 'text-red-700 dark:text-red-400' : undefined} hint={s.totals.late_fees ? `Incluye ${money(s.totals.late_fees)} de recargo` : undefined} />
        <Stat label="Saldo total" value={money(s.totals.balance)} hint="Vencido y por vencer" />
        <Stat label="Próxima cuota" value={s.next_due ? money(s.next_due.amount) : '—'} hint={s.next_due ? `${s.next_due.description} · ${shortDate(s.next_due.due_on)}` : 'Sin cuotas por vencer'} />
        <Stat label="Pagado este año" value={money(s.totals.paid_year)} hint={s.clearance ? <button type="button" className="underline" onClick={() => downloadClearance(s.clearance!.id, s.clearance!.number).catch(fail)}>Último paz y salvo: {s.clearance.number}</button> : undefined} />
      </div>
      {activePlan && <p className="rounded-md border border-sky-300 bg-sky-50 p-3 text-sm dark:border-sky-800 dark:bg-sky-950/40">Acuerdo de pago vigente desde {shortDate(activePlan.created_at)}: {activePlan.installments} cuotas por {money(activePlan.total)}.{activePlan.notes && ` ${activePlan.notes}`}</p>}

      <Card>
        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
          <div><CardTitle>Cuotas</CardTitle><CardDescription>Elija cuotas para pagarlas o refinanciarlas; sin elegir, el pago va a las más antiguas.</CardDescription></div>
          <Choice ariaLabel="Año lectivo" className="w-48" value={String(period)} onChange={(v) => { setPeriodId(Number(v)); setSelected([]) }} options={s.periods.map((p) => ({ value: String(p.id), label: p.name }))} />
        </CardHeader>
        <CardContent className="px-0">
          <ChargesTable charges={charges} selected={can.collect ? selected : undefined} onToggle={toggle}
            actions={can.void ? (c) => c.paid === 0 && (c.status === 'pending' || c.status === 'partial') && !c.in_plan ? (
              <Button size="icon" variant="ghost" aria-label={`Anular ${c.description}`} onClick={() => setVoiding({ kind: 'charge', id: c.id, label: c.description })}><X className="size-4" /></Button>
            ) : null : undefined} />
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>Pagos</CardTitle></CardHeader>
        <CardContent className="px-0">
          <PaymentsTable payments={s.payments} actions={can.void ? (p) => p.status === 'valid' && (
            <Button size="sm" variant="ghost" className="text-destructive" onClick={() => setVoiding({ kind: 'payment', id: p.id, label: p.number })}>Anular</Button>
          ) : undefined} />
        </CardContent>
      </Card>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle>Descuentos y becas</CardTitle></CardHeader>
          <CardContent className="space-y-2 text-sm">
            {benefits.length === 0 && <p className="text-muted-foreground">Sin descuentos en este año.</p>}
            {benefits.map((b) => (
              <div key={b.id} className="flex items-center justify-between gap-2 rounded-md border p-2">
                <div><span className="font-medium">{b.kind === 'percent' ? `${b.value} %` : `${money(b.value)} por cuota`}</span> · {b.concept}<div className="text-muted-foreground text-xs">{b.reason}{b.by && ` · ${b.by}`}</div></div>
                {can.manage && <Button size="icon" variant="ghost" aria-label={`Retirar ${b.reason}`} onClick={() => removeBenefit.mutate(b.id, { onSuccess: (r) => toast.success(r.message), onError: fail })}><X className="size-4" /></Button>}
              </div>
            ))}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>Servicios opcionales</CardTitle><CardDescription>Al tomar un servicio se generan sus cuotas; al retirarlo se anulan las futuras sin pagos.</CardDescription></CardHeader>
          <CardContent className="space-y-2 text-sm">
            {(s.optional_concepts ?? []).map((c) => (
              <label key={c.id} className="flex items-center gap-2">
                <Checkbox checked={subscribed.includes(c.id)} disabled={!can.manage || subs.isPending}
                  onCheckedChange={(v) => subs.mutate({ studentId: s.student.id, academic_period_id: period, fee_concept_ids: v ? [...subscribed, c.id] : subscribed.filter((x) => x !== c.id) },
                    { onSuccess: (r) => toast.success(r.message), onError: fail })} />
                {c.name}
              </label>
            ))}
            {(s.optional_concepts ?? []).length === 0 && <p className="text-muted-foreground">No hay servicios opcionales configurados.</p>}
          </CardContent>
        </Card>
      </div>

      {s.plans.length > 0 && (
        <Card>
          <CardHeader><CardTitle>Acuerdos de pago</CardTitle></CardHeader>
          <CardContent className="space-y-2 text-sm">
            {s.plans.map((p) => (
              <div key={p.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-2">
                <div>{shortDate(p.created_at)} · {p.installments} cuotas · {money(p.total)} <Badge variant={p.status === 'active' ? 'default' : 'outline'} className="ml-1">{p.status_label}</Badge>{p.notes && <div className="text-muted-foreground text-xs">{p.notes}</div>}</div>
                {can.void && p.status === 'active' && <Button size="sm" variant="ghost" className="text-destructive" onClick={() => setVoiding({ kind: 'plan', id: p.id, label: 'el acuerdo de pago' })}>Anular</Button>}
              </div>
            ))}
          </CardContent>
        </Card>
      )}

      <p className="text-muted-foreground flex items-center gap-1 text-xs"><FileDown className="size-3" /> Los recibos y el paz y salvo quedan disponibles para la familia en su estado de cuenta.</p>

      {dialog === 'pay' && <PayDialog s={s} open onOpenChange={(v) => setDialog(v ? 'pay' : null)} chargeIds={selected} onDone={() => setSelected([])} />}
      {dialog === 'plan' && <PlanDialog s={s} open onOpenChange={(v) => setDialog(v ? 'plan' : null)} chargeIds={selected.filter((x) => s.charges.find((c) => c.id === x)?.overdue)} onDone={() => setSelected([])} />}
      {dialog === 'charge' && <ChargeDialog s={s} open onOpenChange={(v) => setDialog(v ? 'charge' : null)} periodId={period} />}
      {dialog === 'benefit' && <BenefitDialog s={s} open onOpenChange={(v) => setDialog(v ? 'benefit' : null)} periodId={period} />}
      <ReasonDialog open={!!voiding} onOpenChange={(v) => !v && setVoiding(null)} confirm="Anular"
        title={voiding?.kind === 'payment' ? `Anular el recibo ${voiding.label}` : voiding?.kind === 'plan' ? 'Anular el acuerdo de pago' : `Anular «${voiding?.label}»`}
        description={voiding?.kind === 'payment' ? 'Las cuotas que cubría vuelven a quedar pendientes. El recibo queda en el registro marcado como anulado.' : voiding?.kind === 'plan' ? 'Las cuotas originales vuelven a quedar pendientes con su fecha de vencimiento.' : 'La cuota deja de cobrarse.'}
        pending={voidPayment.isPending || voidCharge.isPending || cancelPlan.isPending}
        onConfirm={(reason) => {
          if (!voiding) return
          const opts = { onSuccess: (r: { message: string }) => { toast.success(r.message); setVoiding(null) }, onError: fail }
          if (voiding.kind === 'payment') voidPayment.mutate({ id: voiding.id, reason }, opts)
          else if (voiding.kind === 'charge') voidCharge.mutate({ id: voiding.id, reason }, opts)
          else cancelPlan.mutate({ id: voiding.id, reason }, opts)
        }} />
    </div>
  )
}
