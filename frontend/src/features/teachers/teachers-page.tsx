import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Plus } from 'lucide-react'
import { useDebounce } from '@/hooks/use-debounce'
import { Can } from '@/components/common/can'
import { LoadBar } from '@/components/common/load-bar'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import type { Teacher } from '@/types/api'
import { useAcademicCatalog, useActiveSubjects, useTeachers } from '@/features/academic/api'
import { TeacherFormDialog } from './teacher-form-dialog'

const ALL = '__all__'

export function TeacherStatusBadge({ status, label }: { status: Teacher['status']; label: string }) {
  const variant = status === 'active' ? 'success' : status === 'on_leave' ? 'secondary' : 'destructive'
  return <Badge variant={variant}>{label}</Badge>
}

export function TeachersPage() {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('active')
  const [subject, setSubject] = useState(ALL)
  const [creating, setCreating] = useState(false)
  const debounced = useDebounce(search)
  const catalog = useAcademicCatalog()
  const subjects = useActiveSubjects()
  const query = useTeachers({
    page,
    search: debounced,
    sort: 'name',
    filter: { status: status === ALL ? undefined : status, subject_id: subject === ALL ? undefined : Number(subject) },
  })
  const period = catalog.data?.academic_periods.find((p) => p.is_current)

  return (
    <div className="space-y-6">
      <PageHeader
        title="Docentes"
        description={period ? `Carga académica de ${period.name}.` : 'Planta docente de la institución.'}
        actions={
          <Can permission="teachers.create">
            <Button onClick={() => setCreating(true)}>
              <Plus /> Registrar docente
            </Button>
          </Can>
        }
      />
      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-2 border-b p-4 md:flex-row">
          <Input type="search" placeholder="Nombre, documento o código…" aria-label="Buscar docentes" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} className="md:max-w-xs" />
          <Select value={subject} onValueChange={(v) => { setSubject(v); setPage(1) }}>
            <SelectTrigger className="md:w-60" aria-label="Filtrar por asignatura"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Todas las asignaturas</SelectItem>
              {subjects.data?.data.map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>)}
            </SelectContent>
          </Select>
          <Select value={status} onValueChange={(v) => { setStatus(v); setPage(1) }}>
            <SelectTrigger className="md:w-44" aria-label="Filtrar por estado"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Todos los estados</SelectItem>
              {catalog.data?.teacher_statuses.map((s) => <SelectItem key={s.value} value={s.value}>{s.label}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Docente</TableHead>
                <TableHead className="hidden lg:table-cell">Asignaturas habilitadas</TableHead>
                <TableHead className="w-44">Carga semanal</TableHead>
                <TableHead className="hidden sm:table-cell">Estado</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={4} />
              ) : !query.data?.data.length ? (
                <TableRow>
                  <TableCell colSpan={4}>
                    <EmptyState title="No se encontraron docentes" description="Ajuste los filtros o registre un docente." />
                  </TableCell>
                </TableRow>
              ) : (
                query.data.data.map((t) => (
                  <TableRow key={t.id} className="cursor-pointer" onClick={() => navigate(`/docentes/${t.id}`)}>
                    <TableCell>
                      <Link to={`/docentes/${t.id}`} className="font-medium hover:underline" onClick={(e) => e.stopPropagation()}>{t.full_name}</Link>
                      <div className="text-muted-foreground text-xs">{t.employee_code} · {t.person.document_type} {t.person.document_number}</div>
                    </TableCell>
                    <TableCell className="hidden whitespace-normal lg:table-cell">
                      <div className="flex flex-wrap gap-1">
                        {t.subjects?.length ? t.subjects.map((s) => <Badge key={s.id} variant="secondary" title={s.name}>{s.name}</Badge>) : <span className="text-muted-foreground text-xs">Sin asignaturas</span>}
                      </div>
                    </TableCell>
                    <TableCell><LoadBar hours={t.period_hours ?? 0} max={t.max_weekly_hours} /></TableCell>
                    <TableCell className="hidden sm:table-cell"><TeacherStatusBadge status={t.status} label={t.status_label} /></TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        )}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>
      <TeacherFormDialog open={creating} onOpenChange={setCreating} onSaved={(t) => navigate(`/docentes/${t.id}`)} />
    </div>
  )
}
