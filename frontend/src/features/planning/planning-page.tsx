import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { NotebookPen } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatWeight } from '@/features/grades/grade-logic'
import { cn } from '@/lib/utils'
import { usePlanningOverview } from './api'
import { STATUS_CLASSES, STATUS_LABELS } from './status'
import { StatusBadge } from './status-badge'
import type { OverviewRow, PlanStatusOrNone } from './types'

const ORDER: PlanStatusOrNone[] = ['submitted', 'returned', 'draft', 'none', 'approved']
const dateTime = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })

export function PlanningPage() {
  const [params, setParams] = useSearchParams()
  const corteParam = Number(params.get('corte')) || null
  const status = params.get('estado') ?? ''
  const [search, setSearch] = useState('')
  const query = usePlanningOverview({ assessment_period_id: corteParam, status, search: search.trim() })
  const data = query.data
  const corteId = data?.assessment_period_id ?? null
  const corte = data?.assessment_periods.find((c) => c.id === corteId)
  const total = data ? Object.values(data.counts).reduce((a, b) => a + b, 0) : 0

  const set = (k: string, v: string | null) => {
    const next = new URLSearchParams(params)
    if (v) next.set(k, v)
    else next.delete(k)
    setParams(next, { replace: true })
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Planeación"
        description={data?.all ? 'Avance de la planeación de cada asignatura por corte. Las actividades planeadas forman la planilla de notas.' : 'Planee cada asignatura por corte. Las actividades que planee aparecen solas en la planilla de notas.'}
      />

      {data && (
        <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Corte">
          {data.assessment_periods.map((c) => (
            <Button key={c.id} role="tab" aria-selected={c.id === corteId} size="sm" variant={c.id === corteId ? 'default' : 'outline'} onClick={() => set('corte', String(c.id))}>
              {c.name}
              {c.status === 'closed' && <span className="text-[10px] opacity-70">· cerrado</span>}
            </Button>
          ))}
        </div>
      )}

      {data && (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {ORDER.map((s) => (
            <button
              key={s}
              type="button"
              aria-pressed={status === s}
              onClick={() => set('estado', status === s ? null : s)}
              className={cn('bg-card hover:border-primary/50 rounded-xl border p-3 text-left transition-colors', status === s && 'border-primary ring-primary/30 ring-2')}
            >
              <div className="text-2xl font-semibold tabular-nums">{data.counts[s]}</div>
              <div className="text-muted-foreground text-xs">{STATUS_LABELS[s]}{total > 0 && ` · ${Math.round((data.counts[s] / total) * 100)} %`}</div>
            </button>
          ))}
        </div>
      )}

      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-2 border-b p-4 md:flex-row md:items-center md:justify-between">
          <Input type="search" placeholder={data?.all ? 'Buscar asignatura o docente…' : 'Buscar asignatura…'} aria-label="Buscar planeaciones" value={search} onChange={(e) => setSearch(e.target.value)} className="md:max-w-xs" />
          {corte && <p className="text-muted-foreground text-xs">{corte.name}: {shortDate(corte.starts_on)} a {shortDate(corte.ends_on)}{status && ` · filtrado por «${STATUS_LABELS[status as PlanStatusOrNone]}»`}</p>}
        </div>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Grupo</TableHead>
                <TableHead>Asignatura</TableHead>
                {data?.all && <TableHead className="hidden lg:table-cell">Docente</TableHead>}
                <TableHead>Estado</TableHead>
                <TableHead className="hidden md:table-cell">Cortes</TableHead>
                <TableHead className="hidden text-right sm:table-cell">Unidades</TableHead>
                <TableHead className="hidden text-right sm:table-cell">Actividades</TableHead>
                <TableHead className="hidden xl:table-cell">Actualizado</TableHead>
                <TableHead className="w-0" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isPending && <TableSkeletonRows columns={8} />}
              {data?.rows.map((r) => <Row key={r.offering.id} row={r} corteId={corteId} all={data.all} canReview={data.can_review} cortes={data.assessment_periods.map((c) => c.id)} />)}
            </TableBody>
          </Table>
        )}
        {query.isSuccess && data?.rows.length === 0 && (
          <EmptyState
            title="No hay asignaturas"
            description={status || search ? 'Ninguna asignatura coincide con el filtro.' : 'No tiene asignaturas asignadas como docente titular en el periodo actual.'}
          />
        )}
      </Card>
    </div>
  )
}

function Row({ row, corteId, all, canReview, cortes }: { row: OverviewRow; corteId: number | null; all: boolean; canReview: boolean; cortes: number[] }) {
  const s: PlanStatusOrNone = row.plan?.status ?? 'none'
  const o = row.offering
  const weightOk = Math.abs(row.activities.weight - 100) < 0.01
  const label = all ? (canReview && s === 'submitted' ? 'Revisar' : 'Ver') : s === 'none' ? 'Planear' : 'Abrir'
  return (
    <TableRow>
      <TableCell className="font-medium">{o.group?.code}</TableCell>
      <TableCell>{o.subject.name}</TableCell>
      {all && <TableCell className="hidden lg:table-cell">{o.teacher?.name ?? <span className="text-muted-foreground">Sin docente</span>}</TableCell>}
      <TableCell><StatusBadge status={s} /></TableCell>
      <TableCell className="hidden md:table-cell">
        <div className="flex gap-1" aria-label="Estado por corte">
          {cortes.map((id, i) => (
            <Link
              key={id}
              to={`/planeacion/${o.id}/${id}`}
              title={`Corte ${i + 1}: ${STATUS_LABELS[row.statuses[id] ?? 'none']}`}
              className={cn('flex size-6 items-center justify-center rounded-md border text-[11px] font-medium', STATUS_CLASSES[row.statuses[id] ?? 'none'], id === corteId && 'ring-primary/40 ring-2')}
            >
              {i + 1}
            </Link>
          ))}
        </div>
      </TableCell>
      <TableCell className="hidden text-right tabular-nums sm:table-cell">{row.plan?.units ?? '—'}</TableCell>
      <TableCell className="hidden text-right sm:table-cell">
        <span className="tabular-nums">{row.activities.count}</span>
        <span className={cn('ml-1 text-xs', weightOk ? 'text-muted-foreground' : 'text-amber-700 dark:text-amber-300')}>({formatWeight(row.activities.weight)})</span>
      </TableCell>
      <TableCell className="text-muted-foreground hidden text-xs xl:table-cell">{row.plan ? dateTime.format(new Date(row.plan.updated_at)) : '—'}</TableCell>
      <TableCell>
        <Button size="sm" variant={label === 'Ver' || label === 'Abrir' ? 'outline' : 'default'} asChild>
          <Link to={`/planeacion/${o.id}/${corteId}`} aria-label={`${label} plan de ${o.subject.name} ${o.group?.code ?? ''}`}>
            <NotebookPen /> {label}
          </Link>
        </Button>
      </TableCell>
    </TableRow>
  )
}

function shortDate(d: string) {
  return new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short' }).format(new Date(`${d}T12:00:00`))
}
