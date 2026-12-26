import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { AlertTriangle, Plus, Search } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { useCases } from './api'
import { CaseStatusBadge, TypeBadge } from './badges'
import { formatDate } from './labels'
import { Choice } from '@/components/common/choice'

const VIEWS = [
  ['active', 'Activos'],
  ['overdue', 'Con pasos vencidos'],
  ['mine', 'A mi cargo'],
  ['closed', 'Cerrados'],
  ['all', 'Todos'],
] as const
type View = (typeof VIEWS)[number][0]

/** Casos de convivencia visibles para el usuario. */
export function CasesPage() {
  const [params, setParams] = useSearchParams()
  const view = (VIEWS.find((v) => v[0] === params.get('vista'))?.[0] ?? 'active') as View
  const type = params.get('tipo') ?? 'all'
  const page = Number(params.get('pagina') ?? 1)
  const [term, setTerm] = useState(params.get('q') ?? '')
  const set = (patch: Record<string, string | undefined>) => {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries({ pagina: undefined, ...patch })) {
      if (v === undefined || v === '') next.delete(k)
      else next.set(k, v)
    }
    setParams(next, { replace: true })
  }
  const query = useCases({
    page,
    status: view === 'active' || view === 'overdue' || view === 'mine' ? 'active' : view === 'closed' ? 'closed' : undefined,
    overdue: view === 'overdue',
    mine: view === 'mine',
    situation_type: type === 'all' ? undefined : type,
    search: params.get('q') ?? undefined,
  })
  const meta = query.data?.meta
  const counts = meta?.counts
  const manager = meta?.can_manage ?? false

  return (
    <div className="space-y-6">
      <PageHeader
        title="Convivencia"
        description="Situaciones que afectan la convivencia escolar y su ruta de atención (Ley 1620 de 2013 y Decreto 1965 de 2013)."
        actions={meta?.can_create && <Button asChild><Link to="/convivencia/nuevo"><Plus /> Reportar situación</Link></Button>}
      />
      {manager && counts && counts.overdue > 0 && (
        <div role="status" className="border-destructive/40 bg-destructive/5 text-destructive flex items-center gap-2 rounded-md border px-4 py-3 text-sm">
          <AlertTriangle className="size-4 shrink-0" />
          {counts.overdue === 1 ? 'Hay 1 caso con pasos de la ruta vencidos.' : `Hay ${counts.overdue} casos con pasos de la ruta vencidos.`}
          <Button size="sm" variant="outline" className="ml-auto" onClick={() => set({ vista: 'overdue' })}>Ver</Button>
        </div>
      )}
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
        {manager ? (
          <div role="tablist" aria-label="Vista" className="bg-muted flex flex-wrap gap-1 rounded-lg p-1">
            {VIEWS.map(([key, label]) => (
              <button key={key} role="tab" aria-selected={view === key} onClick={() => set({ vista: key === 'active' ? undefined : key })}
                className={cn('rounded-md px-3 py-1.5 text-sm', view === key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>
                {label}
                {key === 'overdue' && counts ? ` (${counts.overdue})` : key === 'mine' && counts ? ` (${counts.mine})` : ''}
              </button>
            ))}
          </div>
        ) : (
          <Choice ariaLabel="Estado" className="w-44" value={view === 'closed' ? 'closed' : view === 'all' ? 'all' : 'active'} onChange={(v) => set({ vista: v === 'active' ? undefined : v })}
            options={[{ value: 'active', label: 'Activos' }, { value: 'closed', label: 'Cerrados' }, { value: 'all', label: 'Todos' }]} />
        )}
        <Choice ariaLabel="Tipo de situación" className="w-40" value={type} onChange={(v) => set({ tipo: v === 'all' ? undefined : v })}
          options={[{ value: 'all', label: 'Todos los tipos' }, { value: '1', label: 'Tipo I' }, { value: '2', label: 'Tipo II' }, { value: '3', label: 'Tipo III' }]} />
        <form className="relative lg:ml-auto lg:w-72" onSubmit={(e) => { e.preventDefault(); set({ q: term.trim() || undefined }) }}>
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar casos" placeholder="Código, título o estudiante" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} />
        </form>
      </div>
      <Card className="gap-0 py-0">
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : query.data && query.data.data.length === 0 ? (
          <EmptyState title="No hay casos con estos filtros" description={view === 'active' ? 'Las situaciones reportadas aparecerán aquí.' : undefined} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Caso</TableHead>
                <TableHead>Tipo</TableHead>
                <TableHead>Estudiantes</TableHead>
                <TableHead>Fecha</TableHead>
                <TableHead>Ruta</TableHead>
                <TableHead>Responsable</TableHead>
                <TableHead>Estado</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!query.data ? <TableSkeletonRows columns={7} /> : query.data.data.map((c) => (
                <TableRow key={c.id}>
                  <TableCell className="min-w-56 whitespace-normal">
                    <Link to={`/convivencia/${c.id}`} className="font-medium hover:underline">{c.title}</Link>
                    <div className="text-muted-foreground text-xs">{c.code} · {c.category_label}</div>
                  </TableCell>
                  <TableCell><TypeBadge type={c.situation_type} /></TableCell>
                  <TableCell className="max-w-64 min-w-40 text-sm whitespace-normal">{c.students.map((s) => s.name).join(', ')}</TableCell>
                  <TableCell className="text-sm whitespace-nowrap">{formatDate(c.occurred_on)}</TableCell>
                  <TableCell className="text-sm whitespace-nowrap">
                    {c.steps_done}/{c.steps_total}
                    {c.overdue_steps > 0 && <Badge variant="destructive" className="ml-2">{c.overdue_steps} vencido{c.overdue_steps > 1 ? 's' : ''}</Badge>}
                  </TableCell>
                  <TableCell className="text-sm whitespace-normal">{c.responsible ?? <span className="text-muted-foreground">Sin asignar</span>}</TableCell>
                  <TableCell><CaseStatusBadge status={c.status} label={c.status_label} /></TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        <Pagination meta={meta} onPageChange={(p) => set({ pagina: p > 1 ? String(p) : undefined })} />
      </Card>
    </div>
  )
}
