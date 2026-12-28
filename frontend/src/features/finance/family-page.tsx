import { Building2, FileCheck2 } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { downloadClearance, useFamilyAccounts } from './api'
import { money, shortDate, statusVariant } from './logic'
import { downloadReceipt } from './api'
import type { ChargeRow, Statement } from './types'

/** Lista compacta (se lee bien en el celular): concepto y vencimiento a la izquierda, valor y estado a la derecha. */
function ChargeList({ charges }: { charges: ChargeRow[] }) {
  return (
    <ul className="divide-y rounded-md border">
      {charges.map((c) => (
        <li key={c.id} className="flex items-center justify-between gap-3 px-3 py-2 text-sm">
          <div className="min-w-0">
            <div className="truncate">{c.description}</div>
            <div className={`text-xs ${c.overdue ? 'font-medium text-red-700 dark:text-red-400' : 'text-muted-foreground'}`}>
              Vence {shortDate(c.due_on)}{c.discount > 0 && ` · descuento ${money(c.discount)}`}{c.late_fee > 0 && ` · recargo ${money(c.late_fee)}`}
            </div>
          </div>
          <div className="shrink-0 text-right">
            <div className="font-medium tabular-nums">{money(c.balance > 0 ? c.balance : c.total)}</div>
            <Badge variant={statusVariant(c)} className="mt-0.5">{c.overdue ? 'Vencida' : c.status_label}</Badge>
          </div>
        </li>
      ))}
    </ul>
  )
}

function Child({ s }: { s: Statement }) {
  const pending = s.charges.filter((c) => c.balance > 0)
  const paid = s.charges.filter((c) => c.balance === 0 && c.status === 'paid')
  return (
    <Card>
      <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2">
        <div>
          <CardTitle className="text-lg">{s.student.name}</CardTitle>
          <CardDescription>{s.student.group ? `Grupo ${s.student.group} · ` : ''}Referencia de pago: <strong className="text-foreground tabular-nums">{s.reference}</strong></CardDescription>
        </div>
        {s.totals.overdue > 0 ? <Badge variant="destructive">Saldo vencido</Badge> : <Badge variant="secondary">Al día</Badge>}
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="rounded-md border p-3"><div className="text-muted-foreground text-xs">Saldo vencido</div><div className={`text-xl font-semibold tabular-nums ${s.totals.overdue ? 'text-red-700 dark:text-red-400' : ''}`}>{money(s.totals.overdue)}</div>{s.totals.late_fees > 0 && <div className="text-muted-foreground text-xs">Incluye {money(s.totals.late_fees)} de recargo por mora</div>}</div>
          <div className="rounded-md border p-3"><div className="text-muted-foreground text-xs">Próxima cuota</div><div className="text-xl font-semibold tabular-nums">{s.next_due ? money(s.next_due.amount) : '—'}</div><div className="text-muted-foreground text-xs">{s.next_due ? `${s.next_due.description} · vence ${shortDate(s.next_due.due_on)}` : 'Sin cuotas pendientes'}</div></div>
          <div className="rounded-md border p-3"><div className="text-muted-foreground text-xs">Pagado este año</div><div className="text-xl font-semibold tabular-nums">{money(s.totals.paid_year)}</div>
            {s.clearance && <Button variant="link" size="sm" className="h-auto p-0" onClick={() => downloadClearance(s.clearance!.id, s.clearance!.number).catch((e) => toast.error(errorText(e)))}><FileCheck2 className="size-3" /> Paz y salvo {s.clearance.number}</Button>}
          </div>
        </div>
        {pending.length > 0 ? (
          <div className="space-y-2"><h3 className="text-sm font-medium">Cuotas pendientes</h3><ChargeList charges={pending} /></div>
        ) : <p className="text-muted-foreground text-sm">No hay cuotas pendientes.</p>}
        {paid.length > 0 && (
          <details className="text-sm">
            <summary className="cursor-pointer font-medium">Cuotas pagadas ({paid.length})</summary>
            <div className="mt-2"><ChargeList charges={paid} /></div>
          </details>
        )}
        <details className="text-sm">
          <summary className="cursor-pointer font-medium">Pagos y recibos ({s.payments.length})</summary>
          <ul className="mt-2 divide-y rounded-md border">
            {s.payments.map((p) => (
              <li key={p.id} className="flex items-center justify-between gap-3 px-3 py-2">
                <div className="min-w-0">
                  <div className="tabular-nums">{p.number} · {money(p.amount)}</div>
                  <div className="text-muted-foreground truncate text-xs">{shortDate(p.paid_on)} · {p.method_label} · {p.applied_to.map((a) => a.description).join(', ')}</div>
                </div>
                <Button variant="outline" size="sm" aria-label={`Descargar recibo ${p.number}`} onClick={() => downloadReceipt(p.id, p.number).catch((e) => toast.error(errorText(e)))}>Recibo</Button>
              </li>
            ))}
          </ul>
        </details>
      </CardContent>
    </Card>
  )
}

/** Estado de cuenta de los hijos del acudiente: saldo, cuotas, recibos y cómo pagar. */
export function FamilyAccountPage() {
  const q = useFamilyAccounts()
  const d = q.data
  const bank = d?.children[0]?.bank
  return (
    <div className="space-y-4">
      <PageHeader title="Estado de cuenta" description="Pensiones, servicios y pagos de sus hijos. Si ya pagó, el pago aparece cuando tesorería lo registra." />
      {q.isError && <ErrorState error={q.error} onRetry={() => q.refetch()} />}
      {!d && !q.isError && <Skeleton className="h-64 w-full" />}
      {d && d.children.length === 0 && <EmptyState title="No hay estudiantes asociados" description="Si es acudiente, pida a secretaría que lo vincule a la ficha del estudiante." />}
      {bank && (bank.name || bank.instructions) && (
        <Card className="gap-2 py-4">
          <CardContent className="flex gap-3 text-sm">
            <Building2 className="text-muted-foreground mt-0.5 size-5 shrink-0" />
            <div>
              <div className="font-medium">Cómo pagar</div>
              {bank.name && <div>{bank.name}{bank.type && ` · cuenta ${bank.type.toLowerCase()}`}{bank.account && <> N.º <span className="tabular-nums">{bank.account}</span></>}</div>}
              {bank.instructions && <div className="text-muted-foreground">{bank.instructions}</div>}
            </div>
          </CardContent>
        </Card>
      )}
      {d?.children.map((s) => <Child key={s.student.id} s={s} />)}
    </div>
  )
}
