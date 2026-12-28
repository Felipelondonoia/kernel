import { useState } from 'react'
import { Plus, RefreshCw, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { financeApi, useConfiguration, useFinanceAction } from './api'
import { money, parseMoney } from './logic'
import type { Concept, Configuration, Schedule, Settings } from './types'

const fail = (e: unknown) => toast.error(errorText(e))

function Concepts({ c }: { c: Configuration }) {
  const [rows, setRows] = useState<Concept[]>(c.concepts)
  const save = useFinanceAction(financeApi.saveConcepts)
  const edit = (i: number, patch: Partial<Concept>) => setRows((r) => r.map((x, j) => (j === i ? { ...x, ...patch } : x)))
  const ro = !c.can_manage
  return (
    <Card>
      <CardHeader>
        <CardTitle>Conceptos de cobro</CardTitle>
        <CardDescription>Los opcionales (transporte, alimentación) se cobran solo a quien los toma. El recargo por mora aplica a los conceptos marcados.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        <Table>
          <TableHeader><TableRow><TableHead>Nombre</TableHead><TableHead>Tipo</TableHead><TableHead>Opcional</TableHead><TableHead>Causa mora</TableHead><TableHead>Activo</TableHead></TableRow></TableHeader>
          <TableBody>
            {rows.map((r, i) => (
              <TableRow key={r.id ?? `new-${i}`}>
                <TableCell><Input value={r.name} disabled={ro} onChange={(e) => edit(i, { name: e.target.value })} aria-label="Nombre del concepto" className="h-8" /></TableCell>
                <TableCell><Choice ariaLabel="Tipo de concepto" className="h-8 w-36" value={r.kind} onChange={(v) => !ro && edit(i, { kind: v as Concept['kind'] })} options={Object.entries(c.kinds).map(([value, label]) => ({ value, label }))} /></TableCell>
                <TableCell><Checkbox checked={r.is_optional} disabled={ro} onCheckedChange={(v) => edit(i, { is_optional: !!v })} aria-label={`${r.name} es opcional`} /></TableCell>
                <TableCell><Checkbox checked={r.late_fee} disabled={ro} onCheckedChange={(v) => edit(i, { late_fee: !!v })} aria-label={`${r.name} causa mora`} /></TableCell>
                <TableCell><Switch checked={r.is_active} disabled={ro} onCheckedChange={(v) => edit(i, { is_active: v })} aria-label={`${r.name} activo`} /></TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        {!ro && (
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={() => setRows((r) => [...r, { id: null, name: '', kind: 'other', is_optional: false, late_fee: false, is_active: true }])}><Plus className="size-4" /> Concepto</Button>
            <Button size="sm" disabled={save.isPending} onClick={() => save.mutate(rows, { onSuccess: (r) => toast.success(r.message), onError: fail })}>Guardar conceptos</Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function Schedules({ c, periodId, setPeriodId }: { c: Configuration; periodId: number; setPeriodId: (v: number) => void }) {
  const [rows, setRows] = useState<Schedule[]>(c.schedules)
  const save = useFinanceAction(financeApi.saveSchedules)
  const generate = useFinanceAction(financeApi.generate)
  const edit = (i: number, patch: Partial<Schedule>) => setRows((r) => r.map((x, j) => (j === i ? { ...x, ...patch } : x)))
  const ro = !c.can_manage
  const concepts = c.concepts.filter((x) => x.is_active && x.id)
  const period = c.periods.find((p) => p.id === periodId)
  return (
    <Card>
      <CardHeader>
        <CardTitle>Tarifas por año</CardTitle>
        <CardDescription>Una tarifa «Todos los grados» aplica salvo que el grado tenga la suya. Las cuotas son mensuales desde el primer vencimiento. Al matricular a un estudiante se generan sus cuotas.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        <Choice ariaLabel="Año lectivo" className="w-56" value={String(periodId)} onChange={(v) => setPeriodId(Number(v))} options={c.periods.map((p) => ({ value: String(p.id), label: p.name }))} />
        <Table>
          <TableHeader><TableRow><TableHead>Concepto</TableHead><TableHead>Grado</TableHead><TableHead>Valor por cuota</TableHead><TableHead>Cuotas</TableHead><TableHead>Primer vencimiento</TableHead><TableHead /></TableRow></TableHeader>
          <TableBody>
            {rows.map((r, i) => (
              <TableRow key={r.id ?? `new-${i}`}>
                <TableCell><Choice ariaLabel="Concepto" className="h-8 w-40" value={String(r.fee_concept_id)} onChange={(v) => !ro && edit(i, { fee_concept_id: Number(v) })} options={concepts.map((x) => ({ value: String(x.id), label: x.name }))} /></TableCell>
                <TableCell><Choice ariaLabel="Grado" className="h-8 w-40" value={String(r.academic_level_id ?? 0)} onChange={(v) => !ro && edit(i, { academic_level_id: Number(v) || null })} options={[{ value: '0', label: 'Todos los grados' }, ...c.levels.map((l) => ({ value: String(l.id), label: l.name }))]} /></TableCell>
                <TableCell><Input inputMode="numeric" disabled={ro} value={r.amount ? r.amount.toLocaleString('es-CO') : ''} onChange={(e) => edit(i, { amount: parseMoney(e.target.value) })} aria-label="Valor por cuota" className="h-8 w-32 text-right tabular-nums" /></TableCell>
                <TableCell><Input type="number" min={1} max={12} disabled={ro || (r.charges ?? 0) > 0} value={r.installments} onChange={(e) => edit(i, { installments: Number(e.target.value) })} aria-label="Número de cuotas" className="h-8 w-16" /></TableCell>
                <TableCell><Input type="date" disabled={ro} value={r.first_due_on} onChange={(e) => edit(i, { first_due_on: e.target.value })} aria-label="Primer vencimiento" className="h-8 w-40" /></TableCell>
                <TableCell className="text-right">
                  {(r.charges ?? 0) > 0 ? <span className="text-muted-foreground text-xs">{r.charges} cuotas</span>
                    : !ro && <Button size="icon" variant="ghost" aria-label="Quitar tarifa" onClick={() => setRows((x) => x.filter((_, j) => j !== i))}><Trash2 className="size-4" /></Button>}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
        {rows.length > 0 && <p className="text-muted-foreground text-xs">Total anual de referencia (todos los grados, sin opcionales): {money(rows.filter((r) => !r.academic_level_id && !c.concepts.find((x) => x.id === r.fee_concept_id)?.is_optional).reduce((a, r) => a + r.amount * r.installments, 0))}.</p>}
        {!ro && (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" disabled={!concepts.length} onClick={() => setRows((r) => [...r, { id: null, fee_concept_id: concepts[0].id!, academic_level_id: null, amount: 0, installments: 1, first_due_on: new Date().toISOString().slice(0, 10) }])}><Plus className="size-4" /> Tarifa</Button>
            <Button size="sm" disabled={save.isPending} onClick={() => save.mutate({ academic_period_id: periodId, schedules: rows }, { onSuccess: (r) => toast.success(r.message), onError: fail })}>Guardar tarifas</Button>
            <Button size="sm" variant="outline" disabled={generate.isPending} onClick={() => generate.mutate(periodId, { onSuccess: (r) => toast.success(r.message), onError: fail })}>
              <RefreshCw className="size-4" /> Generar cuotas de {period?.name.toLowerCase() ?? 'este año'}
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function Rules({ c }: { c: Configuration }) {
  const [s, setS] = useState<Settings>(c.settings)
  const save = useFinanceAction(financeApi.saveSettings)
  const late = useFinanceAction(financeApi.lateFees)
  const ro = !c.can_manage
  const set = (patch: Partial<Settings>) => setS((x) => ({ ...x, ...patch }))
  return (
    <Card>
      <CardHeader>
        <CardTitle>Reglas y datos de pago</CardTitle>
        <CardDescription>El recargo se calcula cada noche: porcentaje mensual sobre el saldo vencido, por mes o fracción, después de los días de gracia. Revise que no supere la tasa de usura vigente.</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-4 md:grid-cols-2">
        <div className="space-y-1.5"><Label htmlFor="lf">Recargo por mora (% mensual)</Label><Input id="lf" type="number" step="0.1" min={0} max={5} disabled={ro} value={s.late_fee_percent} onChange={(e) => set({ late_fee_percent: Number(e.target.value) })} /></div>
        <div className="space-y-1.5"><Label htmlFor="gd">Días de gracia</Label><Input id="gd" type="number" min={0} max={60} disabled={ro} value={s.grace_days} onChange={(e) => set({ grace_days: Number(e.target.value) })} /></div>
        <div className="space-y-1.5"><Label htmlFor="bn">Banco</Label><Input id="bn" disabled={ro} value={s.bank_name ?? ''} onChange={(e) => set({ bank_name: e.target.value || null })} /></div>
        <div className="grid grid-cols-[1fr_9rem] gap-2">
          <div className="space-y-1.5"><Label htmlFor="ba">Número de cuenta</Label><Input id="ba" disabled={ro} value={s.bank_account ?? ''} onChange={(e) => set({ bank_account: e.target.value || null })} /></div>
          <div className="space-y-1.5"><Label htmlFor="bt">Tipo</Label><Input id="bt" disabled={ro} value={s.bank_account_type ?? ''} onChange={(e) => set({ bank_account_type: e.target.value || null })} placeholder="Ahorros" /></div>
        </div>
        <div className="space-y-1.5 md:col-span-2"><Label htmlFor="ins">Instrucciones de pago para las familias</Label><Textarea id="ins" rows={2} maxLength={500} disabled={ro} value={s.instructions ?? ''} onChange={(e) => set({ instructions: e.target.value || null })} /></div>
        <label className="flex items-center gap-3 text-sm md:col-span-2">
          <Switch checked={s.require_clearance} disabled={ro} onCheckedChange={(v) => set({ require_clearance: v })} aria-label="Exigir paz y salvo para renovar" />
          Exigir paz y salvo (sin saldo vencido) para matricular la renovación del año siguiente
        </label>
        {!ro && (
          <div className="flex flex-wrap gap-2 md:col-span-2">
            <Button size="sm" disabled={save.isPending} onClick={() => save.mutate(s, { onSuccess: (r) => toast.success(r.message), onError: fail })}>Guardar reglas</Button>
            <Button size="sm" variant="outline" disabled={late.isPending} onClick={() => late.mutate(undefined, { onSuccess: (r) => toast.success(r.message), onError: fail })}>Calcular recargos ahora</Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

export function SettingsTab() {
  const [periodId, setPeriodId] = useState<number | undefined>()
  const q = useConfiguration(periodId)
  const c = q.data
  if (q.isError) return <ErrorState error={q.error} onRetry={() => q.refetch()} />
  if (!c) return <Skeleton className="h-64 w-full" />
  return (
    <div className="space-y-4">
      <Schedules key={`s-${q.dataUpdatedAt}`} c={c} periodId={periodId ?? c.academic_period_id ?? c.periods[0]?.id} setPeriodId={setPeriodId} />
      <Concepts key={`c-${q.dataUpdatedAt}`} c={c} />
      <Rules key={`r-${q.dataUpdatedAt}`} c={c} />
    </div>
  )
}
