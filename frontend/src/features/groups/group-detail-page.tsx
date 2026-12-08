import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { CalendarDays, MoreHorizontal, Pencil, Plus, Trash2, Timer } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useAcademicCatalog, useGroup, useRemoveOffering, useUpdateOfferingHours } from '@/features/academic/api'
import { formatHours } from '@/lib/utils'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import type { Offering } from '@/types/api'
import { AddSubjectsDialog } from './add-subjects-dialog'
import { GroupFormDialog } from './group-form-dialog'
import { TeacherAssignCell } from './teacher-assign-cell'

function Stat({ label, value, tone }: { label: string; value: string; tone?: 'warning' }) {
  return (
    <div className="grid gap-0.5">
      <span className="text-muted-foreground text-xs">{label}</span>
      <span className={tone === 'warning' ? 'text-warning text-xl font-semibold tabular-nums' : 'text-xl font-semibold tabular-nums'}>{value}</span>
    </div>
  )
}

export function GroupDetailPage() {
  const { id } = useParams()
  const { can, canAny } = useAuth()
  const query = useGroup(Number(id))
  const catalog = useAcademicCatalog()
  const [editing, setEditing] = useState(false)
  const [adding, setAdding] = useState(false)
  const [hoursFor, setHoursFor] = useState<Offering | null>(null)
  const [hours, setHours] = useState('')
  const [removing, setRemoving] = useState<Offering | null>(null)
  const updateHours = useUpdateOfferingHours()
  const remove = useRemoveOffering()
  useBreadcrumbLabel(`/grupos/${id}`, query.data?.code)

  if (query.isLoading) return <Skeleton className="h-96 rounded-xl" />
  if (query.isError || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  const g = query.data
  const closed = g.academic_period.is_closed
  const canAssign = can('teaching_assignments.manage') && !closed
  const canManageSubjects = canAny(['groups.update', 'teaching_assignments.manage']) && !closed
  const offerings = g.offerings ?? []
  const pending = offerings.filter((o) => !o.teacher).length

  const saveHours = async () => {
    if (!hoursFor) return
    try {
      await updateHours.mutateAsync({ offeringId: hoursFor.id, weekly_hours: Number(hours) })
      toast.success('Intensidad horaria actualizada')
      setHoursFor(null)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible actualizar las horas.')
    }
  }

  const confirmRemove = async () => {
    if (!removing) return
    try {
      await remove.mutateAsync(removing.id)
      toast.success(`${removing.subject.name} retirada del grupo`)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible retirar la asignatura.')
    } finally {
      setRemoving(null)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={`Grupo ${g.code} · ${g.name}`}
        description={`${g.academic_level.name} · ${g.campus.name} · Jornada ${g.shift.name.toLowerCase()} · ${g.academic_period.name}`}
        actions={
          <>
            {closed && <Badge variant="secondary">Periodo cerrado</Badge>}
            {!g.is_active && <Badge variant="destructive">Inactivo</Badge>}
            {can('schedules.view') && <Button asChild variant="outline"><Link to={`/horarios?vista=grupo&id=${g.id}`}><CalendarDays /> Horario</Link></Button>}
            {can('groups.update') && !closed && <Button variant="outline" onClick={() => setEditing(true)}><Pencil /> Editar</Button>}
            {canManageSubjects && <Button onClick={() => setAdding(true)}><Plus /> Agregar asignaturas</Button>}
          </>
        }
      />

      <Card className="py-5">
        <CardContent className="grid grid-cols-2 gap-4 sm:grid-cols-5">
          <Stat label="Asignaturas" value={String(offerings.length)} />
          <Stat label="Horas semanales" value={formatHours(g.weekly_hours ?? 0)} />
          <Stat label="Sin docente" value={String(pending)} tone={pending ? 'warning' : undefined} />
          <Stat label="Cupo" value={String(g.capacity)} />
          <div className="col-span-2 grid gap-0.5 sm:col-span-1">
            <span className="text-muted-foreground text-xs">Director de grupo</span>
            <span className="truncate font-medium">{g.homeroom_teacher?.name ?? 'Sin asignar'}</span>
          </div>
        </CardContent>
      </Card>

      <Card className="gap-0 py-0">
        {offerings.length === 0 ? (
          <EmptyState
            title="Este grupo aún no tiene asignaturas"
            description="Agregue las asignaturas del plan de estudios para poder asignar docentes."
            action={canManageSubjects ? <Button className="mt-2" onClick={() => setAdding(true)}><Plus /> Agregar asignaturas</Button> : undefined}
          />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Asignatura</TableHead>
                <TableHead className="text-right">Horas/sem.</TableHead>
                <TableHead className="hidden text-right md:table-cell">En horario</TableHead>
                <TableHead>Docente</TableHead>
                <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {offerings.map((o) => (
                <TableRow key={o.id} className={o.teacher ? undefined : 'bg-warning/5'}>
                  <TableCell className="whitespace-normal">
                    <span className="font-medium">{o.subject.name}</span>
                    <span className="text-muted-foreground block text-xs">{o.subject.code}{o.subject.area ? ` · ${o.subject.area}` : ''}</span>
                  </TableCell>
                  <TableCell className="text-right tabular-nums">{formatHours(o.weekly_hours)}</TableCell>
                  <TableCell className="hidden text-right tabular-nums md:table-cell">
                    {(() => {
                      const h = Math.round(((o.scheduled_minutes ?? 0) / (catalog.data?.class_minutes ?? 55)) * 10) / 10
                      return <span className={h < o.weekly_hours ? 'text-warning font-semibold' : 'text-muted-foreground'}>{formatHours(h)}</span>
                    })()}
                  </TableCell>
                  <TableCell>
                    {canAssign ? (
                      <TeacherAssignCell offering={o} />
                    ) : o.teacher ? (
                      <span>{o.teacher.name}</span>
                    ) : (
                      <Badge variant="outline">Sin docente</Badge>
                    )}
                  </TableCell>
                  <TableCell>
                    {canManageSubjects && (
                      <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                          <Button variant="ghost" size="icon" aria-label={`Acciones para ${o.subject.name}`}><MoreHorizontal /></Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                          <DropdownMenuItem onSelect={() => { setHoursFor(o); setHours(String(o.weekly_hours)) }}><Timer /> Cambiar horas</DropdownMenuItem>
                          <DropdownMenuItem variant="destructive" onSelect={() => setRemoving(o)}><Trash2 /> Retirar del grupo</DropdownMenuItem>
                        </DropdownMenuContent>
                      </DropdownMenu>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </Card>

      <GroupFormDialog open={editing} onOpenChange={setEditing} group={g} />
      <AddSubjectsDialog group={g} open={adding} onOpenChange={setAdding} />

      <Dialog open={!!hoursFor} onOpenChange={(o) => !o && setHoursFor(null)}>
        <DialogContent className="sm:max-w-sm">
          <DialogHeader>
            <DialogTitle>Horas de {hoursFor?.subject.name}</DialogTitle>
            <DialogDescription>Si tiene docente, se valida que no supere su carga máxima.</DialogDescription>
          </DialogHeader>
          <div className="grid gap-1.5">
            <Label htmlFor="offering-hours">Horas semanales</Label>
            <Input id="offering-hours" type="number" min="0.5" max="40" step="0.5" inputMode="decimal" value={hours} onChange={(e) => setHours(e.target.value)} />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setHoursFor(null)}>Cancelar</Button>
            <Button onClick={saveHours} disabled={updateHours.isPending || !(Number(hours) >= 0.5)}>Guardar</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <AlertDialog open={!!removing} onOpenChange={(o) => !o && setRemoving(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Retirar {removing?.subject.name} de {g.code}</AlertDialogTitle>
            <AlertDialogDescription>
              {removing?.teacher ? `Se retirará también la asignación de ${removing.teacher.name}. ` : ''}
              El historial de asignaciones se conserva en la auditoría.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={confirmRemove}>Retirar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
