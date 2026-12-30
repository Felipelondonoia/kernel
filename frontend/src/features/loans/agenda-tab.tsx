import { useState } from 'react'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { useAgenda } from './api'
import { BookingWhat, StatusBadge } from './booking-parts'
import { addDays, formatDay } from './logic'
import type { LoanOptions } from './types'

/** Agenda del día por sala, con las clases del horario y las reservas; y los préstamos de equipos sin sala. */
export function AgendaTab({ options }: { options: LoanOptions }) {
  const [date, setDate] = useState(options.today)
  const agenda = useAgenda(date)
  if (agenda.isError) return <ErrorState error={agenda.error} onRetry={() => agenda.refetch()} />
  const a = agenda.data
  const equipmentOnly = a?.bookings.filter((b) => !b.room) ?? []
  return (
    <div className="space-y-4">
      <div className="flex items-center gap-2">
        <Button variant="outline" size="icon" aria-label="Día anterior" onClick={() => setDate((d) => addDays(d, -1))}><ChevronLeft /></Button>
        <p className="min-w-56 text-center font-medium" aria-live="polite">{formatDay(date)}</p>
        <Button variant="outline" size="icon" aria-label="Día siguiente" onClick={() => setDate((d) => addDays(d, 1))}><ChevronRight /></Button>
        {date !== options.today && <Button variant="link" onClick={() => setDate(options.today)}>Hoy</Button>}
      </div>
      {!a ? <Skeleton className="h-64 w-full" /> : (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {options.rooms.map((r) => {
            const entries = [
              ...a.classes.filter((c) => c.classroom_id === r.id).map((c) => ({ key: `c${c.start}`, start: c.start, node: <><p className="text-sm font-medium">{c.start}–{c.end}</p><p className="text-muted-foreground text-xs">Clase: {c.label}</p></> })),
              ...a.bookings.filter((b) => b.room?.id === r.id).map((b) => ({ key: `b${b.id}`, start: b.start, node: <div className="flex items-start gap-2"><div className="min-w-0 flex-1"><BookingWhat b={{ ...b, room: null }} showDate={false} /><p className="text-xs">{b.requester.name}</p></div><StatusBadge b={b} /></div> })),
            ].sort((x, y) => x.start.localeCompare(y.start))
            return (
              <Card key={r.id}>
                <CardHeader className="pb-2"><CardTitle className="text-base">{r.name}</CardTitle><p className="text-muted-foreground text-xs">{r.type}{r.campus && ` · ${r.campus}`}</p></CardHeader>
                <CardContent>
                  {entries.length === 0 ? <p className="text-success text-sm">Libre todo el día</p> : (
                    <ul className="divide-y" aria-label={`Agenda de ${r.name}`}>{entries.map((e) => <li key={e.key} className="py-2 first:pt-0">{e.node}</li>)}</ul>
                  )}
                </CardContent>
              </Card>
            )
          })}
          <Card>
            <CardHeader className="pb-2"><CardTitle className="text-base">Equipos sin sala</CardTitle><p className="text-muted-foreground text-xs">Préstamos de video beam, portátiles y otros para usar en el aula.</p></CardHeader>
            <CardContent>
              {equipmentOnly.length === 0 ? <p className="text-muted-foreground text-sm">Sin préstamos este día.</p> : (
                <ul className="divide-y" aria-label="Préstamos de equipos">
                  {equipmentOnly.map((b) => <li key={b.id} className="flex items-start gap-2 py-2 first:pt-0"><div className="min-w-0 flex-1"><BookingWhat b={b} showDate={false} /><p className="text-xs">{b.requester.name}</p></div><StatusBadge b={b} /></li>)}
                </ul>
              )}
            </CardContent>
          </Card>
        </div>
      )}
    </div>
  )
}
