import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { Download, ExternalLink, FolderOpen, ListChecks, Plus, Search } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { openResource, useLibrary, useResourceOptions, type LibraryFilters } from './api'
import { BankTab } from './bank-tab'
import { FORMAT } from './logic'
import { FormatIcon, ResourceBadges, Stars } from './parts'
import { ResourceDialog } from './resource-dialog'
import type { ResourceOptions, ResourceRow } from './types'

type View = 'biblioteca' | 'banco'

export function ResourcesPage() {
  const [params, setParams] = useSearchParams()
  const options = useResourceOptions()
  const view: View = params.get('vista') === 'banco' ? 'banco' : 'biblioteca'
  const tabs = [
    { key: 'biblioteca' as const, label: 'Biblioteca', icon: FolderOpen },
    { key: 'banco' as const, label: 'Banco de preguntas', icon: ListChecks },
  ]
  if (options.isError) return <ErrorState error={options.error} onRetry={() => options.refetch()} />
  return (
    <div className="space-y-4">
      <PageHeader title="Recursos" description="Materiales y preguntas que los docentes comparten, califican y usan en sus clases, planes y pruebas." />
      <div role="tablist" aria-label="Secciones de recursos" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
        {tabs.map((t) => (
          <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams({ vista: t.key })}
            className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
            <t.icon className="size-4" /> {t.label}
          </button>
        ))}
      </div>
      {!options.data ? <Skeleton className="h-96 w-full" /> : view === 'banco' ? <BankTab options={options.data} /> : <Library options={options.data} />}
    </div>
  )
}

const SCOPES = (curate: boolean) => [
  { value: 'all', label: 'Todos' },
  { value: 'featured', label: 'Destacados' },
  { value: 'mine', label: 'Mis aportes' },
  ...(curate ? [{ value: 'removed', label: 'Retirados' }] : []),
]

function Library({ options }: { options: ResourceOptions }) {
  const [f, setF] = useState<LibraryFilters>({ scope: 'all', sort: 'recent', page: 1 })
  const [search, setSearch] = useState('')
  const [adding, setAdding] = useState(false)
  const query = useLibrary(f)
  const set = (patch: Partial<LibraryFilters>) => setF((x) => ({ ...x, ...patch, page: patch.page ?? 1 }))

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <form className="relative min-w-56 flex-1" onSubmit={(e) => { e.preventDefault(); set({ search: search.trim() }) }}>
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" aria-hidden />
          <Input aria-label="Buscar recursos" placeholder="Buscar por título, tema, competencia o DBA" value={search} onChange={(e) => setSearch(e.target.value)} onBlur={() => set({ search: search.trim() })} className="pl-8" />
        </form>
        <Choice ariaLabel="Asignatura" className="w-48" value={f.subject_id || 'all'} onChange={(v) => set({ subject_id: v === 'all' ? '' : v })}
          options={[{ value: 'all', label: 'Todas las asignaturas' }, ...options.subjects.map((s) => ({ value: String(s.id), label: s.name }))]} />
        <Choice ariaLabel="Grado" className="w-40" value={f.level_id || 'all'} onChange={(v) => set({ level_id: v === 'all' ? '' : v })}
          options={[{ value: 'all', label: 'Todos los grados' }, ...options.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
        <Choice ariaLabel="Tipo" className="w-36" value={f.kind || 'all'} onChange={(v) => set({ kind: v === 'all' ? '' : v })}
          options={[{ value: 'all', label: 'Todo tipo' }, { value: 'file', label: 'Archivos' }, { value: 'link', label: 'Enlaces' }]} />
        <Choice ariaLabel="Ordenar" className="w-40" value={f.sort ?? 'recent'} onChange={(v) => set({ sort: v })}
          options={[{ value: 'recent', label: 'Más recientes' }, { value: 'top', label: 'Mejor calificados' }, { value: 'used', label: 'Más usados' }]} />
        {options.can.contribute && <Button onClick={() => setAdding(true)}><Plus /> Aportar recurso</Button>}
      </div>
      <div role="radiogroup" aria-label="Mostrar" className="flex flex-wrap gap-2">
        {SCOPES(options.can.curate).map((s) => (
          <button key={s.value} role="radio" aria-checked={f.scope === s.value} onClick={() => set({ scope: s.value })}
            className={cn('rounded-full border px-3 py-1 text-sm', f.scope === s.value ? 'border-primary bg-primary/10 text-primary font-medium' : 'text-muted-foreground hover:bg-muted')}>
            {s.label}
          </button>
        ))}
        {query.data && <span className="text-muted-foreground ml-auto self-center text-sm">{query.data.total} recurso{query.data.total === 1 ? '' : 's'}</span>}
      </div>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!query.data && !query.isError && <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{[1, 2, 3, 4, 5, 6].map((i) => <Skeleton key={i} className="h-40" />)}</div>}
      {query.data?.rows.length === 0 && (
        <Card><EmptyState title={f.scope === 'mine' ? 'Aún no ha aportado recursos' : 'No hay recursos con esos filtros'}
          description="Aporte guías, talleres, lecturas, audios o enlaces para que otros docentes los usen."
          action={options.can.contribute && <Button onClick={() => setAdding(true)}><Plus /> Aportar recurso</Button>} /></Card>
      )}
      {query.data && query.data.rows.length > 0 && (
        <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3" aria-label="Recursos">
          {query.data.rows.map((r) => <ResourceCard key={r.id} r={r} />)}
        </ul>
      )}
      {query.data && query.data.last_page > 1 && (
        <div className="flex items-center justify-center gap-2 text-sm">
          <Button variant="outline" size="sm" disabled={query.data.page <= 1} onClick={() => set({ page: query.data!.page - 1 })}>Anterior</Button>
          <span className="text-muted-foreground tabular-nums">{query.data.page} / {query.data.last_page}</span>
          <Button variant="outline" size="sm" disabled={query.data.page >= query.data.last_page} onClick={() => set({ page: query.data!.page + 1 })}>Siguiente</Button>
        </div>
      )}
      {adding && <ResourceDialog options={options} onClose={() => setAdding(false)} />}
    </div>
  )
}

