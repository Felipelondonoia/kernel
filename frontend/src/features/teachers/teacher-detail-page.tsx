import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { CalendarDays, Pencil, UserCheck } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useAcademicCatalog, useTeacher, useTeacherStatus } from '@/features/academic/api'
import { LoadBar } from '@/components/common/load-bar'
import { formatHours } from '@/lib/utils'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { AvailabilityCard } from './availability-card'
import { EDUCATION_LABELS } from './labels'
import { TeacherFormDialog } from './teacher-form-dialog'
import { TeacherStatusBadge } from './teachers-page'

function Field({ label, value, wide }: { label: string; value: React.ReactNode; wide?: boolean }) {
  return (
    <div className={wide ? 'col-span-2 grid min-w-0 gap-0.5' : 'grid min-w-0 gap-0.5'}>
      <dt className="text-muted-foreground text-xs">{label}</dt>
      <dd className="text-sm font-medium [overflow-wrap:anywhere]">{value || '—'}</dd>
    </div>
  )
}

export function TeacherDetailPage() {
  const { id } = useParams()
  const { can, user } = useAuth()
  const query = useTeacher(Number(id))
  const catalog = useAcademicCatalog()
  const status = useTeacherStatus()
  const [editing, setEditing] = useState(false)
  useBreadcrumbLabel(`/docentes/${id}`, query.data?.full_name)

  if (query.isLoading) return <Skeleton className="h-96 rounded-xl" />
  if (query.isError || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  const t = query.data
  const p = t.person
  const period = catalog.data?.academic_periods.find((x) => x.is_current)
  const groups = new Set(t.assignments?.map((a) => a.group?.id)).size

  return (
    <div className="space-y-6">
      <PageHeader
        title={t.full_name}
        description={`${t.employee_code} · ${t.contract_type_label}${t.specialty ? ` · ${t.specialty}` : ''}`}
        actions={
          <>
            <TeacherStatusBadge status={t.status} label={t.status_label} />
            {can('teachers.delete') && (
              <Select
                value={t.status}
                disabled={status.isPending}
                onValueChange={async (v) => {
                  try {
                    await status.mutateAsync({ id: t.id, status: v })
                    toast.success('Estado actualizado')
                  } catch (e) {
                    toast.error(e instanceof Error ? e.message : 'No fue posible cambiar el estado.')
                  }
                }}
              >
                <SelectTrigger className="w-40" aria-label="Cambiar estado"><SelectValue /></SelectTrigger>
                <SelectContent>{catalog.data?.teacher_statuses.map((s) => <SelectItem key={s.value} value={s.value}>{s.label}</SelectItem>)}</SelectContent>
              </Select>
            )}
            {(can('schedules.view') || (can('schedules.view_own') && user?.teacher_id === t.id)) && (
              <Button asChild variant="outline"><Link to={can('schedules.view') ? `/horarios?vista=docente&id=${t.id}` : '/mi-horario'}><CalendarDays /> Horario</Link></Button>
            )}
            {can('teachers.update') && (
              <Button variant="outline" onClick={() => setEditing(true)}>
                <Pencil /> Editar
              </Button>
            )}
          </>
        }
      />

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>Carga académica</CardTitle>
            <CardDescription>{period?.name ?? 'Periodo vigente'} · {t.assignments?.length ?? 0} asignaturas en {groups} grupos</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-4">
            <LoadBar hours={t.period_hours ?? 0} max={t.max_weekly_hours} />
            {t.assignments?.length ? (
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Grupo</TableHead>
                    <TableHead>Asignatura</TableHead>
                    <TableHead className="text-right">Horas/sem.</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {t.assignments.map((a) => (
                    <TableRow key={a.assignment_id}>
                      <TableCell>
                        {a.group ? (
                          can('groups.view') ? <Link className="font-medium hover:underline" to={`/grupos/${a.group.id}`}>{a.group.code}</Link> : <span className="font-medium">{a.group.code}</span>
                        ) : '—'}
                        <span className="text-muted-foreground ml-2 text-xs">{a.group?.level}</span>
                      </TableCell>
                      <TableCell>{a.subject.name}</TableCell>
                      <TableCell className="text-right tabular-nums">{formatHours(a.weekly_hours)}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            ) : (
              <EmptyState title="Sin asignaturas asignadas en este periodo" description="Se asignan desde el detalle de cada grupo." />
            )}
          </CardContent>
        </Card>

        <div className="grid content-start gap-4">
          <Card>
            <CardHeader><CardTitle>Asignaturas habilitadas</CardTitle></CardHeader>
            <CardContent className="flex flex-wrap gap-1.5">
              {t.subjects?.length ? t.subjects.map((s) => <Badge key={s.id} variant="secondary">{s.name}</Badge>) : <p className="text-muted-foreground text-sm">Ninguna registrada.</p>}
            </CardContent>
          </Card>
          <AvailabilityCard teacherId={t.id} editable={can('teachers.update')} />
          <Card>
            <CardHeader><CardTitle>Datos</CardTitle></CardHeader>
            <CardContent>
              <dl className="grid grid-cols-2 gap-x-4 gap-y-3">
                <Field label="Documento" value={`${p.document_type} ${p.document_number}`} />
                <Field label="Fecha de ingreso" value={t.hire_date} />
                <Field label="Formación" value={t.education_level ? EDUCATION_LABELS[t.education_level] : null} />
                <Field label="Sede principal" value={t.main_campus?.name} />
                <Field label="Correo" value={p.email} wide />
                <Field label="Celular" value={p.mobile} />
              </dl>
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle>Cuenta de acceso</CardTitle></CardHeader>
            <CardContent className="text-sm">
              {t.user ? (
                <p className="flex items-center gap-2"><UserCheck className="text-success size-4" aria-hidden /> {t.user.email} {!t.user.is_active && <Badge variant="destructive">Inactiva</Badge>}</p>
              ) : (
                <p className="text-muted-foreground">Sin cuenta vinculada. Se puede crear al registrar el docente.</p>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
      <TeacherFormDialog open={editing} onOpenChange={setEditing} teacher={t} />
    </div>
  )
}
