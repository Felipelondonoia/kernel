import { useNavigate, useSearchParams } from 'react-router'
import { BookOpenCheck, CircleAlert, CircleCheck, DoorOpen, Lock, MessageSquareText, NotebookPen, UsersRound } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useMyDay, useOpenSession } from './api'
import { DateNavigator, OfflineBanner } from './class-widgets'
import { capitalize, longDate } from './labels'
import type { MyDayClass } from './types'
import { useOutbox } from './use-outbox'

export function MyDayPage() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const date = params.get('fecha') ?? undefined
  const query = useMyDay(date)
  const open = useOpenSession()
  const navigate = useNavigate()
  const sync = useOutbox(user?.id)
  const d = query.data
  const setDate = (v: string | undefined) => setParams(v ? { fecha: v } : {}, { replace: true })

  const enter = async (scheduleId: number, day: string, sessionId?: number) => {
    if (sessionId) return navigate(`/mis-clases/clase/${sessionId}`)
    try {
      const s = await open.mutateAsync({ schedule_id: scheduleId, date: day })
      navigate(`/mis-clases/clase/${s.id}`)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible abrir la clase.')
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Mi día"
        description={d ? `${d.is_today ? `Hoy, ${longDate(d.date)}` : capitalize(longDate(d.date))} · ${d.classes.length === 1 ? '1 clase' : `${d.classes.length} clases`}` : 'Sus clases del día según el horario aprobado.'}
      />
      <OfflineBanner online={sync.online} pending={sync.pending.length} syncing={sync.syncing} onSync={sync.sync} />
      {d && <DateNavigator date={d.date} today={d.today} onChange={setDate} />}

      {query.isError ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : !d ? (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{[1, 2, 3].map((i) => <Skeleton key={i} className="h-44 rounded-xl" />)}</div>
      ) : d.classes.length === 0 ? (
        <Card>
          <EmptyState
            title={d.is_today ? 'Hoy no tiene clases programadas' : 'No tiene clases este día'}
            description="Las clases salen del horario aprobado de sus asignaturas."
            action={
              <div className="flex flex-wrap justify-center gap-2">
                {d.previous_class_date && <Button variant="outline" onClick={() => setDate(d.previous_class_date!)}>Ir al {longDate(d.previous_class_date)}</Button>}
                {d.next_class_date && <Button variant="outline" onClick={() => setDate(d.next_class_date!)}>Ir al {longDate(d.next_class_date)}</Button>}
              </div>
            }
          />
        </Card>
      ) : (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
          {d.classes.map((c) => (
            <ClassCard key={c.schedule_id} c={c} pending={sync.pending.some((p) => p.sessionId === c.session?.id)} busy={open.isPending} onEnter={() => enter(c.schedule_id, d.date, c.session?.id)} />
          ))}
        </div>
      )}

      {d && d.pending.length > 0 && (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-base"><CircleAlert className="size-4 text-amber-600" /> Clases sin asistencia</CardTitle>
            <CardDescription>Clases ya dictadas, en cortes abiertos, en las que aún no registra asistencia.</CardDescription>
          </CardHeader>
          <CardContent>
            <ul className="divide-y">
              {d.pending.map((p) => (
                <li key={`${p.date}-${p.schedule_id}`} className="flex items-center justify-between gap-3 py-2 text-sm">
                  <span><span className="first-letter:uppercase inline-block">{longDate(p.date)}</span> · {p.start_time} · {p.subject} · {p.group}</span>
                  <Button size="sm" variant="outline" disabled={open.isPending} onClick={() => enter(p.schedule_id, p.date)}>Tomar asistencia</Button>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  )
}

function ClassCard({ c, pending, busy, onEnter }: { c: MyDayClass; pending: boolean; busy: boolean; onEnter: () => void }) {
  const taken = c.session?.attendance_taken
  return (
    <Card className={cn('gap-3', taken && 'border-success/40')}>
      <CardHeader className="gap-1">
        <div className="flex items-start justify-between gap-2">
          <div>
            <p className="text-muted-foreground text-sm tabular-nums">{c.start_time} – {c.end_time}</p>
            <CardTitle className="text-lg">{c.offering.subject.name}</CardTitle>
          </div>
          {pending ? (
            <Badge variant="outline" className="border-amber-500/50 text-amber-700 dark:text-amber-300">Por sincronizar</Badge>
          ) : taken ? (
            <Badge variant="success"><CircleCheck /> Asistencia tomada</Badge>
          ) : c.can_record ? (
            <Badge variant="outline">Pendiente</Badge>
          ) : (
            <Badge variant="secondary"><Lock /> Sin registro</Badge>
          )}
        </div>
        <CardDescription className="flex flex-wrap gap-x-3 gap-y-1">
          <span className="inline-flex items-center gap-1"><UsersRound className="size-3.5" /> {c.offering.group?.code} · {c.students_count} estudiantes</span>
          {c.classroom && <span className="inline-flex items-center gap-1"><DoorOpen className="size-3.5" /> {c.classroom.name}</span>}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {c.session && (
          <div className="text-muted-foreground flex flex-wrap gap-x-3 gap-y-1 text-xs">
            {taken && <span>{c.session.absent} ausentes · {c.session.late} tarde</span>}
            {c.session.notes > 0 && <span className="inline-flex items-center gap-1"><MessageSquareText className="size-3" /> {c.session.notes} novedades</span>}
            {c.session.has_homework && <span className="inline-flex items-center gap-1"><NotebookPen className="size-3" /> Tarea</span>}
            {c.session.topic && <span className="inline-flex items-center gap-1"><BookOpenCheck className="size-3" /> {c.session.topic}</span>}
          </div>
        )}
        {c.can_record || c.session ? (
          <Button className="w-full" onClick={onEnter} disabled={busy}>
            {c.session ? (taken ? 'Ver clase' : 'Continuar clase') : 'Iniciar clase'}
          </Button>
        ) : (
          <p className="text-muted-foreground text-xs">{c.blocked_reason}</p>
        )}
      </CardContent>
    </Card>
  )
}