function ResourceCard({ r }: { r: ResourceRow }) {
  const open = async () => {
    try {
      await openResource(r)
    } catch (e) {
      toast.error(errorText(e, 'No fue posible abrir el recurso.'))
    }
  }
  return (
    <li>
      <Card className={cn('h-full', r.featured && 'border-success/50', r.removed && 'opacity-75')}>
        <CardContent className="flex h-full flex-col gap-2">
          <div className="flex items-start gap-2">
            <span className="bg-muted flex size-9 shrink-0 items-center justify-center rounded-lg" title={FORMAT[r.format].label}><FormatIcon format={r.format} /></span>
            <div className="min-w-0 flex-1">
              <Link to={`/recursos/${r.id}`} className="line-clamp-2 font-medium hover:underline">{r.title}</Link>
              <p className="text-muted-foreground text-xs">{[r.subject?.name ?? 'General', r.level?.name, r.owner].filter(Boolean).join(' · ')}</p>
            </div>
          </div>
          {r.description && <p className="text-muted-foreground line-clamp-2 text-sm">{r.description}</p>}
          {r.tags.length > 0 && <div className="flex flex-wrap gap-1">{r.tags.map((t) => <Badge key={t} variant="secondary">{t}</Badge>)}</div>}
          <div className="mt-auto flex flex-wrap items-center gap-2 pt-1">
            <Stars value={r.rating_avg} count={r.rating_count} />
            <span className="text-muted-foreground text-xs">{r.uses} uso{r.uses === 1 ? '' : 's'}</span>
            <ResourceBadges r={r} />
            {!r.removed && (
              <Button variant="ghost" size="sm" className="ml-auto" onClick={open} aria-label={`${r.kind === 'link' ? 'Abrir' : 'Descargar'} ${r.title}`}>
                {r.kind === 'link' ? <ExternalLink /> : <Download />} {r.kind === 'link' ? 'Abrir' : 'Descargar'}
              </Button>
            )}
          </div>
        </CardContent>
      </Card>
    </li>
  )
}
