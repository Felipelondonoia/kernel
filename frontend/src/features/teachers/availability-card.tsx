import { useState } from 'react'
import { AlertTriangle, Loader2, Plus, X } from 'lucide-react'
import { toast } from 'sonner'
import { useAvailability, useSaveAvailability } from '@/features/schedules/api'
import { WEEKDAYS } from '@/features/schedules/time'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import type { AvailabilityBlock } from '@/types/api'

/** Disponibilidad semanal del docente. Sin franjas = puede programarse en cualquier horario. */
export function AvailabilityCard({ teacherId, editable }: { teacherId: number; editable: boolean }) {
  const query = useAvailability(teacherId)
  const [draft, setDraft] = useState<AvailabilityBlock[] | null>(null)

  if (query.isLoading) return <Skeleton className="h-40 rounded-xl" />
  const blocks = query.data?.blocks ?? []

  return (
    <Card>
      <CardHeader>
        <CardTitle>Disponibilidad</CardTitle>
        <CardDescription>{blocks.length ? 'Solo se le programan clases dentro de estas franjas.' : 'Sin restricciones registradas.'}</CardDescription>
      </CardHeader>
      <CardContent className="grid gap-3">
        {draft ? (
          <AvailabilityEditor teacherId={teacherId} initial={draft} onDone={() => setDraft(null)} />
        ) : (
          <>
            {blocks.length > 0 && (
              <ul className="grid gap-1 text-sm">
                {blocks.map((b, i) => <li key={i} className="flex justify-between gap-2"><span>{WEEKDAYS[b.weekday]}</span><span className="tabular-nums">{b.start_time}–{b.end_time}</span></li>)}
              </ul>
            )}
            {query.data?.outside_availability.length ? (
              <div className="border-warning/40 bg-warning/10 grid gap-1 rounded-md border p-2 text-xs">
                <span className="flex items-center gap-1 font-semibold"><AlertTriangle className="text-warning size-3.5" /> Clases fuera de la disponibilidad</span>
                {query.data.outside_availability.map((o) => <span key={o.schedule_id}>{o.label}</span>)}
              </div>
            ) : null}
            {editable && <Button variant="outline" size="sm" className="justify-self-start" onClick={() => setDraft(blocks)}>Editar disponibilidad</Button>}
          </>
        )}
      </CardContent>
    </Card>
  )
}

function AvailabilityEditor({ teacherId, initial, onDone }: { teacherId: number; initial: AvailabilityBlock[]; onDone: () => void }) {
  const save = useSaveAvailability(teacherId)
  const [rows, setRows] = useState<AvailabilityBlock[]>(initial.length ? initial : [{ weekday: 1, start_time: '06:30', end_time: '12:30' }])
  const update = (i: number, patch: Partial<AvailabilityBlock>) => setRows((r) => r.map((row, j) => (j === i ? { ...row, ...patch } : row)))

  const submit = async () => {
    try {
      const result = await save.mutateAsync(rows)
      toast.success(result.outside_availability.length ? `Disponibilidad guardada. ${result.outside_availability.length} clases quedan fuera y deben reprogramarse.` : 'Disponibilidad guardada')
      onDone()
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible guardar la disponibilidad.')
    }
  }

  return (
    <div className="grid gap-2">
      {rows.map((r, i) => (
        <div key={i} className="grid grid-cols-[1fr_auto_auto_auto] items-center gap-1.5">
          <Select value={String(r.weekday)} onValueChange={(v) => update(i, { weekday: Number(v) })}>
            <SelectTrigger className="h-8 w-full" aria-label="Día"><SelectValue /></SelectTrigger>
            <SelectContent>{[1, 2, 3, 4, 5, 6].map((d) => <SelectItem key={d} value={String(d)}>{WEEKDAYS[d]}</SelectItem>)}</SelectContent>
          </Select>
          <Input type="time" step={300} className="h-8 w-24" aria-label="Desde" value={r.start_time} onChange={(e) => update(i, { start_time: e.target.value })} />
          <Input type="time" step={300} className="h-8 w-24" aria-label="Hasta" value={r.end_time} onChange={(e) => update(i, { end_time: e.target.value })} />
          <Button variant="ghost" size="icon" className="size-8" aria-label="Quitar franja" onClick={() => setRows((cur) => cur.filter((_, j) => j !== i))}><X /></Button>
        </div>
      ))}
      <Button variant="ghost" size="sm" className="justify-self-start" onClick={() => setRows((r) => [...r, { weekday: Math.min(6, (r.at(-1)?.weekday ?? 0) + 1), start_time: '06:30', end_time: '12:30' }])}><Plus /> Agregar franja</Button>
      <p className="text-muted-foreground text-xs">Deje la lista vacía para quitar las restricciones.</p>
      <div className="flex justify-end gap-2">
        <Button variant="outline" size="sm" onClick={onDone}>Cancelar</Button>
        <Button size="sm" onClick={submit} disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
      </div>
    </div>
  )
}
