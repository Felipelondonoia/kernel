import { Link, useSearchParams } from 'react-router'
import { BookOpen, CalendarClock, CalendarDays, ChevronLeft, ChevronRight, ClipboardCheck, Megaphone, NotebookPen, Sparkles } from 'lucide-react'
import type { ReactNode } from 'react'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useMyStudents, useWeeklySummary } from './api'
import { longDate, shortDate, timeOf } from './format'
import type { WeeklySummary } from './types'

export function WeeklySummaryPage() {
  const [params, setParams] = useSearchParams()
  const kids = useMyStudents(true)
  const studentId = Number(params.get('estudiante')) || kids.data?.[0]?.id
  const week = params.get('semana') ?? undefined
  const summary = useWeeklySummary(studentId, week)
  const set = (patch: Record<string, string | undefined>) => {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries(patch)) {
      if (v) next.set(k, v)
      else next.delete(k)
    }
    setParams(next, { replace: true })
  }
  const s = summary.data

  return (
    <div className="space-y-6">
      <PageHeader title="Resumen semanal" description="Lo importante de la semana en un solo lugar: asistencia, novedades, tareas, notas y fechas." />
      {kids.data && kids.data.length > 1 && (
        <div role="tablist" aria-label="Estudiante" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
          {kids.data.map((k) => (
            <button key={k.id} role="tab" aria-selected={studentId === k.id} onClick={() => set({ estudiante: String(k.id) })}
              className={cn('rounded-md px-3 py-1.5 text-sm', studentId === k.id ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>
              {k.full_name.split(' ')[0]}{k.enrollment?.group ? ` · ${k.enrollment.group.code}` : ''}
            </button>
          ))}
        </div>
      )}
      {kids.data?.length === 0 && <Card><EmptyState title="No hay estudiantes vinculados a su cuenta" /></Card>}
      {summary.isError && <ErrorState error={summary.error} onRetry={() => summary.refetch()} />}
      {studentId && !s && !summary.isError && <Skeleton className="h-96" />}
      {s && (
        <>
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="icon" aria-label="Semana anterior" onClick={() => set({ semana: s.week.previous })}><ChevronLeft /></Button>
            <h2 className="text-base font-semibold" aria-live="polite">Semana del {shortDate(s.week.start)} al {shortDate(s.week.end)}</h2>
            <Button variant="outline" size="icon" aria-label="Semana siguiente" disabled={!s.week.next} onClick={() => s.week.next && set({ semana: s.week.next })}><ChevronRight /></Button>
            {!s.week.is_current && week && <Button variant="ghost" onClick={() => set({ semana: undefined })}>Última semana</Button>}
            <span className="text-muted-foreground ml-auto text-sm">{s.student.name}{s.student.group ? ` · ${s.student.group}` : ''}</span>
          </div>
          <Highlights s={s} />
          <div className="grid gap-4 lg:grid-cols-2">
            <Section icon={<ClipboardCheck />} title="Asistencia" link={`/estudiantes/${s.student.id}?tab=asistencia`}>
              {s.attendance.classes === 0 ? <Muted>No hubo clases registradas esta semana.</Muted> : (
                <>
                  <p className="text-sm">Asistió a <b>{s.attendance.present + s.attendance.late}</b> de {s.attendance.classes} clases
                    {s.attendance.excused > 0 && `, con ${s.attendance.excused} ausencias excusadas`}.</p>
                  {s.attendance.incidents.length > 0 && (
                    <ul className="mt-2 space-y-1 text-sm">
                      {s.attendance.incidents.map((i, n) => (
                        <li key={n} className="flex gap-2"><span className="text-muted-foreground w-20 shrink-0">{shortDate(i.date)}</span>
                          <span className="flex-1">{i.subject}</span>
                          <Badge variant="outline" className={cn(i.status === 'absent' && 'border-amber-500/50 text-amber-700 dark:text-amber-400')}>{i.label}</Badge></li>
                      ))}
                    </ul>
                  )}
                </>
              )}
            </Section>
            <Section icon={<Sparkles />} title="Novedades en clase">
              {s.notes.items.length === 0 ? <Muted>Sin novedades registradas.</Muted> : (
                <ul className="space-y-1 text-sm">
                  {s.notes.items.map((n, i) => (
                    <li key={i} className="flex gap-2"><span className="text-muted-foreground w-20 shrink-0">{shortDate(n.date)}</span>
                      <span className="flex-1">{n.label} <span className="text-muted-foreground">· {n.subject}</span></span>
                      <span className={cn('size-2 shrink-0 self-center rounded-full', n.tone === 'positive' ? 'bg-emerald-500' : n.tone === 'negative' ? 'bg-amber-500' : 'bg-muted-foreground/40')} aria-hidden /></li>
                  ))}
                </ul>
              )}
            </Section>
            <Section icon={<BookOpen />} title="Tareas">
              {s.homework.length === 0 ? <Muted>No hay tareas registradas para estos días.</Muted> : (
                <ul className="space-y-2 text-sm">
                  {s.homework.map((h, i) => (
                    <li key={i}><span className="font-medium">{h.subject}</span>{h.due_on && <span className="text-muted-foreground"> · entrega {longDate(h.due_on)}</span>}
                      <span className="block whitespace-pre-wrap">{h.text}</span></li>
                  ))}
                </ul>
              )}
            </Section>
            <Section icon={<NotebookPen />} title="Notas" link={`/estudiantes/${s.student.id}?tab=notas`}>
              {s.grades.published.map((g) => (
                <p key={g.name} className="text-sm">Se publicaron las notas del <b>{g.name}</b>{g.average !== null && <>: promedio <b>{g.average.toFixed(1).replace('.', ',')}</b> en {g.subjects} asignaturas</>}.</p>
              ))}
              {s.grades.current && <Muted>Las notas del {s.grades.current.name} se publican al cierre del corte ({longDate(s.grades.current.ends_on)}).</Muted>}
              {!s.grades.published.length && !s.grades.current && <Muted>No hay notas nuevas esta semana.</Muted>}
            </Section>
            {s.citations.length > 0 && (
              <Section icon={<CalendarClock />} title="Citaciones" link={`/estudiantes/${s.student.id}?tab=convivencia`}>
                <ul className="space-y-1 text-sm">
                  {s.citations.map((c, i) => <li key={i}><span className="first-letter:uppercase">{longDate(c.scheduled_at)}</span>, {timeOf(c.scheduled_at)} · {c.place}</li>)}
                </ul>
              </Section>
            )}
            <Section icon={<CalendarDays />} title="Próximas fechas" link="/agenda">
              {s.events.length === 0 ? <Muted>Sin eventos en las próximas semanas.</Muted> : (
                <ul className="space-y-1 text-sm">
                  {s.events.map((e) => <li key={e.id} className="flex gap-2"><span className="text-muted-foreground w-20 shrink-0">{shortDate(e.starts_at)}</span><span>{e.title}</span></li>)}
                </ul>
              )}
            </Section>
            {s.unread_announcements.length > 0 && (
              <Section icon={<Megaphone />} title="Circulares sin leer" link="/circulares">
                <ul className="space-y-1 text-sm">{s.unread_announcements.map((a) => <li key={a.id}><Link className="hover:underline" to={`/circulares/${a.id}`}>{a.title}</Link></li>)}</ul>
              </Section>
            )}
          </div>
        </>
      )}
    </div>
  )
}

function Highlights({ s }: { s: WeeklySummary }) {
  const items: [string, string][] = [
    [s.attendance.rate === null ? '—' : `${s.attendance.rate} %`, 'asistencia'],
    [String(s.attendance.absent), s.attendance.absent === 1 ? 'ausencia' : 'ausencias'],
    [String(s.notes.positive), s.notes.positive === 1 ? 'novedad positiva' : 'novedades positivas'],
    [String(s.homework.length), s.homework.length === 1 ? 'tarea' : 'tareas'],
  ]
  return (
    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
      {items.map(([v, l]) => (
        <Card key={l} className="gap-0 px-4 py-3"><p className="text-2xl font-semibold">{v}</p><p className="text-muted-foreground text-xs">{l}</p></Card>
      ))}
    </div>
  )
}

function Section({ icon, title, link, children }: { icon: ReactNode; title: string; link?: string; children: ReactNode }) {
  return (
    <Card className="gap-3">
      <CardHeader className="flex flex-row items-center gap-2">
        <span className="text-muted-foreground [&_svg]:size-4">{icon}</span>
        <CardTitle className="text-base">{title}</CardTitle>
        {link && <Link to={link} className="text-primary ml-auto text-xs hover:underline">Ver más</Link>}
      </CardHeader>
      <CardContent className="space-y-1">{children}</CardContent>
    </Card>
  )
}

function Muted({ children }: { children: ReactNode }) {
  return <p className="text-muted-foreground text-sm">{children}</p>
}
