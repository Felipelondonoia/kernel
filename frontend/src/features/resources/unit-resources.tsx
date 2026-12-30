import { useState } from 'react'
import { Link } from 'react-router'
import { FolderOpen, Plus, Search, X } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { useAuth } from '@/features/auth/use-auth'
import type { PlanDetail } from '@/features/planning/types'
import { useLibrary, useSuggestions, useUnitResources } from './api'
import { FormatIcon, Stars } from './parts'
import type { ResourceRow } from './types'

/** En la planeación: recursos de la biblioteca enlazados a cada unidad, con sugerencias de la misma asignatura y grado. */
export function UnitResources({ detail }: { detail: PlanDetail }) {
  const { can } = useAuth()
  const [unitId, setUnitId] = useState<number | null>(null)
  const actions = useUnitResources()
  const units = detail.plan?.units ?? []
  const editable = detail.can_edit && !detail.closed && can('resources.use')
  if (!units.length) return null
  const anyResource = units.some((u) => u.resources?.length)
  if (!editable && !anyResource) return null
  const unit = units.find((u) => u.id === unitId)

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><FolderOpen className="size-4" /> Recursos de las unidades</CardTitle>
        <CardDescription>Materiales de la biblioteca para cada unidad. {editable && 'Las sugerencias son de la misma asignatura y grado, primero los destacados y mejor calificados.'}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {units.map((u) => (
          <div key={u.id} className="rounded-lg border p-3" data-unit={u.title}>
            <div className="flex flex-wrap items-center gap-2">
              <p className="flex-1 text-sm font-medium">{u.title}</p>
              {editable && <Button variant="outline" size="sm" onClick={() => setUnitId(u.id)}><Plus /> Agregar recurso</Button>}
            </div>
            {u.resources?.length ? (
              <ul className="mt-2 flex flex-wrap gap-2" aria-label={`Recursos de ${u.title}`}>
                {u.resources.map((r) => (
                  <li key={r.id} className="bg-muted/60 flex items-center gap-1.5 rounded-md py-1 pr-1 pl-2 text-sm">
                    <FormatIcon format={r.format} className="size-3.5" />
                    <Link to={`/recursos/${r.id}`} className="hover:underline">{r.title}</Link>
                    {editable && (
                      <Button variant="ghost" size="icon" className="size-6" aria-label={`Quitar ${r.title}`}
                        onClick={() => actions.detach.mutateAsync({ unitId: u.id, resourceId: r.id }).catch((e) => toast.error(errorText(e)))}><X className="size-3" /></Button>
                    )}
                  </li>
                ))}
              </ul>
            ) : <p className="text-muted-foreground mt-1 text-xs">Sin recursos todavía.</p>}
          </div>
        ))}
      </CardContent>
      {unit && <PickResourceDialog offeringId={detail.offering.id} unitTitle={unit.title} attached={(unit.resources ?? []).map((r) => r.id)} onClose={() => setUnitId(null)}
        onPick={async (r) => {
          try {
            await actions.attach.mutateAsync({ unitId: unit.id, resourceId: r.id })
            toast.success(`«${r.title}» quedó en la unidad.`)
          } catch (e) {
            toast.error(errorText(e))
          }
        }} />}
    </Card>
  )
}

function PickResourceDialog({ offeringId, unitTitle, attached, onClose, onPick }: { offeringId: number; unitTitle: string; attached: number[]; onClose: () => void; onPick: (r: ResourceRow) => Promise<void> }) {
  const suggestions = useSuggestions(offeringId, true)
  const [search, setSearch] = useState('')
  const [term, setTerm] = useState('')
  const results = useLibrary({ search: term, sort: 'top', page: 1 }, term.length > 1)
  const list = term.length > 1 ? results.data?.rows : suggestions.data
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Recursos para «{unitTitle}»</DialogTitle>
          <DialogDescription>{term.length > 1 ? 'Resultados de la biblioteca.' : 'Sugeridos para esta asignatura y grado. También puede buscar en toda la biblioteca.'}</DialogDescription>
        </DialogHeader>
        <form className="relative" onSubmit={(e) => { e.preventDefault(); setTerm(search.trim()) }}>
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" aria-hidden />
          <Input aria-label="Buscar en la biblioteca" placeholder="Buscar en la biblioteca y pulsar Enter" value={search} onChange={(e) => { setSearch(e.target.value); if (!e.target.value) setTerm('') }} className="pl-8" />
        </form>
        {!list ? <Skeleton className="h-48 w-full" /> : list.length === 0 ? (
          <p className="text-muted-foreground py-6 text-center text-sm">{term ? 'No hay resultados.' : 'Aún no hay recursos de esta asignatura y grado. Busque en toda la biblioteca o aporte uno en Recursos.'}</p>
        ) : (
          <ul className="space-y-2" aria-label="Recursos disponibles">
            {list.map((r) => {
              const added = attached.includes(r.id)
              return (
                <li key={r.id} className="flex items-start gap-3 rounded-lg border p-3">
                  <FormatIcon format={r.format} className="mt-0.5" />
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-medium">{r.title} {r.featured && <Badge variant="success" className="ml-1">Destacado</Badge>}</p>
                    <p className="text-muted-foreground text-xs">{[r.subject?.name ?? 'General', r.level?.name, r.owner].filter(Boolean).join(' · ')}</p>
                    <Stars value={r.rating_avg} count={r.rating_count} />
                  </div>
                  <Button size="sm" variant={added ? 'outline' : 'default'} disabled={added} onClick={() => onPick(r)}>{added ? 'Agregado' : 'Agregar'}</Button>
                </li>
              )
            })}
          </ul>
        )}
      </DialogContent>
    </Dialog>
  )
}
