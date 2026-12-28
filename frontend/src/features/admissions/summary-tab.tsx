import { AlertTriangle, CalendarRange, CheckCircle2, ExternalLink } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { seatTone } from './logic'
import type { Overview } from './types'

/** Tablero de secretaría: cupos por grado, avance de renovaciones y embudo de aspirantes. */
export function SummaryTab({ o, onGo }: { o: Overview; onGo: (view: string) => void }) {
  const s = o.setup
  if (!s.target) {
    return <Card><CardContent className="text-sm">No hay un año lectivo siguiente creado. Créelo en Estructura académica para empezar la matrícula.</CardContent></Card>
  }
  const r = o.renewals
  const a = o.applicants
  const renewTotal = Object.values(r).reduce((x, y) => x + y, 0)
  const answered = (r.confirmed ?? 0) + (r.declined ?? 0) + (r.enrolled ?? 0) + (r.graduated ?? 0)
  const stat = (label: string, value: number | string, hint?: string, tone?: string) => (
    <Card className="gap-1 py-4">
      <CardContent>
        <div className="text-muted-foreground text-xs">{label}</div>
        <div className={cn('text-2xl font-semibold tabular-nums', tone)}>{value}</div>
        {hint && <div className="text-muted-foreground text-xs">{hint}</div>}
      </CardContent>
    </Card>
  )
  const totals = o.seats.reduce((acc, x) => ({ capacity: acc.capacity + x.capacity, free: acc.free + Math.max(0, x.free) }), { capacity: 0, free: 0 })

  return (
    <div className="space-y-4">
      {!s.ready && (
        <Card className="border-amber-300 dark:border-amber-800">
          <CardContent className="flex flex-wrap items-center gap-3 text-sm">
            <AlertTriangle className="size-5 text-amber-600" />
            <span className="flex-1">El {s.target.name.toLowerCase()} aún no tiene grupos ni asignaturas. Prepárelo copiando la estructura del {s.source?.name.toLowerCase()}.</span>
            {o.can.setup && <Button size="sm" onClick={() => onGo('configuracion')}>Preparar el año</Button>}
          </CardContent>
        </Card>
      )}
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
        {stat('Cupos libres', totals.free, `de ${totals.capacity} en ${o.seats.reduce((x, y) => x + y.groups, 0)} grupos`)}
        {stat('Renovaciones respondidas', `${answered}/${renewTotal}`, `${r.pending ?? 0} esperan a la familia`)}
        {stat('Antiguos matriculados', r.enrolled ?? 0, `${r.confirmed ?? 0} confirmados por matricular`)}
        {stat('Aspirantes en proceso', (a.submitted ?? 0) + (a.interview ?? 0), `${a.waitlisted ?? 0} en lista de espera`)}
        {stat('Nuevos admitidos', (a.admitted ?? 0) + (a.enrolled ?? 0), `${a.enrolled ?? 0} ya matriculados`, 'text-emerald-700 dark:text-emerald-300')}
      </div>
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Cupos por grado · {s.target.name}</CardTitle>
          <CardDescription>Cupo de los grupos menos los antiguos que renuevan (o no han respondido) y los nuevos admitidos.</CardDescription>
        </CardHeader>
        <CardContent className="overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Grado</TableHead>
                <TableHead className="text-right">Grupos</TableHead>
                <TableHead className="text-right">Cupo</TableHead>
                <TableHead className="text-right">Antiguos</TableHead>
                <TableHead className="text-right">Nuevos</TableHead>
                <TableHead className="text-right">Lista de espera</TableHead>
                <TableHead className="w-48">Libres</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {o.seats.map((x) => {
                const old = x.renewals.pending + x.renewals.confirmed + x.renewals.enrolled
                const nw = x.applicants.admitted + x.applicants.enrolled
                const used = x.capacity ? Math.min(100, Math.round(((x.capacity - Math.max(0, x.free)) / x.capacity) * 100)) : 100
                const tone = seatTone(x.free, x.capacity)
                return (
                  <TableRow key={x.level_id} data-level={x.level}>
                    <TableCell className="font-medium">{x.level}</TableCell>
                    <TableCell className="text-right tabular-nums">{x.groups}</TableCell>
                    <TableCell className="text-right tabular-nums">{x.capacity}</TableCell>
                    <TableCell className="text-right tabular-nums" title={`${x.renewals.enrolled} matriculados · ${x.renewals.confirmed} confirmados · ${x.renewals.pending} sin responder`}>{old}</TableCell>
                    <TableCell className="text-right tabular-nums">{nw}</TableCell>
                    <TableCell className="text-right tabular-nums">{x.applicants.waitlisted}</TableCell>
                    <TableCell>
                      <div className="flex items-center gap-2">
                        <div className="bg-muted h-2 flex-1 overflow-hidden rounded-full" aria-hidden>
                          <div className={cn('h-full rounded-full', tone === 'none' ? 'bg-rose-500' : tone === 'low' ? 'bg-amber-500' : 'bg-primary')} style={{ width: `${used}%` }} />
                        </div>
                        <span className={cn('w-16 text-right text-sm tabular-nums', tone === 'none' && 'text-destructive font-medium')}>{x.free <= 0 ? 'Sin cupo' : x.free}</span>
                      </div>
                    </TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
          {o.seats.length === 0 && <p className="text-muted-foreground py-6 text-center text-sm">Sin grupos en el año siguiente.</p>}
        </CardContent>
      </Card>
      <div className="grid gap-3 md:grid-cols-2">
        <Card>
          <CardHeader><CardTitle className="flex items-center gap-2 text-base"><CalendarRange className="size-4" /> Pre-inscripción en línea</CardTitle></CardHeader>
          <CardContent className="space-y-2 text-sm">
            <div>{o.settings.open ? <Badge className="border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"><CheckCircle2 /> Abierta</Badge> : <Badge variant="outline">Cerrada</Badge>}</div>
            <p className="text-muted-foreground break-all">{o.public_url}</p>
            <div className="flex gap-2">
              <Button size="sm" variant="outline" asChild><a href={o.public_url} target="_blank" rel="noreferrer"><ExternalLink /> Abrir el formulario</a></Button>
              <Button size="sm" variant="ghost" onClick={() => onGo('aspirantes')}>Ver aspirantes</Button>
            </div>
          </CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle className="text-base">Renovación de antiguos</CardTitle></CardHeader>
          <CardContent className="space-y-2 text-sm">
            <p>{renewTotal === 0 ? 'Aún no se ha generado la renovación. Hágalo después de la comisión de evaluación.' : `${r.pending ?? 0} familias no han respondido y ${r.declined ?? 0} no continúan. ${r.graduated ?? 0} estudiantes se gradúan.`}</p>
            <Button size="sm" variant="outline" onClick={() => onGo('renovaciones')}>Ir a renovaciones</Button>
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
