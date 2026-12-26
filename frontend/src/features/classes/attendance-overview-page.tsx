import { Link, useSearchParams } from 'react-router'
import { CircleCheck, CircleDashed } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useAttendanceOverview } from './api'
import { DateNavigator } from './class-widgets'
import { longDate } from './labels'

/** Coordinación: todas las clases del día y si su asistencia ya se tomó. */
export function AttendanceOverviewPage() {
  const [params, setParams] = useSearchParams()
  const query = useAttendanceOverview(params.get('fecha') ?? undefined)
  const d = query.data
  const setDate = (v: string | undefined) => setParams(v ? { fecha: v } : {}, { replace: true })
  const pending = d ? d.totals.classes - d.totals.taken : 0

  return (
    <div className="space-y-6">
      <PageHeader title="Asistencia" description="Clases del día en toda la institución y el estado de su asistencia." />
      {d && <DateNavigator date={d.date} today={d.today} onChange={setDate} />}
      {d && (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Stat label="Clases programadas" value={d.totals.classes} />
          <Stat label="Con asistencia" value={d.totals.taken} hint={d.totals.classes ? `${Math.round((100 * d.totals.taken) / d.totals.classes)} %` : undefined} />
          <Stat label="Ausencias" value={d.totals.absent} />
          <Stat label="Llegadas tarde" value={d.totals.late} />
        </div>
      )}
      <Card className="gap-0 py-0">
        <CardHeader className="border-b py-4">
          <CardTitle className="text-base">{d ? <span className="first-letter:uppercase inline-block">{longDate(d.date, true)}</span> : 'Clases'}</CardTitle>
          {d && d.is_past_or_today && pending > 0 && <CardDescription>{pending === 1 ? '1 clase sin asistencia' : `${pending} clases sin asistencia`}.</CardDescription>}
        </CardHeader>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : d && d.classes.length === 0 ? (
          <EmptyState
            title="No hay clases programadas este día"
            action={
              <div className="flex flex-wrap justify-center gap-2">
                {d.previous_class_date && <Button variant="outline" onClick={() => setDate(d.previous_class_date!)}>Ir al {longDate(d.previous_class_date)}</Button>}
                {d.next_class_date && <Button variant="outline" onClick={() => setDate(d.next_class_date!)}>Ir al {longDate(d.next_class_date)}</Button>}
              </div>
            }
          />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Hora</TableHead>
                <TableHead>Grupo</TableHead>
                <TableHead>Asignatura</TableHead>
                <TableHead>Docente</TableHead>
                <TableHead>Asistencia</TableHead>
                <TableHead className="text-right">Ausentes</TableHead>
                <TableHead className="text-right">Tarde</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!d ? <TableSkeletonRows columns={7} /> : d.classes.map((c) => (
                <TableRow key={c.schedule_id}>
                  <TableCell className="tabular-nums">{c.start_time}</TableCell>
                  <TableCell>{c.offering.group?.code}</TableCell>
                  <TableCell>{c.session_id ? <Link className="text-primary underline-offset-2 hover:underline" to={`/mis-clases/clase/${c.session_id}`}>{c.offering.subject.name}</Link> : c.offering.subject.name}</TableCell>
                  <TableCell className="text-muted-foreground">{c.offering.teacher ?? 'Sin docente'}</TableCell>
                  <TableCell>
                    {c.attendance_taken ? <Badge variant="success"><CircleCheck /> Tomada</Badge> : d.is_past_or_today ? <Badge variant="outline" className="text-amber-700 dark:text-amber-300"><CircleDashed /> Pendiente</Badge> : <span className="text-muted-foreground text-xs">Próxima</span>}
                  </TableCell>
                  <TableCell className="text-right tabular-nums">{c.attendance_taken ? c.absent : '—'}</TableCell>
                  <TableCell className="text-right tabular-nums">{c.attendance_taken ? c.late : '—'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </Card>
    </div>
  )
}

function Stat({ label, value, hint }: { label: string; value: number; hint?: string }) {
  return (
    <Card className="gap-1 py-4">
      <CardContent className="px-4">
        <p className="text-muted-foreground text-sm">{label}</p>
        <p className="text-2xl font-semibold tabular-nums">{value}{hint && <span className="text-muted-foreground ml-2 text-sm font-normal">{hint}</span>}</p>
      </CardContent>
    </Card>
  )
}
