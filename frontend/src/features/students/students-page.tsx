import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { FileUp, Plus } from 'lucide-react'
import { useDebounce } from '@/hooks/use-debounce'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useGroupOptions, useStudents } from './api'
import { STATUS_LABELS, statusVariant } from './labels'

const ALL = '__all__'

export function StudentStatusBadge({ status, label }: { status: string; label: string }) {
  return <Badge variant={statusVariant(status)}>{label}</Badge>
}

export function StudentsPage() {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('active')
  const [group, setGroup] = useState(ALL)
  const [enrollment, setEnrollment] = useState(ALL)
  const debounced = useDebounce(search)
  const groups = useGroupOptions()
  const query = useStudents({
    page,
    search: debounced,
    sort: group === ALL ? 'group' : 'name',
    filter: {
      status: status === ALL ? undefined : status,
      group_id: group === ALL ? undefined : Number(group),
      enrollment: enrollment === ALL ? undefined : enrollment,
    },
  })
  const meta = query.data?.meta
  const reset = <T,>(set: (v: T) => void) => (v: T) => {
    set(v)
    setPage(1)
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Estudiantes"
        description={meta?.academic_period ? `Matrícula del ${meta.academic_period.name}. Cada estudiante tiene una ficha única con acudientes, notas y observador.` : 'Ficha única del estudiante.'}
        actions={
          <>
            {meta?.can_import && (
              <Button variant="outline" asChild>
                <Link to="/estudiantes/importar"><FileUp /> Importar CSV</Link>
              </Button>
            )}
            {meta?.can_create && (
              <Button asChild>
                <Link to="/estudiantes/nuevo"><Plus /> Nuevo estudiante</Link>
              </Button>
            )}
          </>
        }
      />

      <div className="flex flex-col gap-2 md:flex-row">
        <Input placeholder="Buscar por nombre, documento o código…" aria-label="Buscar estudiante" value={search} onChange={(e) => reset(setSearch)(e.target.value)} className="md:max-w-sm" />
        <Select value={group} onValueChange={reset(setGroup)}>
          <SelectTrigger className="md:w-44" aria-label="Grupo"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Todos los grupos</SelectItem>
            {groups.data?.groups.map((g) => <SelectItem key={g.id} value={String(g.id)}>{g.code} · {g.level.name}</SelectItem>)}
          </SelectContent>
        </Select>
        <Select value={enrollment} onValueChange={reset(setEnrollment)}>
          <SelectTrigger className="md:w-48" aria-label="Matrícula"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Con y sin matrícula</SelectItem>
            <SelectItem value="enrolled">Matriculados</SelectItem>
            <SelectItem value="not_enrolled">Sin matrícula</SelectItem>
          </SelectContent>
        </Select>
        <Select value={status} onValueChange={reset(setStatus)}>
          <SelectTrigger className="md:w-40" aria-label="Estado"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Todos los estados</SelectItem>
            {Object.entries(STATUS_LABELS).map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}
          </SelectContent>
        </Select>
      </div>

      <Card className="gap-0 py-0">
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Estudiante</TableHead>
                  <TableHead className="hidden md:table-cell">Documento</TableHead>
                  <TableHead>Grupo</TableHead>
                  <TableHead className="hidden sm:table-cell">Edad</TableHead>
                  <TableHead>Estado</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {query.isLoading ? (
                  <TableSkeletonRows columns={5} />
                ) : query.data?.data.length ? (
                  query.data.data.map((s) => (
                    <TableRow key={s.id} className="cursor-pointer" onClick={() => navigate(`/estudiantes/${s.id}`)}>
                      <TableCell>
                        <Link to={`/estudiantes/${s.id}`} className="font-medium hover:underline" onClick={(e) => e.stopPropagation()}>{s.sort_name}</Link>
                        <p className="text-muted-foreground text-xs">Código {s.student_code}</p>
                      </TableCell>
                      <TableCell className="hidden tabular-nums md:table-cell">{s.person.document_type} {s.person.document_number}</TableCell>
                      <TableCell>
                        {s.enrollment?.status === 'enrolled' && s.enrollment.group ? (
                          <span><span className="font-medium">{s.enrollment.group.code}</span> <span className="text-muted-foreground text-xs">{s.enrollment.group.level}</span></span>
                        ) : (
                          <span className="text-muted-foreground text-sm">Sin matrícula</span>
                        )}
                      </TableCell>
                      <TableCell className="hidden tabular-nums sm:table-cell">{s.age != null ? `${s.age} años` : '—'}</TableCell>
                      <TableCell><StudentStatusBadge status={s.status} label={s.status_label} /></TableCell>
                    </TableRow>
                  ))
                ) : (
                  <TableRow>
                    <TableCell colSpan={5}>
                      <EmptyState
                        title={debounced || group !== ALL || enrollment !== ALL ? 'Ningún estudiante coincide con los filtros' : 'Aún no hay estudiantes'}
                        description={meta?.can_create ? 'Regístrelos uno a uno o impórtelos desde un archivo CSV.' : 'Aquí aparecerán los estudiantes de sus grupos.'}
                      />
                    </TableCell>
                  </TableRow>
                )}
              </TableBody>
            </Table>
            <Pagination meta={meta} onPageChange={setPage} />
          </>
        )}
      </Card>
    </div>
  )
}
