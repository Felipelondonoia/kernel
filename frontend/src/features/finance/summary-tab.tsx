import { AlertTriangle, BellRing } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { financeApi, useFinanceAction } from './api'
import { BUCKET_LABEL, money } from './logic'
import { Stat } from './shared'
import type { Bucket, Overview } from './types'

const METHOD: Record<string, string> = { cash: 'Efectivo', transfer: 'Transferencia', deposit: 'Consignación', card: 'Tarjeta', other: 'Otro' }

/** Barra horizontal de una sola serie con su valor: fácil de leer y sin depender del color. */
function HBar({ label, value, max, hint }: { label: string; value: number; max: number; hint?: string }) {
  const pct = max > 0 ? Math.max(value > 0 ? 1.5 : 0, (value / max) * 100) : 0
  return (
    <div className="grid grid-cols-[7.5rem_1fr_7.5rem] items-center gap-2 text-sm" title={`${label}: ${money(value)}${hint ? ` · ${hint}` : ''}`}>
      <span className="text-muted-foreground truncate">{label}</span>
      <div className="bg-muted h-3 rounded-sm"><div className="bg-primary h-3 rounded-r-[4px]" style={{ width: `${pct}%` }} /></div>
      <span className="text-right tabular-nums">{money(value)}</span>
    </div>
  )
}

export function SummaryTab({ o, onGo }: { o: Overview; onGo: (view: string) => void }) {
  const remind = useFinanceAction(() => financeApi.remind())
  const p = o.portfolio
  const buckets = Object.entries(p.buckets) as [Bucket, number][]
  const maxBucket = Math.max(...buckets.map(([, v]) => v), 1)
  const maxMonth = Math.max(...o.months.map((m) => m.collected), 1)

  return (
    <div className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label="Recaudo del mes" value={money(o.month.collected)} hint={`${o.month.payments} pago(s)`} />
        <Stat label="Cartera vencida" value={money(p.overdue)} hint={`${p.overdue_students} estudiante(s) en mora`} tone={p.overdue > 0 ? 'text-red-700 dark:text-red-400' : undefined} />
        <Stat label="Recaudo a la fecha" value={o.rate !== null ? `${o.rate.toLocaleString('es-CO')} %` : '—'} hint={`${money(o.collected_to_date)} de ${money(o.billed_to_date)} causado`} />
        <Stat label="Por vencer (30 días)" value={money(p.buckets.current)} hint={o.academic_period?.name} />
      </div>

      {p.overdue_students > 0 && o.can.collect && (
        <Card className="border-amber-300 dark:border-amber-800">
          <CardContent className="flex flex-wrap items-center gap-3 text-sm">
            <AlertTriangle className="size-5 text-amber-600" />
            <span className="flex-1">{p.overdue_students} familia(s) con saldo vencido. El recordatorio llega a la campana del acudiente (máximo uno por semana).</span>
            <Button size="sm" variant="outline" onClick={() => onGo('cartera')}>Ver cartera</Button>
            <Button size="sm" disabled={remind.isPending} onClick={() => remind.mutate(undefined, { onSuccess: (r) => toast.success(r.message), onError: (e) => toast.error(errorText(e)) })}>
              <BellRing className="size-4" /> Enviar recordatorios
            </Button>
          </CardContent>
        </Card>
      )}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Cartera por edades</CardTitle>
            <CardDescription>Saldo pendiente según los días de vencimiento de la cuota más antigua.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-2">
            {buckets.map(([k, v]) => <HBar key={k} label={BUCKET_LABEL[k]} value={v} max={maxBucket} />)}
            <div className="flex justify-between border-t pt-2 text-sm font-medium"><span>Total</span><span className="tabular-nums">{money(p.balance)}</span></div>
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>Recaudo de los últimos meses</CardTitle>
            <CardDescription>Pagos válidos registrados por mes{Object.keys(o.month.by_method).length > 0 && ` · este mes: ${Object.entries(o.month.by_method).map(([m, v]) => `${METHOD[m] ?? m} ${money(v ?? 0)}`).join(', ')}`}.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-2">
            {o.months.map((m) => <HBar key={m.month} label={m.label} value={m.collected} max={maxMonth} />)}
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader>
          <CardTitle>Recaudo por grado</CardTitle>
          <CardDescription>Cuotas vencidas hasta hoy del {o.academic_period?.name.toLowerCase() ?? 'año en curso'}; no incluye las refinanciadas en acuerdos de pago.</CardDescription>
        </CardHeader>
        <CardContent>
          <Table>
            <TableHeader>
              <TableRow><TableHead>Grado</TableHead><TableHead className="text-right">Causado</TableHead><TableHead className="text-right">Recaudado</TableHead><TableHead className="text-right">Vencido</TableHead><TableHead className="w-48">% recaudo</TableHead></TableRow>
            </TableHeader>
            <TableBody>
              {o.by_level.map((l) => (
                <TableRow key={l.level}>
                  <TableCell>{l.level}</TableCell>
                  <TableCell className="text-right tabular-nums">{money(l.billed)}</TableCell>
                  <TableCell className="text-right tabular-nums">{money(l.collected)}</TableCell>
                  <TableCell className="text-right tabular-nums">{money(l.overdue)}</TableCell>
                  <TableCell>
                    <div className="flex items-center gap-2">
                      <div className="bg-muted h-2 flex-1 rounded-sm" role="meter" aria-valuenow={l.rate ?? 0} aria-valuemin={0} aria-valuemax={100} aria-label={`Recaudo ${l.level}`}>
                        <div className="bg-primary h-2 rounded-r-[4px]" style={{ width: `${l.rate ?? 0}%` }} />
                      </div>
                      <span className="w-14 text-right text-xs tabular-nums">{l.rate !== null ? `${l.rate.toLocaleString('es-CO')} %` : '—'}</span>
                    </div>
                  </TableCell>
                </TableRow>
              ))}
              {o.by_level.length === 0 && <TableRow><TableCell colSpan={5} className="text-muted-foreground text-center">Aún no hay cuotas generadas para este año.</TableCell></TableRow>}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </div>
  )
}
