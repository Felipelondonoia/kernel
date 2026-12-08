import { useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { CalendarPlus, DoorOpen, GraduationCap, ShieldAlert, UsersRound } from 'lucide-react'
import { useAuth } from '@/features/auth/use-auth'
import { useAcademicCatalog, useGroups, useTeachers } from '@/features/academic/api'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { cn, formatHours } from '@/lib/utils'
import type { ScheduleView } from '@/types/api'
import { useClassrooms, useSchedule } from './api'
import { ScheduleDialog, type ScheduleDraft } from './schedule-dialog'
import { WeeklyTimetable } from './weekly-timetable'

const VIEW_PARAM: Record<string, ScheduleView> = { grupo: 'group', docente: 'teacher', aula: 'classroom' }
const PARAM_OF: Record<ScheduleView, string> = { group: 'grupo', teacher: 'docente', classroom: 'aula' }
const TABS: { view: ScheduleView; label: string; icon: typeof UsersRound }[] = [
  { view: 'group', label: 'Grupo', icon: UsersRound },
  { view: 'teacher', label: 'Docente', icon: GraduationCap },
  { view: 'classroom', label: 'Aula', icon: DoorOpen },
]

export function SchedulesPage() {
  const { user, can } = useAuth()
  const ownOnly = !can('schedules.view')
  const [params, setParams] = useSearchParams()
  const catalog = useAcademicCatalog()
  const view: ScheduleView = ownOnly ? 'teacher' : (VIEW_PARAM[params.get('vista') ?? ''] ?? 'group')
  const periodId = params.get('periodo') ? Number(params.get('periodo')) : (catalog.data?.current_period_id ?? undefined)

  const groups = useGroups({ per_page: 100, sort: 'code', filter: { academic_period_id: periodId } })
  const teachers = useTeachers({ per_page: 100, sort: 'name', filter: { status: 'active' } }, !ownOnly)
  const classrooms = useClassrooms({ only_active: true })

  const options = useMemo(() => {
    if (view === 'group') return groups.data?.data.map((g) => ({ id: g.id, label: `${g.code} · ${g.academic_level.name} · ${g.shift.name}` })) ?? []
    if (view === 'teacher') return teachers.data?.data.map((t) => ({ id: t.id, label: t.full_name })) ?? []
    return classrooms.data?.data.map((c) => ({ id: c.id, label: `${c.name} · ${c.campus.name}` })) ?? []
  }, [view, groups.data, teachers.data, classrooms.data])

  const id = ownOnly ? (user?.teacher_id ?? undefined) : params.get('id') ? Number(params.get('id')) : options[0]?.id
  const schedule = useSchedule(view, id, periodId)
  const [draft, setDraft] = useState<ScheduleDraft | null>(null)
  const meta = schedule.data?.meta
  const editable = !!meta?.can_edit && view !== 'classroom'

  const setParam = (patch: Record<string, string | null>) => {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries(patch)) {
      if (v === null) next.delete(k)
      else next.set(k, v)
    }
    setParams(next, { replace: true })
  }

  const offerings = meta?.offerings ?? []
  const required = offerings.reduce((s, o) => s + o.weekly_hours, 0)
  const scheduled = offerings.reduce((s, o) => s + o.scheduled_hours, 0)

  return (
    <div className="space-y-6">
      <PageHeader
        title={ownOnly ? 'Mi horario' : 'Horarios'}
        description={meta ? `${meta.entity.label} · ${meta.period.name}${meta.entity.shift ? ` · Jornada ${meta.entity.shift.toLowerCase()}` : ''}` : 'Horario semanal por grupo, docente o aula.'}
        actions={editable && offerings.length > 0 ? <Button onClick={() => setDraft({})}><CalendarPlus /> Programar clase</Button> : undefined}
      />

      {!ownOnly && (
        <Card className="py-4">
          <CardContent className="flex flex-col gap-3 md:flex-row md:items-center">
            <div role="tablist" aria-label="Ver horario por" className="bg-muted inline-flex rounded-lg p-1">
              {TABS.map((t) => (
                <button
                  key={t.view}
                  role="tab"
                  aria-selected={view === t.view}
                  onClick={() => setParam({ vista: PARAM_OF[t.view], id: null })}
                  className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition', view === t.view ? 'bg-background shadow-xs' : 'text-muted-foreground hover:text-foreground')}
                >
                  <t.icon className="size-4" /> {t.label}
                </button>
              ))}
            </div>
            <Select value={id ? String(id) : ''} onValueChange={(v) => setParam({ vista: PARAM_OF[view], id: v })}>
              <SelectTrigger className="md:w-80" aria-label="Seleccionar"><SelectValue placeholder="Seleccione" /></SelectTrigger>
              <SelectContent>{options.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.label}</SelectItem>)}</SelectContent>
            </Select>
            <Select value={periodId ? String(periodId) : ''} onValueChange={(v) => setParam({ periodo: v, id: view === 'group' ? null : params.get('id') })}>
              <SelectTrigger className="md:ml-auto md:w-60" aria-label="Periodo académico"><SelectValue placeholder="Periodo" /></SelectTrigger>
              <SelectContent>{catalog.data?.academic_periods.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name} · {p.status_label}</SelectItem>)}</SelectContent>
            </Select>
          </CardContent>
        </Card>
      )}

      {!id && !schedule.isLoading ? (
        <EmptyState title={ownOnly ? 'Su cuenta no está vinculada a un perfil docente' : 'No hay elementos para mostrar en este periodo'} />
      ) : schedule.isError ? (
        <ErrorState error={schedule.error} onRetry={() => schedule.refetch()} />
      ) : !meta ? (
        <Skeleton className="h-[36rem] rounded-xl" />
      ) : (
        <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_18rem]">
          <div className={cn('min-w-0 space-y-2 transition-opacity', schedule.isPlaceholderData && 'pointer-events-none opacity-50')} aria-busy={schedule.isPlaceholderData}>
            <WeeklyTimetable
              blocks={schedule.data!.data}
              view={view}
              window={meta.window}
              availability={meta.availability}
              onBlockClick={editable || (meta.can_edit && view === 'classroom') ? (b) => setDraft({ block: b }) : undefined}
              onEmptyClick={editable ? (weekday, time) => setDraft({ weekday, start_time: time }) : undefined}
            />
            <p className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
              {editable && <span>Haga clic en un espacio libre para programar una clase, o en una clase para modificarla.</span>}
              <span className="inline-flex items-center gap-1"><ShieldAlert className="text-warning size-3.5" /> Excepción autorizada</span>
              {meta.availability?.length ? <span>Las franjas rayadas están fuera de la disponibilidad del docente.</span> : null}
              {meta.period.is_closed && <Badge variant="secondary">Periodo cerrado: solo consulta</Badge>}
            </p>
          </div>

          {meta.offerings && (
            <Card className="h-fit gap-3 py-5">
              <CardHeader className="px-5">
                <CardTitle className="text-base">Intensidad horaria</CardTitle>
                <CardDescription className="tabular-nums">
                  {formatHours(scheduled)} de {formatHours(required)} horas clase programadas
                  {view === 'teacher' && meta.entity.max_weekly_hours ? ` · máximo ${formatHours(meta.entity.max_weekly_hours)} h` : ''}
                </CardDescription>
              </CardHeader>
              <CardContent className="px-5">
                <ul className="grid gap-2.5">
                  {meta.offerings.map((o) => {
                    const done = o.scheduled_hours >= o.weekly_hours
                    return (
                      <li key={o.offering_id} className="grid gap-1">
                        <div className="flex items-baseline justify-between gap-2 text-sm">
                          <button
                            type="button"
                            disabled={!editable || done}
                            onClick={() => setDraft({ offering_id: o.offering_id })}
                            className="truncate text-left font-medium enabled:hover:underline disabled:cursor-default"
                            title={editable && !done ? 'Programar una clase de esta asignatura' : undefined}
                          >
                            {o.subject.name}{view === 'teacher' && o.group ? ` · ${o.group.code}` : ''}
                          </button>
                          <span className={cn('shrink-0 text-xs tabular-nums', done ? 'text-muted-foreground' : 'text-warning font-semibold')}>
                            {formatHours(o.scheduled_hours)}/{formatHours(o.weekly_hours)} h
                          </span>
                        </div>
                        <div className="bg-muted h-1 overflow-hidden rounded-full">
                          <div className={cn('h-full rounded-full', done ? 'bg-success' : 'bg-warning')} style={{ width: `${Math.min(100, (o.scheduled_hours / o.weekly_hours) * 100)}%` }} />
                        </div>
                        {view === 'group' && !o.teacher && <span className="text-muted-foreground text-xs">Sin docente asignado</span>}
                      </li>
                    )
                  })}
                </ul>
                {view === 'group' && can('groups.view') && (
                  <Button asChild variant="link" className="mt-3 h-auto p-0"><Link to={`/grupos/${meta.entity.id}`}>Ver grupo y docentes</Link></Button>
                )}
              </CardContent>
            </Card>
          )}
        </div>
      )}

      {meta && <ScheduleDialog draft={draft} onClose={() => setDraft(null)} meta={meta} classrooms={classrooms.data?.data ?? []} />}
    </div>
  )
}
