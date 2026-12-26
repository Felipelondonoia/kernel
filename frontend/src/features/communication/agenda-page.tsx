import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { Ban, ChevronLeft, ChevronRight, MapPin, Pencil, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { useCancelEvent, useCommunicationOptions, useEvents } from './api'
import { EventDialog } from './event-dialog'
import { isoDate, longDate, shortDate, timeOf } from './format'
import type { SchoolEvent } from './types'

const MONTH = new Intl.DateTimeFormat('es-CO', { month: 'long', year: 'numeric' })

export function AgendaPage() {
  const [params, setParams] = useSearchParams()
  const [today] = useState(() => new Date())
  const [y, m] = (params.get('mes') ?? `${today.getFullYear()}-${today.getMonth() + 1}`).split('-').map(Number)
  const first = new Date(y, m - 1, 1)
  const last = new Date(y, m, 0)
  const events = useEvents(isoDate(first), isoDate(last))
  const options = useCommunicationOptions()
  const cancel = useCancelEvent()
  const [editing, setEditing] = useState<SchoolEvent | 'new' | null>(null)
  const go = (delta: number) => {
    const d = new Date(y, m - 1 + delta, 1)
    setParams({ mes: `${d.getFullYear()}-${d.getMonth() + 1}` }, { replace: true })
  }

  // Agrupar por día de inicio (los eventos de varios días que empezaron antes van al primer día del mes).
  const byDay = new Map<string, SchoolEvent[]>()
  for (const e of events.data ?? []) {
    const day = e.starts_at.slice(0, 10) < isoDate(first) ? isoDate(first) : e.starts_at.slice(0, 10)
    byDay.set(day, [...(byDay.get(day) ?? []), e])
  }

  return (
    <div className="space-y-6">
      <PageHeader title="Agenda" description="Reuniones, entregas de informes, salidas y fechas importantes."
        actions={options.data?.permissions.publish && <Button onClick={() => setEditing('new')}><Plus /> Nuevo evento</Button>} />
      <div className="flex items-center gap-2">
        <Button variant="outline" size="icon" aria-label="Mes anterior" onClick={() => go(-1)}><ChevronLeft /></Button>
        <h2 className="min-w-44 text-center text-lg font-semibold first-letter:uppercase" aria-live="polite">{MONTH.format(first)}</h2>
        <Button variant="outline" size="icon" aria-label="Mes siguiente" onClick={() => go(1)}><ChevronRight /></Button>
        {(y !== today.getFullYear() || m !== today.getMonth() + 1) && <Button variant="ghost" onClick={() => setParams({}, { replace: true })}>Hoy</Button>}
      </div>
      {events.isError ? <ErrorState error={events.error} onRetry={() => events.refetch()} />
        : !events.data ? <Skeleton className="h-64" />
        : events.data.length === 0 ? <Card><EmptyState title="Sin eventos este mes" /></Card>
        : (
          <ol className="space-y-4">
            {[...byDay.entries()].map(([day, list]) => (
              <li key={day} className="grid gap-2 sm:grid-cols-[9rem_1fr]">
                <p className={cn('text-sm font-medium first-letter:uppercase sm:pt-3', day === isoDate(today) && 'text-primary')}>{longDate(day)}</p>
                <ul className="grid gap-2">
                  {list.map((e) => (
                    <li key={e.id}>
                      <Card className={cn('gap-1 px-4 py-3', e.cancelled && 'opacity-60')}>
                        <div className="flex flex-wrap items-start gap-2">
                          <div className="min-w-0 flex-1">
                            <p className={cn('font-medium', e.cancelled && 'line-through')}>{e.title}</p>
                            <p className="text-muted-foreground text-sm">
                              {e.all_day
                                ? e.ends_at && e.ends_at.slice(0, 10) !== e.starts_at.slice(0, 10) ? `Del ${shortDate(e.starts_at)} al ${shortDate(e.ends_at)}` : 'Todo el día'
                                : `${timeOf(e.starts_at)}${e.ends_at ? ` – ${timeOf(e.ends_at)}` : ''}`}
                              {e.location && <span className="ml-2 inline-flex items-center gap-1"><MapPin className="size-3.5" />{e.location}</span>}
                            </p>
                          </div>
                          <Badge variant="secondary">{e.type_label}</Badge>
                          {e.cancelled && <Badge variant="destructive">Cancelado</Badge>}
                        </div>
                        {e.description && <p className="text-sm">{e.description}</p>}
                        <div className="text-muted-foreground flex flex-wrap items-center gap-2 text-xs">
                          <span>{e.audience}</span>
                          {e.author && <span>· {e.author}</span>}
                          {e.can_manage && !e.cancelled && (
                            <span className="ml-auto flex gap-1">
                              <Button size="sm" variant="ghost" className="h-7" onClick={() => setEditing(e)}><Pencil /> Editar</Button>
                              <Button size="sm" variant="ghost" className="h-7" onClick={async () => {
                                if (!window.confirm(`¿Cancelar «${e.title}»?`)) return
                                try { toast.success((await cancel.mutateAsync(e.id)).message) } catch (err) { toast.error(errorText(err)) }
                              }}><Ban /> Cancelar</Button>
                            </span>
                          )}
                        </div>
                      </Card>
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ol>
        )}
      {editing && options.data && (
        <EventDialog options={options.data} event={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)}
          defaultDate={isoDate(today >= first && today <= last ? today : first)} />
      )}
    </div>
  )
}
