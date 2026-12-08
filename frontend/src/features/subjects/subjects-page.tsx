import { useState } from 'react'
import { Pencil, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useDebounce } from '@/hooks/use-debounce'
import { Can } from '@/components/common/can'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { formatHours } from '@/lib/utils'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import type { Subject } from '@/types/api'
import { useAcademicCatalog, useSubjects, useSubjectStatus } from '@/features/academic/api'
import { SubjectFormDialog } from './subject-form-dialog'

const ALL = '__all__'

export function SubjectsPage() {
  const { can } = useAuth()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [area, setArea] = useState(ALL)
  const debounced = useDebounce(search)
  const [editing, setEditing] = useState<Subject | null | undefined>(undefined)
  const catalog = useAcademicCatalog()
  const status = useSubjectStatus()
  const query = useSubjects({ page, search: debounced, sort: 'name', filter: { knowledge_area_id: area === ALL ? undefined : Number(area) } })

  return (
    <div className="space-y-6">
      <PageHeader
        title="Asignaturas"
        description="Catálogo de asignaturas de la institución y su intensidad horaria sugerida."
        actions={
          <Can permission="academic_structure.create">
            <Button onClick={() => setEditing(null)}>
              <Plus /> Nueva asignatura
            </Button>
          </Can>
        }
      />
      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-2 border-b p-4 md:flex-row">
          <Input type="search" placeholder="Buscar por código o nombre…" aria-label="Buscar asignaturas" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} className="md:max-w-xs" />
          <Select value={area} onValueChange={(v) => { setArea(v); setPage(1) }}>
            <SelectTrigger className="md:w-72" aria-label="Filtrar por área">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Todas las áreas</SelectItem>
              {catalog.data?.knowledge_areas.map((a) => (
                <SelectItem key={a.id} value={String(a.id)}>
                  {a.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="w-24">Código</TableHead>
                <TableHead>Asignatura</TableHead>
                <TableHead className="hidden md:table-cell">Área</TableHead>
                <TableHead className="text-right">Horas/sem.</TableHead>
                <TableHead className="hidden text-right sm:table-cell">Docentes</TableHead>
                <TableHead>Activa</TableHead>
                <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={7} />
              ) : !query.data?.data.length ? (
                <TableRow>
                  <TableCell colSpan={7}>
                    <EmptyState title="No hay asignaturas" description="Ajuste la búsqueda o cree la primera asignatura." />
                  </TableCell>
                </TableRow>
              ) : (
                query.data.data.map((s) => (
                  <TableRow key={s.id}>
                    <TableCell><code className="text-xs font-semibold">{s.code}</code></TableCell>
                    <TableCell className="font-medium whitespace-normal">{s.name}</TableCell>
                    <TableCell className="text-muted-foreground hidden max-w-72 truncate md:table-cell">{s.knowledge_area?.name ?? '—'}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatHours(s.default_weekly_hours)}</TableCell>
                    <TableCell className="hidden text-right tabular-nums sm:table-cell">
                      {s.teachers_count ? s.teachers_count : <Badge variant="outline">Ninguno</Badge>}
                    </TableCell>
                    <TableCell>
                      <Switch
                        checked={s.is_active}
                        disabled={!can('academic_structure.delete') || status.isPending}
                        aria-label={`${s.is_active ? 'Inactivar' : 'Activar'} ${s.name}`}
                        onCheckedChange={async (v) => {
                          try {
                            await status.mutateAsync({ id: s.id, is_active: v })
                            toast.success(v ? 'Asignatura activada' : 'Asignatura inactivada')
                          } catch (e) {
                            toast.error(e instanceof Error ? e.message : 'No fue posible cambiar el estado.')
                          }
                        }}
                      />
                    </TableCell>
                    <TableCell>
                      {can('academic_structure.update') && (
                        <Button variant="ghost" size="icon" aria-label={`Editar ${s.name}`} onClick={() => setEditing(s)}>
                          <Pencil />
                        </Button>
                      )}
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        )}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>
      <SubjectFormDialog open={editing !== undefined} onOpenChange={(o) => !o && setEditing(undefined)} subject={editing} />
    </div>
  )
}
