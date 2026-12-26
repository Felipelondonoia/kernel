import { EmptyState, ErrorState } from '@/components/common/states'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { useStudentAttendance } from './api'
import { STATUS_STYLES, longDate } from './labels'

/** Pestaña «Asistencia» de la ficha del estudiante. */
export function StudentAttendanceTab({ studentId }: { studentId: number }) {
  const q = useStudentAttendance(studentId)
  if (q.isLoading) return <Skeleton className="h-64 rounded-xl" />
  if (q.isError || !q.data) return <ErrorState error={q.error} onRetry={() => q.refetch()} />
  const d = q.data
  if (d.totals.sessions === 0) return <Card><EmptyState title="Sin asistencia registrada" description={`Aún no hay clases con asistencia en ${d.academic_period.name}.`} /></Card>
  const rate = (r: number | null) => (r == null ? '—' : `${r.toLocaleString('es-CO')} %`)

  return (
    <div className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-4">
        {[['Asistencia', rate(d.totals.attendance_rate)], ['Ausencias', d.totals.absent], ['Llegadas tarde', d.totals.late], ['Excusas', d.totals.excused]].map(([l, v]) => (
          <Card key={l} className="gap-1 py-4"><CardContent className="px-4"><p className="text-muted-foreground text-sm">{l}</p><p className="text-2xl font-semibold tabular-nums">{v}</p></CardContent></Card>
        ))}
      </div>
      <Card className="gap-0 py-0">
        <CardHeader className="border-b py-4"><CardTitle className="text-base">Por asignatura</CardTitle><CardDescription>{d.academic_period.name} · {d.totals.sessions} registros de clase.</CardDescription></CardHeader>
        <Table>
          <TableHeader><TableRow><TableHead>Asignatura</TableHead><TableHead className="text-right">Clases</TableHead><TableHead className="text-right">Ausencias</TableHead><TableHead className="text-right">Tarde</TableHead><TableHead className="text-right">Excusas</TableHead><TableHead className="text-right">Asistencia</TableHead></TableRow></TableHeader>
          <TableBody>
            {d.by_subject.map((s) => (
              <TableRow key={s.subject}>
                <TableCell>{s.subject}</TableCell>
                <TableCell className="text-right tabular-nums">{s.sessions}</TableCell>
                <TableCell className="text-right tabular-nums">{s.absent}</TableCell>
                <TableCell className="text-right tabular-nums">{s.late}</TableCell>
                <TableCell className="text-right tabular-nums">{s.excused}</TableCell>
                <TableCell className={cn('text-right tabular-nums', (s.attendance_rate ?? 100) < 85 && 'text-destructive font-medium')}>{rate(s.attendance_rate)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </Card>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader><CardTitle className="text-base">Ausencias y llegadas tarde</CardTitle></CardHeader>
          <CardContent>
            {d.events.length === 0 ? <p className="text-muted-foreground text-sm">Sin ausencias ni llegadas tarde.</p> : (
              <ul className="divide-y text-sm">
                {d.events.map((e, i) => (
                  <li key={i} className="flex items-center justify-between gap-3 py-2">
                    <span><span className="first-letter:uppercase inline-block">{longDate(e.date)}</span> · {e.subject}{e.note && <span className="text-muted-foreground block text-xs">{e.note}</span>}</span>
                    <span className={cn('rounded border px-2 py-0.5 text-xs', STATUS_STYLES[e.status])}>{e.label}</span>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Novedades de clase</CardTitle></CardHeader>
          <CardContent>
            {d.notes.length === 0 ? <p className="text-muted-foreground text-sm">Sin novedades registradas.</p> : (
              <ul className="divide-y text-sm">
                {d.notes.map((n) => (
                  <li key={n.id} className="py-2">
                    <span className={cn('font-medium', n.tone === 'positive' && 'text-success', n.tone === 'negative' && 'text-destructive')}>{n.label}</span> · {n.subject}
                    <span className="text-muted-foreground block text-xs"><span className="first-letter:uppercase inline-block">{longDate(n.date)}</span>{n.author && ` · ${n.author}`}{n.description && ` · ${n.description}`}</span>
                  </li>
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
