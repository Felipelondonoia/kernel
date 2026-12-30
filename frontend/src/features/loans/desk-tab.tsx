import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { useDesk, useLoanActions } from './api'
import { BookingWhat, StatusBadge } from './booking-parts'
import { formatDay } from './logic'
import type { BookingRow, LoanOptions } from './types'

export function DeskTab({ options }: { options: LoanOptions }) {
  const desk = useDesk(true)
  const actions = useLoanActions()
  const [receiving, setReceiving] = useState<BookingRow | null>(null)
  const deliver = async (b: BookingRow) => {
    try {
      await actions.deliver.mutateAsync(b.id)
      toast.success(`Entregado a ${b.requester.name}.`)
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  if (desk.isError) return <ErrorState error={desk.error} onRetry={() => desk.refetch()} />
  if (!desk.data) return <Skeleton className="h-64 w-full" />
  const d = desk.data
  const today = options.today
  const section = (title: string, description: string, rows: BookingRow[], empty: string, tone?: 'danger') => (
    <Card className={tone === 'danger' && rows.length ? 'border-destructive/50' : undefined}>
      <CardHeader className="pb-2">
        <CardTitle className="text-base">{title} <span className="text-muted-foreground font-normal">({rows.length})</span></CardTitle>
        <CardDescription>{description}</CardDescription>
      </CardHeader>
      <CardContent>
        {rows.length === 0 ? <p className="text-muted-foreground py-3 text-sm">{empty}</p> : (
          <ul className="divide-y" aria-label={title}>
            {rows.map((b) => (
              <li key={b.id} className="flex flex-wrap items-start gap-3 py-2.5">
                <div className="min-w-0 flex-1">
                  <p className="text-sm font-medium">{b.requester.name}</p>
                  <BookingWhat b={b} showDate={b.date !== today} />
                  {b.return_condition === 'issue' && <p className="text-destructive text-xs">Novedad: {b.return_notes}</p>}
                </div>
                <StatusBadge b={b} />
                {b.can.deliver && <Button size="sm" onClick={() => deliver(b)} disabled={actions.deliver.isPending}>Entregar</Button>}
                {b.can.receive && <Button size="sm" variant="outline" onClick={() => setReceiving(b)}>Recibir</Button>}
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  )
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      {section('Vencidos', 'Equipos que debían haberse devuelto. A quien los tiene le llega un aviso al final de la jornada.', d.overdue, 'No hay equipos vencidos.', 'danger')}
      {section('Por entregar hoy', 'Reservas de equipos para hoy. Entregue a la persona y márquelo aquí.', d.to_deliver, 'No hay entregas pendientes hoy.')}
      {section('Prestados', 'Equipos en manos de docentes, dentro del horario reservado.', d.out, 'No hay equipos prestados.')}
      {section('Devueltos hoy', 'Lo que se recibió hoy, con las novedades reportadas.', d.returned, 'Aún no se ha recibido nada hoy.')}
      {receiving && <ReceiveDialog b={receiving} onClose={() => setReceiving(null)} />}
    </div>
  )
}

function ReceiveDialog({ b, onClose }: { b: BookingRow; onClose: () => void }) {
  const actions = useLoanActions()
  const [condition, setCondition] = useState<'ok' | 'issue'>('ok')
  const [notes, setNotes] = useState('')
  const [maint, setMaint] = useState<number[]>([])
  const [error, setError] = useState<string | null>(null)
  const submit = async () => {
    setError(null)
    if (condition === 'issue' && notes.trim().length < 5) return setError('Describa la novedad (daño, faltante, etc.).')
    try {
      await actions.receive.mutateAsync({ id: b.id, condition, notes: notes.trim() || null, maintenance_item_ids: condition === 'issue' ? maint : [] })
      toast.success('Devolución registrada.')
      onClose()
    } catch (e) {
      setError(errorText(e))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Recibir equipos</DialogTitle>
          <DialogDescription>{b.requester.name} · {formatDay(b.date)} {b.start}–{b.end}</DialogDescription>
        </DialogHeader>
        <div className="space-y-4">
          <ul className="text-sm">{b.items.map((i) => <li key={i.id}><span className="font-medium">{i.code}</span> {i.name}</li>)}</ul>
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">¿Cómo llegaron?</legend>
            <label className="flex items-center gap-2 text-sm"><input type="radio" name="cond" className="accent-primary" checked={condition === 'ok'} onChange={() => setCondition('ok')} /> Completos y en buen estado</label>
            <label className="flex items-center gap-2 text-sm"><input type="radio" name="cond" className="accent-primary" checked={condition === 'issue'} onChange={() => setCondition('issue')} /> Con novedad (daño o faltante)</label>
          </fieldset>
          {condition === 'issue' && (
            <>
              <div>
                <Label htmlFor="rc-notes">Novedad</Label>
                <Textarea id="rc-notes" className="mt-1.5" maxLength={500} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Ej.: el portátil PC-03 llegó sin cargador." />
              </div>
              <fieldset>
                <legend className="mb-1.5 text-sm font-medium">Enviar a mantenimiento (no se podrán reservar)</legend>
                {b.items.map((i) => (
                  <label key={i.id} className="flex items-center gap-2 text-sm">
                    <input type="checkbox" className="accent-primary size-4" checked={maint.includes(i.id)} onChange={() => setMaint((s) => (s.includes(i.id) ? s.filter((x) => x !== i.id) : [...s, i.id]))} />
                    {i.code} {i.name}
                  </label>
                ))}
              </fieldset>
            </>
          )}
          {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={submit} disabled={actions.receive.isPending}>{actions.receive.isPending && <Loader2 className="animate-spin" />} Registrar devolución</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

