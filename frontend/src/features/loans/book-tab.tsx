import { useMemo, useState } from 'react'
import { Check, DoorOpen, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { useAvailability, useLoanActions } from './api'
import { CATEGORY_ICON, addDays, slotError } from './logic'
import { MyBookings } from './my-bookings'
import type { LoanOptions } from './types'

export function BookTab({ options }: { options: LoanOptions }) {
  const actions = useLoanActions()
  const [date, setDate] = useState(() => (new Date().getDay() === 0 ? addDays(options.today, 1) : options.today))
  const [start, setStart] = useState('')
  const [end, setEnd] = useState('')
  const [room, setRoom] = useState<number | null>(null)
  const [items, setItems] = useState<number[]>([])
  const [offering, setOffering] = useState('')
  const [purpose, setPurpose] = useState('')
  const [forUser, setForUser] = useState('')
  const [error, setError] = useState<string | null>(null)
  const problem = slotError(date, start, end, options.today, options.max_days)
  const slot = problem ? null : { date, start_time: start, end_time: end }
  const avail = useAvailability(slot)
  const busyRoom = new Map(avail.data?.rooms.map((r) => [r.id, r.busy]) ?? [])
  const grouped = useMemo(() => {
    const g = new Map<string, NonNullable<typeof avail.data>['items']>()
    for (const it of avail.data?.items ?? []) g.set(it.category_label, [...(g.get(it.category_label) ?? []), it])
    return [...g.entries()]
  }, [avail.data])

  const pickPeriod = (p: { start: string; end: string }) => {
    // Al tocar horas seguidas se extiende la franja.
    if (start && end && p.start === end) setEnd(p.end)
    else if (start && end && p.end === start) setStart(p.start)
    else {
      setStart(p.start)
      setEnd(p.end)
    }
    setRoom(null)
    setItems([])
  }
  const submit = async () => {
    setError(null)
    if (problem) return setError(problem)
    if (!room && items.length === 0) return setError('Elija una sala o al menos un equipo.')
    try {
      await actions.book.mutateAsync({ date, start_time: start, end_time: end, classroom_id: room, item_ids: items, subject_offering_id: offering ? Number(offering) : null,
        purpose: purpose.trim() || null, requested_by: forUser ? Number(forUser) : null })
      toast.success('Reserva confirmada.')
      setRoom(null)
      setItems([])
      setPurpose('')
    } catch (e) {
      setError(errorText(e, 'No fue posible reservar.'))
    }
  }

  return (
    <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Nueva reserva</CardTitle>
          <CardDescription>Salas especializadas y equipos como video beam, portátiles y tabletas. Se reserva con máximo {options.max_days} días de anticipación.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-5">
          <div className="flex flex-wrap items-end gap-3">
            <div>
              <Label htmlFor="bk-date">Fecha</Label>
              <Input id="bk-date" type="date" min={options.today} max={addDays(options.today, options.max_days)} value={date} onChange={(e) => { setDate(e.target.value); setRoom(null); setItems([]) }} className="mt-1.5 w-44" />
            </div>
            <div>
              <Label htmlFor="bk-start">Desde</Label>
              <Input id="bk-start" type="time" step={300} value={start} onChange={(e) => setStart(e.target.value)} className="mt-1.5 w-32" />
            </div>
            <div>
              <Label htmlFor="bk-end">Hasta</Label>
              <Input id="bk-end" type="time" step={300} value={end} onChange={(e) => setEnd(e.target.value)} className="mt-1.5 w-32" />
            </div>
          </div>
          {options.periods.length > 0 && (
            <div>
              <p className="text-muted-foreground mb-1.5 text-xs">O toque las horas de clase (puede tocar varias seguidas):</p>
              <div className="flex flex-wrap gap-1.5" role="group" aria-label="Horas de clase">
                {options.periods.map((p) => {
                  const on = !!start && !!end && p.start >= start && p.end <= end
                  return (
                    <button key={p.label} type="button" onClick={() => pickPeriod(p)} aria-pressed={on}
                      className={cn('rounded-md border px-2 py-1 text-xs', on ? 'border-primary bg-primary/10 text-primary font-medium' : 'hover:bg-muted')}>
                      {p.label} <span className="text-muted-foreground">{p.start}–{p.end}</span>
                    </button>
                  )
                })}
              </div>
            </div>
          )}

          {!slot ? <p className="text-muted-foreground rounded-lg border border-dashed p-6 text-center text-sm">{start || end ? problem : 'Elija la fecha y la franja para ver qué está disponible.'}</p> : !avail.data ? <Skeleton className="h-48 w-full" /> : (
            <>
              <section aria-label="Salas">
                <h3 className="mb-2 text-sm font-medium">Sala (opcional)</h3>
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                  {options.rooms.map((r) => {
                    const busy = busyRoom.get(r.id)
                    const on = room === r.id
                    return (
                      <button key={r.id} type="button" disabled={!!busy} aria-pressed={on} onClick={() => setRoom(on ? null : r.id)}
                        className={cn('flex items-start gap-2 rounded-lg border p-3 text-left text-sm', on && 'border-primary bg-primary/5', busy ? 'bg-muted/50 cursor-not-allowed opacity-70' : 'hover:border-primary/60')}>
                        <DoorOpen className="mt-0.5 size-4 shrink-0" aria-hidden />
                        <span className="min-w-0 flex-1">
                          <span className="block font-medium">{r.name}</span>
                          <span className="text-muted-foreground block text-xs">{r.type} · {r.capacity} puestos{r.campus && ` · ${r.campus}`}</span>
                          <span className={cn('block text-xs', busy ? 'text-destructive' : 'text-success')}>{busy ?? 'Disponible'}</span>
                        </span>
                        {on && <Check className="text-primary size-4" aria-hidden />}
                      </button>
                    )
                  })}
                </div>
              </section>
              <section aria-label="Equipos" className="space-y-3">
                <h3 className="text-sm font-medium">Equipos {items.length > 0 && <Badge variant="secondary" className="ml-1">{items.length} elegido{items.length === 1 ? '' : 's'}</Badge>}</h3>
                {grouped.length === 0 && <p className="text-muted-foreground text-sm">No hay equipos registrados en el inventario.</p>}
                {grouped.map(([label, list]) => {
                  const Icon = CATEGORY_ICON[list[0].category] ?? CATEGORY_ICON.other
                  const free = list.filter((i) => !i.busy)
                  return (
                    <div key={label}>
                      <p className="text-muted-foreground mb-1 flex items-center gap-1.5 text-xs"><Icon className="size-3.5" aria-hidden /> {label} · {free.length} de {list.length} disponibles</p>
                      <div className="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3">
                        {list.map((i) => (
                          <label key={i.id} className={cn('flex items-start gap-2 rounded-md border px-2.5 py-2 text-sm', i.busy ? 'bg-muted/50 opacity-70' : 'has-[:checked]:border-primary has-[:checked]:bg-primary/5 cursor-pointer')}>
                            <input type="checkbox" className="accent-primary mt-0.5 size-4" disabled={!!i.busy} checked={items.includes(i.id)}
                              onChange={() => setItems((s) => (s.includes(i.id) ? s.filter((x) => x !== i.id) : [...s, i.id]))} aria-label={`${i.code} ${i.name}`} />
                            <span className="min-w-0">
                              <span className="block"><span className="font-medium">{i.code}</span> {i.name}</span>
                              {i.busy ? <span className="text-destructive block text-xs">{i.busy}</span> : i.campus && <span className="text-muted-foreground block text-xs">{i.campus.name}</span>}
                            </span>
                          </label>
                        ))}
                      </div>
                    </div>
                  )
                })}
              </section>
              <div className="grid gap-3 md:grid-cols-2">
                {options.offerings.length > 0 && (
                  <div>
                    <Label htmlFor="bk-offering">Para la clase de (opcional)</Label>
                    <Choice id="bk-offering" className="mt-1.5 w-full" value={offering || 'none'} onChange={(v) => setOffering(v === 'none' ? '' : v)}
                      options={[{ value: 'none', label: 'Sin asociar a una clase' }, ...options.offerings.map((o) => ({ value: String(o.id), label: o.label }))]} />
                  </div>
                )}
                {options.can.manage && (
                  <div>
                    <Label htmlFor="bk-for">A nombre de</Label>
                    <Choice id="bk-for" className="mt-1.5 w-full" value={forUser || 'me'} onChange={(v) => setForUser(v === 'me' ? '' : v)}
                      options={[{ value: 'me', label: 'Yo' }, ...options.people.map((p) => ({ value: String(p.id), label: p.name }))]} />
                  </div>
                )}
                <div className="md:col-span-2">
                  <Label htmlFor="bk-purpose">Para qué (opcional)</Label>
                  <Input id="bk-purpose" maxLength={300} value={purpose} onChange={(e) => setPurpose(e.target.value)} className="mt-1.5" placeholder="Ej.: presentación de proyectos de 901" />
                </div>
              </div>
            </>
          )}
          {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
          <Button onClick={submit} disabled={!slot || actions.book.isPending}>{actions.book.isPending && <Loader2 className="animate-spin" />} Reservar</Button>
        </CardContent>
      </Card>
      <MyBookings />
    </div>
  )
}
