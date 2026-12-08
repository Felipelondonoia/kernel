import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { ClipboardCheck, Inbox, Lock, Settings2 } from 'lucide-react'
import { useAuth } from '@/features/auth/use-auth'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { useGradebookOfferings, useGradingConfig } from './api'
import type { OfferingProgress } from './types'

function ProgressCell({ p, closed }: { p?: OfferingProgress; closed: boolean }) {
  if (!p || p.assessments === 0) return <span className="text-muted-foreground text-xs">Sin actividades</span>
  const pct = p.expected > 0 ? Math.round((p.graded / p.expected) * 100) : 0
  const weightsOk = Math.abs(p.weight_total - 100) < 0.01
  return (
    <div className="min-w-28 space-y-1" title={`${p.graded} de ${p.expected} notas · actividades al ${p.weight_total} %`}>
      <div className="flex items-center justify-between gap-2 text-xs">
        <span className="tabular-nums">{pct} %</span>
        {closed ? <Lock className="text-muted-foreground size-3" aria-label="Corte cerrado" /> : !weightsOk && <span className="text-amber-700 dark:text-amber-300">{p.weight_total} %</span>}
      </div>
      <div className="bg-muted h-1.5 overflow-hidden rounded-full">
        <div className={cn('h-full rounded-full', pct === 100 && weightsOk ? 'bg-success' : 'bg-primary')} style={{ width: `${pct}%` }} />
      </div>
    </div>
  )
}

export function GradesPage() {
  const { can } = useAuth()
  const query = useGradebookOfferings()
  const config = useGradingConfig()
  const [search, setSearch] = useState('')
  const data = query.data
  const rows = useMemo(() => {
    const term = search.trim().toLowerCase()
    return (data?.offerings ?? []).filter((o) => !term || `${o.subject.name} ${o.group?.code ?? ''} ${o.teacher?.name ?? ''}`.toLowerCase().includes(term))
  }, [data, search])
  const cortes = data?.assessment_periods ?? []

  return (
    <div className="space-y-6">
      <PageHeader
        title="Calificaciones"
        description={data ? `${data.academic_period.name} · planillas de notas por asignatura y corte.` : 'Planillas de notas por asignatura y corte.'}
        actions={
          <div className="flex flex-wrap gap-2">
            {(config.data?.can_approve || can('grades.create')) && (
              <Button variant="outline" asChild>
                <Link to="/calificaciones/solicitudes">
                  <Inbox /> {config.data?.can_approve ? 'Solicitudes' : 'Mis solicitudes'}
                  {(config.data?.pending_change_requests ?? 0) > 0 && <Badge className="ml-1">{config.data?.pending_change_requests}</Badge>}
                </Link>
              </Button>
            )}
            {(config.data?.can_close || config.data?.can_configure) && (
              <Button variant="outline" asChild>
                <Link to="/calificaciones/cortes">
                  <Settings2 /> Cortes y cierre
                </Link>
              </Button>
            )}
          </div>
        }
      />
      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-2 border-b p-4 md:flex-row md:items-center md:justify-between">
          <Input type="search" placeholder="Buscar asignatura, grupo o docente…" aria-label="Buscar planillas" value={search} onChange={(e) => setSearch(e.target.value)} className="md:max-w-xs" />
          <p className="text-muted-foreground text-xs">El avance muestra las notas registradas frente a las esperadas en cada corte.</p>
        </div>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Grupo</TableHead>
                <TableHead>Asignatura</TableHead>
                <TableHead className="hidden lg:table-cell">Docente</TableHead>
                <TableHead className="text-right">Estudiantes</TableHead>
                {cortes.map((c) => (
                  <TableHead key={c.id} className="hidden md:table-cell">
                    {c.name.replace(' corte', '')}
                  </TableHead>
                ))}
                <TableHead className="w-0" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isPending && <TableSkeletonRows columns={5 + cortes.length} />}
              {rows.map((o) => (
                <TableRow key={o.id}>
                  <TableCell className="font-medium">{o.group?.code}</TableCell>
                  <TableCell>
                    <div>{o.subject.name}</div>
                    <div className="text-muted-foreground text-xs">{o.subject.code}</div>
                  </TableCell>
                  <TableCell className="hidden lg:table-cell">{o.teacher?.name ?? <span className="text-muted-foreground">Sin docente</span>}</TableCell>
                  <TableCell className="text-right tabular-nums">{o.students_count}</TableCell>
                  {cortes.map((c) => (
                    <TableCell key={c.id} className="hidden md:table-cell">
                      <ProgressCell p={o.progress.find((p) => p.assessment_period_id === c.id)} closed={c.status === 'closed'} />
                    </TableCell>
                  ))}
                  <TableCell>
                    <Button size="sm" variant={o.is_mine ? 'default' : 'outline'} asChild>
                      <Link to={`/calificaciones/${o.id}`} aria-label={`Abrir planilla de ${o.subject.name} ${o.group?.code ?? ''}`}>
                        <ClipboardCheck /> {o.is_mine ? 'Calificar' : 'Ver'}
                      </Link>
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        {query.isSuccess && rows.length === 0 && (
          <EmptyState title="No hay planillas" description={search ? 'Ninguna asignatura coincide con la búsqueda.' : 'No tiene asignaturas asignadas como docente titular en el periodo actual.'} />
        )}
      </Card>
    </div>
  )
}
