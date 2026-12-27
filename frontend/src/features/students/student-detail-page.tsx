import { useState } from 'react'
import { StudentPiarTab } from '@/features/inclusion/student-piar-tab'
import { Link, useParams, useSearchParams } from 'react-router'
import { ArrowRightLeft, CalendarDays, Mail, Pencil, Phone, Star, Trash2, UserMinus, UserPlus, UsersRound } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { StudentAlertsTab } from '@/features/analytics/student-alerts-tab'
import { StudentAttendanceTab } from '@/features/classes/student-attendance-tab'
import { StudentCoexistenceTab } from '@/features/coexistence/student-coexistence-tab'
import { StudentDocumentsTab } from '@/features/documents/student-documents-tab'
import { useStudent, useStudentAction } from './api'
import { EnrollmentDialog } from './enrollment-dialogs'
import { formatDate } from './form-utils'
import { GuardianDialog } from './guardian-dialog'
import { SEX_LABELS, STATUS_LABELS } from './labels'
import { StudentStatusBadge } from './students-page'
import { GradesTab, ObservationsTab, ProfileTab, TimelineTab } from './student-tabs'
import type { Student, StudentGuardian } from './types'

type Tab = 'resumen' | 'notas' | 'asistencia' | 'convivencia' | 'alertas' | 'piar' | 'documentos' | 'observador' | 'historial' | 'salud'

export function StudentDetailPage() {
  const { id } = useParams()
  const query = useStudent(Number(id))
  useBreadcrumbLabel(`/estudiantes/${id}`, query.data?.full_name)
  if (query.isLoading) return <Skeleton className="h-96 rounded-xl" />
  if (query.isError || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  return <StudentDetail student={query.data} />
}

function StudentDetail({ student: s }: { student: Student }) {
  const { can, canAny } = useAuth()
  const [params, setParams] = useSearchParams()
  const perms = s.permissions!
  const tabs: [Tab, string, boolean][] = [
    ['resumen', 'Resumen', true],
    ['notas', 'Notas', can('grades.view') || can('grades.create') || can('grades.view_own')],
    ['asistencia', 'Asistencia', can('attendance.view') || can('attendance.view_own')],
    ['convivencia', 'Convivencia', can('coexistence.view') || can('coexistence.view_own')],
    ['piar', 'PIAR', canAny(['inclusion.view', 'inclusion.view_own'])],
    ['alertas', 'Alertas', canAny(['analytics.view', 'analytics.alerts', 'analytics.view_own'])],
    ['documentos', 'Documentos', can('documents.view') || can('documents.view_own')],
    ['observador', 'Observador', perms.view_observations],
    ['historial', 'Línea de tiempo', can('students.view') || perms.view_contact],
    ['salud', 'Salud y contexto', perms.view_sensitive],
  ]
  const visible = tabs.filter((t) => t[2])
  const tab = (visible.find((t) => t[0] === params.get('tab'))?.[0] ?? 'resumen') as Tab
  const [enrollMode, setEnrollMode] = useState<'enroll' | 'transfer' | 'withdraw' | null>(null)
  const action = useStudentAction(s.id)
  const enrolled = s.enrollment?.status === 'enrolled'

  return (
    <div className="space-y-6">
      <PageHeader
        title={s.full_name}
        description={[`Código ${s.student_code}`, `${s.person.document_type} ${s.person.document_number}`, s.age != null ? `${s.age} años` : null, enrolled ? `Grupo ${s.enrollment!.group?.code}` : null].filter(Boolean).join(' · ')}
        actions={
          <>
            <StudentStatusBadge status={s.status} label={s.status_label} />
            {perms.change_status && !enrolled && (
              <Select
                value={s.status}
                disabled={action.isPending}
                onValueChange={async (v) => {
                  try {
                    await action.mutateAsync({ action: 'status', body: { status: v } })
                    toast.success('Estado actualizado')
                  } catch (e) {
                    toast.error(e instanceof Error ? e.message : 'No fue posible cambiar el estado.')
                  }
                }}
              >
                <SelectTrigger className="w-36" aria-label="Cambiar estado"><SelectValue /></SelectTrigger>
                <SelectContent>{Object.entries(STATUS_LABELS).filter(([k]) => k !== 'withdrawn' || s.status === 'withdrawn').map(([k, l]) => <SelectItem key={k} value={k}>{l}</SelectItem>)}</SelectContent>
              </Select>
            )}
            {perms.update && <Button variant="outline" asChild><Link to={`/estudiantes/${s.id}/editar`}><Pencil /> Editar</Link></Button>}
          </>
        }
      />

      <div role="tablist" aria-label="Secciones de la ficha" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
        {visible.map(([key, label]) => (
          <button
            key={key}
            role="tab"
            aria-selected={tab === key}
            onClick={() => setParams(key === 'resumen' ? {} : { tab: key }, { replace: true })}
            className={cn('rounded-md px-3 py-1.5 text-sm', tab === key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}
          >
            {label}
          </button>
        ))}
      </div>

      {tab === 'resumen' && <Summary student={s} onEnrollment={setEnrollMode} />}
      {tab === 'notas' && <GradesTab student={s} />}
      {tab === 'asistencia' && <StudentAttendanceTab studentId={s.id} />}
      {tab === 'convivencia' && <StudentCoexistenceTab studentId={s.id} />}
      {tab === 'alertas' && <StudentAlertsTab studentId={s.id} />}
      {tab === 'piar' && <StudentPiarTab studentId={s.id} />}
      {tab === 'documentos' && <StudentDocumentsTab studentId={s.id} />}
      {tab === 'observador' && <ObservationsTab student={s} />}
      {tab === 'historial' && <TimelineTab student={s} />}
      {tab === 'salud' && <ProfileTab student={s} />}

      <EnrollmentDialog student={s} mode={enrollMode} onClose={() => setEnrollMode(null)} />
    </div>
  )
}

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div>
      <dt className="text-muted-foreground text-xs">{label}</dt>
      <dd className="text-sm">{value || '—'}</dd>
    </div>
  )
}

