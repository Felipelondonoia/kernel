import { useState } from 'react'
import { Link } from 'react-router'
import { CalendarDays, Loader2, Pencil, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useAcademicCatalog } from '@/features/academic/api'
import { useClassroomStatus, useClassrooms, useSaveClassroom } from '@/features/schedules/api'
import { Can } from '@/components/common/can'
import { FormField } from '@/components/common/form-field'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ApiError } from '@/lib/api'
import { formatHours } from '@/lib/utils'
import type { Classroom } from '@/types/api'

export function ClassroomsPage() {
  const { can } = useAuth()
  const query = useClassrooms()
  const status = useClassroomStatus()
  const [editing, setEditing] = useState<Classroom | null | undefined>(undefined)

  return (
    <div className="space-y-6">
      <PageHeader
        title="Aulas y espacios"
        description="Espacios disponibles para programar clases y su ocupación semanal en el periodo vigente."
        actions={<Can permission="academic_structure.create"><Button onClick={() => setEditing(null)}><Plus /> Nuevo espacio</Button></Can>}
      />
      <Card className="gap-0 py-0">
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Espacio</TableHead>
                <TableHead className="hidden sm:table-cell">Sede</TableHead>
                <TableHead className="hidden md:table-cell">Tipo</TableHead>
                <TableHead className="text-right">Capacidad</TableHead>
                <TableHead className="text-right">Uso semanal</TableHead>
                <TableHead>Activo</TableHead>
                <TableHead className="w-20"><span className="sr-only">Acciones</span></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={7} />
              ) : !query.data?.data.length ? (
                <TableRow><TableCell colSpan={7}><EmptyState title="No hay espacios registrados" /></TableCell></TableRow>
              ) : (
                query.data.data.map((c) => (
                  <TableRow key={c.id}>
                    <TableCell><span className="font-medium">{c.name}</span> <code className="text-muted-foreground text-xs">{c.code}</code></TableCell>
                    <TableCell className="hidden sm:table-cell">{c.campus.name}</TableCell>
                    <TableCell className="text-muted-foreground hidden md:table-cell">{c.classroom_type_label}</TableCell>
                    <TableCell className="text-right tabular-nums">{c.capacity}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatHours((c.weekly_minutes ?? 0) / 60)} h</TableCell>
                    <TableCell>
                      <Switch checked={c.is_active} disabled={!can('academic_structure.delete') || status.isPending} aria-label={`${c.is_active ? 'Inactivar' : 'Activar'} ${c.name}`}
                        onCheckedChange={async (v) => {
                          try { await status.mutateAsync({ id: c.id, is_active: v }); toast.success(v ? 'Espacio activado' : 'Espacio inactivado') } catch (e) { toast.error(e instanceof Error ? e.message : 'No fue posible cambiar el estado.') }
                        }} />
                    </TableCell>
                    <TableCell className="flex gap-1">
                      {can('schedules.view') && <Button asChild variant="ghost" size="icon" aria-label={`Horario de ${c.name}`}><Link to={`/horarios?vista=aula&id=${c.id}`}><CalendarDays /></Link></Button>}
                      {can('academic_structure.update') && <Button variant="ghost" size="icon" aria-label={`Editar ${c.name}`} onClick={() => setEditing(c)}><Pencil /></Button>}
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        )}
      </Card>
      <Dialog open={editing !== undefined} onOpenChange={(o) => !o && setEditing(undefined)}>
        <DialogContent>{editing !== undefined && <ClassroomForm classroom={editing} types={query.data?.meta.types ?? []} onDone={() => setEditing(undefined)} />}</DialogContent>
      </Dialog>
    </div>
  )
}

function ClassroomForm({ classroom, types, onDone }: { classroom: Classroom | null; types: { value: string; label: string }[]; onDone: () => void }) {
  const catalog = useAcademicCatalog()
  const save = useSaveClassroom()
  const [v, setV] = useState({
    campus_id: String(classroom?.campus.id ?? catalog.data?.campuses[0]?.id ?? ''), code: classroom?.code ?? '', name: classroom?.name ?? '',
    classroom_type: classroom?.classroom_type ?? 'classroom', capacity: String(classroom?.capacity ?? 40),
  })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const set = (k: keyof typeof v) => (val: string) => setV((cur) => ({ ...cur, [k]: val }))

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    try {
      await save.mutateAsync({ id: classroom?.id, payload: { ...v, campus_id: Number(v.campus_id), capacity: Number(v.capacity) } })
      toast.success(classroom ? 'Espacio actualizado' : 'Espacio creado')
      onDone()
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, m]) => [k, m[0]])))
      else toast.error(err instanceof Error ? err.message : 'No fue posible guardar.')
    }
  }

  return (
    <form onSubmit={submit} className="grid gap-4" noValidate>
      <DialogHeader>
        <DialogTitle>{classroom ? `Editar ${classroom.name}` : 'Nuevo espacio'}</DialogTitle>
        <DialogDescription>La capacidad se compara con el cupo del grupo al programar.</DialogDescription>
      </DialogHeader>
      <div className="grid gap-4 sm:grid-cols-2">
        <FormField id="campus_id" label="Sede" error={errors.campus_id}>
          <Select value={v.campus_id} onValueChange={set('campus_id')}><SelectTrigger id="campus_id" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>{catalog.data?.campuses.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}</SelectContent></Select>
        </FormField>
        <FormField id="classroom_type" label="Tipo" error={errors.classroom_type}>
          <Select value={v.classroom_type} onValueChange={set('classroom_type')}><SelectTrigger id="classroom_type" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>{types.map((t) => <SelectItem key={t.value} value={t.value}>{t.label}</SelectItem>)}</SelectContent></Select>
        </FormField>
      </div>
      <div className="grid gap-4 sm:grid-cols-[7rem_1fr_7rem]">
        <FormField id="code" label="Código" error={errors.code}><Input id="code" className="uppercase" value={v.code} aria-invalid={!!errors.code} onChange={(e) => set('code')(e.target.value)} /></FormField>
        <FormField id="name" label="Nombre" error={errors.name}><Input id="name" value={v.name} aria-invalid={!!errors.name} onChange={(e) => set('name')(e.target.value)} /></FormField>
        <FormField id="capacity" label="Capacidad" error={errors.capacity}><Input id="capacity" type="number" min={1} inputMode="numeric" value={v.capacity} aria-invalid={!!errors.capacity} onChange={(e) => set('capacity')(e.target.value)} /></FormField>
      </div>
      <DialogFooter>
        <Button type="button" variant="outline" onClick={onDone}>Cancelar</Button>
        <Button type="submit" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
      </DialogFooter>
    </form>
  )
}
