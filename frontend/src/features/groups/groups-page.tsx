import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { AlertTriangle, CheckCircle2, Plus } from 'lucide-react'
import { useDebounce } from '@/hooks/use-debounce'
import { useAcademicCatalog, useGroups } from '@/features/academic/api'
import { Can } from '@/components/common/can'
import { formatHours } from '@/lib/utils'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { GroupFormDialog } from './group-form-dialog'

const ALL = '__all__'

export function GroupsPage() {
  const navigate = useNavigate()
  const catalog = useAcademicCatalog()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [periodId, setPeriodId] = useState<string | null>(null)
  const [campus, setCampus] = useState(ALL)
  const [pendingOnly, setPendingOnly] = useState(false)
  const [creating, setCreating] = useState(false)
  const debounced = useDebounce(search)
  const effectivePeriod = periodId ?? (catalog.data?.current_period_id ? String(catalog.data.current_period_id) : undefined)

  const query = useGroups({
    page,
    search: debounced,
    sort: 'code',
    filter: {
      academic_period_id: effectivePeriod ? Number(effectivePeriod) : undefined,
      campus_id: campus === ALL ? undefined : Number(campus),
      pending_teachers: pendingOnly ? '1' : undefined,
    },
  })

  return (
    <div className="space-y-6">
      <PageHeader
        title="Grupos"
        description="Grupos del periodo, sus asignaturas y el avance de la asignación docente."
        actions={
          <Can permission="groups.create">
            <Button onClick={() => setCreating(true)}><Plus /> Nuevo grupo</Button>
          </Can>
        }
      />
      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-2 border-b p-4 md:flex-row md:flex-wrap md:items-center">
          <Select value={effectivePeriod ?? ''} onValueChange={(v) => { setPeriodId(v); setPage(1) }}>
            <SelectTrigger className="md:w-60" aria-label="Periodo académico"><SelectValue placeholder="Periodo" /></SelectTrigger>
            <SelectContent>
              {catalog.data?.academic_periods.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name} · {p.status_label}</SelectItem>)}
            </SelectContent>
          </Select>
          <Select value={campus} onValueChange={(v) => { setCampus(v); setPage(1) }}>
            <SelectTrigger className="md:w-48" aria-label="Sede"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Todas las sedes</SelectItem>
              {catalog.data?.campuses.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}
            </SelectContent>
          </Select>
          <Input type="search" placeholder="Código o nombre…" aria-label="Buscar grupos" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} className="md:max-w-48" />
          <Label className="font-normal md:ml-auto">
            <Switch checked={pendingOnly} onCheckedChange={(v) => { setPendingOnly(v); setPage(1) }} />
            Solo con asignaturas sin docente
          </Label>
        </div>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Grupo</TableHead>
                <TableHead className="hidden md:table-cell">Sede · Jornada</TableHead>
                <TableHead className="hidden lg:table-cell">Director de grupo</TableHead>
                <TableHead className="text-right">Asignaturas</TableHead>
                <TableHead className="hidden text-right sm:table-cell">Horas/sem.</TableHead>
                <TableHead>Docentes</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={6} />
              ) : !query.data?.data.length ? (
                <TableRow>
                  <TableCell colSpan={6}>
                    <EmptyState title={pendingOnly ? 'Todos los grupos tienen docente en cada asignatura' : 'No hay grupos en este periodo'} description={pendingOnly ? undefined : 'Cree el primer grupo del periodo.'} />
                  </TableCell>
                </TableRow>
              ) : (
                query.data.data.map((g) => (
                  <TableRow key={g.id} className="cursor-pointer" onClick={() => navigate(`/grupos/${g.id}`)}>
                    <TableCell>
                      <Link to={`/grupos/${g.id}`} className="font-semibold hover:underline" onClick={(e) => e.stopPropagation()}>{g.code}</Link>
                      <span className="text-muted-foreground ml-2">{g.academic_level.name}</span>
                      {!g.is_active && <Badge variant="destructive" className="ml-2">Inactivo</Badge>}
                    </TableCell>
                    <TableCell className="text-muted-foreground hidden md:table-cell">{g.campus.name} · {g.shift.name}</TableCell>
                    <TableCell className="hidden lg:table-cell">{g.homeroom_teacher?.name ?? <span className="text-muted-foreground">Sin asignar</span>}</TableCell>
                    <TableCell className="text-right tabular-nums">{g.subjects_count}</TableCell>
                    <TableCell className="hidden text-right tabular-nums sm:table-cell">{formatHours(g.weekly_hours ?? 0)}</TableCell>
                    <TableCell>
                      {!g.subjects_count ? (
                        <span className="text-muted-foreground text-xs">Sin asignaturas</span>
                      ) : g.pending_teachers_count ? (
                        <Badge variant="outline" className="border-warning/50 text-foreground"><AlertTriangle className="text-warning" /> {g.pending_teachers_count} sin docente</Badge>
                      ) : (
                        <Badge variant="success"><CheckCircle2 /> Completo</Badge>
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
      <GroupFormDialog open={creating} onOpenChange={setCreating} defaultPeriodId={effectivePeriod ? Number(effectivePeriod) : null} onSaved={(g) => navigate(`/grupos/${g.id}`)} />
    </div>
  )
}