function Summary({ student: s, onEnrollment }: { student: Student; onEnrollment: (m: 'enroll' | 'transfer' | 'withdraw') => void }) {
  const { can } = useAuth()
  const perms = s.permissions!
  const p = s.person
  const e = s.enrollment
  const enrolled = e?.status === 'enrolled'
  const [guardian, setGuardian] = useState<StudentGuardian | null | undefined>(undefined)
  const [removing, setRemoving] = useState<StudentGuardian | null>(null)
  const action = useStudentAction(s.id)

  return (
    <div className="grid gap-4 lg:grid-cols-3">
      <div className="space-y-4 lg:col-span-2">
        <Card>
          <CardHeader><CardTitle>Datos personales</CardTitle></CardHeader>
          <CardContent>
            <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
              <Field label="Documento" value={`${p.document_type} ${p.document_number}`} />
              <Field label="Fecha de nacimiento" value={p.birth_date ? `${formatDate(p.birth_date)} (${s.age} años)` : null} />
              <Field label="Sexo" value={p.sex ? SEX_LABELS[p.sex] : null} />
              <Field label="Fecha de ingreso" value={formatDate(s.admission_date)} />
              <Field label="Colegio de procedencia" value={s.previous_school} />
              {perms.view_contact && (
                <>
                  <Field label="Dirección" value={[p.address, p.city].filter(Boolean).join(', ')} />
                  <Field label="Celular" value={p.mobile} />
                  <Field label="Correo" value={p.email} />
                  <Field label="Contacto de emergencia" value={[p.emergency_contact_name, p.emergency_contact_phone].filter(Boolean).join(' · ')} />
                </>
              )}
            </dl>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="flex flex-row items-start justify-between gap-2">
            <div>
              <CardTitle>Acudientes</CardTitle>
              <CardDescription>El acudiente principal recibe las comunicaciones de la institución.</CardDescription>
            </div>
            {perms.update && <Button size="sm" variant="outline" onClick={() => setGuardian(null)}><UserPlus /> Agregar</Button>}
          </CardHeader>
          <CardContent>
            {s.guardians?.length ? (
              <ul className="divide-y">
                {s.guardians.map((g) => (
                  <li key={g.id} className="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                    <div className="space-y-1">
                      <p className="flex flex-wrap items-center gap-2 font-medium">
                        {g.full_name}
                        <span className="text-muted-foreground text-sm font-normal">{g.relationship_label}</span>
                        {g.is_primary && <Badge><Star className="size-3" /> Principal</Badge>}
                      </p>
                      <p className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        {g.person.mobile && <a className="inline-flex items-center gap-1 hover:underline" href={`tel:${g.person.mobile}`}><Phone className="size-3.5" />{g.person.mobile}</a>}
                        {g.person.email && <a className="inline-flex items-center gap-1 hover:underline" href={`mailto:${g.person.email}`}><Mail className="size-3.5" />{g.person.email}</a>}
                      </p>
                      <div className="flex flex-wrap gap-1">
                        {g.lives_with_student && <Badge variant="outline">Vive con el estudiante</Badge>}
                        {g.can_pick_up ? <Badge variant="outline">Puede recogerlo</Badge> : <Badge variant="destructive">No autorizado para recogerlo</Badge>}
                        {g.is_financial_responsible && <Badge variant="outline">Responsable económico</Badge>}
                      </div>
                      {g.siblings.length > 0 && (
                        <p className="text-muted-foreground flex items-center gap-1 text-xs">
                          <UsersRound className="size-3.5" /> También acudiente de{' '}
                          {g.siblings.map((x, i) => <span key={x.id}>{i > 0 && ', '}<Link className="hover:underline" to={`/estudiantes/${x.id}`}>{x.full_name}</Link></span>)}
                        </p>
                      )}
                    </div>
                    {perms.update && (
                      <div className="flex gap-1">
                        <Button size="sm" variant="ghost" aria-label={`Editar ${g.full_name}`} onClick={() => setGuardian(g)}><Pencil /></Button>
                        <Button size="sm" variant="ghost" aria-label={`Desvincular ${g.full_name}`} onClick={() => setRemoving(g)}><Trash2 /></Button>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            ) : (
              <EmptyState title="Sin acudientes registrados" description={perms.update ? 'Agregue al menos un acudiente para poder contactar a la familia.' : undefined} />
            )}
          </CardContent>
        </Card>
      </div>

      <Card className="h-fit">
        <CardHeader>
          <CardTitle>Matrícula</CardTitle>
          <CardDescription>{enrolled ? `Desde ${formatDate(e!.enrolled_at)}` : e?.status === 'withdrawn' ? `Retirado el ${formatDate(e.withdrawn_at)}` : 'Sin matrícula en el periodo vigente'}</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {e?.group && (
            <div>
              <p className={cn('text-3xl font-semibold', !enrolled && 'text-muted-foreground line-through')}>{e.group.code}</p>
              <p className="text-muted-foreground text-sm">{e.group.level} · {e.group.name}</p>
              {e.withdrawal_reason && !enrolled && <p className="text-muted-foreground mt-2 text-sm">Motivo: {e.withdrawal_reason}</p>}
            </div>
          )}
          <div className="flex flex-wrap gap-2">
            {enrolled && can('groups.view') && <Button size="sm" variant="outline" asChild><Link to={`/grupos/${e!.group?.id}`}><UsersRound /> Ver grupo</Link></Button>}
            {enrolled && can('schedules.view') && (
              <Button size="sm" variant="outline" asChild><Link to={`/horarios?vista=grupo&id=${e!.group?.id}`}><CalendarDays /> Horario</Link></Button>
            )}
          </div>
          {perms.enroll && s.status !== 'graduated' && s.status !== 'inactive' && (
            <div className="flex flex-wrap gap-2 border-t pt-4">
              {enrolled ? (
                <>
                  <Button size="sm" variant="outline" onClick={() => onEnrollment('transfer')}><ArrowRightLeft /> Trasladar</Button>
                  <Button size="sm" variant="outline" className="text-destructive" onClick={() => onEnrollment('withdraw')}><UserMinus /> Retirar</Button>
                </>
              ) : (
                <Button size="sm" onClick={() => onEnrollment('enroll')}><UserPlus /> Matricular</Button>
              )}
            </div>
          )}
        </CardContent>
      </Card>

      <GuardianDialog student={s} guardian={guardian} onClose={() => setGuardian(undefined)} />
      <AlertDialog open={!!removing} onOpenChange={(o) => !o && setRemoving(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Desvincular a {removing?.full_name}?</AlertDialogTitle>
            <AlertDialogDescription>Deja de ser acudiente de {s.full_name}. Sus datos se conservan si es acudiente de otro estudiante.{removing?.is_primary ? ' Otro acudiente pasará a ser el principal.' : ''}</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={async () => {
                if (!removing) return
                try {
                  await action.mutateAsync({ action: 'removeGuardian', guardianId: removing.id })
                  toast.success('Acudiente desvinculado')
                } catch (err) {
                  toast.error(err instanceof Error ? err.message : 'No fue posible desvincular.')
                }
                setRemoving(null)
              }}
            >
              Desvincular
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
