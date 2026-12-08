import { useEffect } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { z } from 'zod'
import { useAcademicCatalog, useActiveSubjects, useSaveGroup, useTeachers, type GroupPayload } from '@/features/academic/api'
import { useClassrooms } from '@/features/schedules/api'
import { applyServerErrors } from '@/lib/form'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Group } from '@/types/api'

const NONE = '__none__'
const required = (msg: string) => z.string().min(1, msg)

const schema = z.object({
  academic_period_id: required('Seleccione el periodo.'),
  academic_level_id: required('Seleccione el grado o nivel.'),
  campus_id: required('Seleccione la sede.'),
  shift_id: required('Seleccione la jornada.'),
  code: z.string().trim().min(1, 'Ingrese el código.').max(30).regex(/^[A-Za-z0-9-]+$/, 'Solo letras, números y guion.'),
  name: z.string().trim().min(2, 'Ingrese el nombre.').max(80),
  capacity: z.string().refine((v) => Number.isInteger(Number(v)) && Number(v) >= 1 && Number(v) <= 200, 'Entre 1 y 200 estudiantes.'),
  homeroom_teacher_id: z.string(),
  classroom_id: z.string(),
  subject_ids: z.array(z.number()),
})
type Values = z.infer<typeof schema>

export function GroupFormDialog({ open, onOpenChange, group, defaultPeriodId, onSaved }: {
  open: boolean
  onOpenChange: (o: boolean) => void
  group?: Group | null
  defaultPeriodId?: number | null
  onSaved?: (g: Group) => void
}) {
  const editing = !!group
  const catalog = useAcademicCatalog()
  const subjects = useActiveSubjects(open && !editing)
  const teachers = useTeachers({ per_page: 100, sort: 'name', filter: { status: 'active' } }, open)
  const save = useSaveGroup()
  const classrooms = useClassrooms({ only_active: true })
  const form = useForm<Values>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (!open) return
    form.reset({
      academic_period_id: String(group?.academic_period.id ?? defaultPeriodId ?? catalog.data?.current_period_id ?? ''),
      academic_level_id: group ? String(group.academic_level.id) : '',
      campus_id: group ? String(group.campus.id) : String(catalog.data?.campuses[0]?.id ?? ''),
      shift_id: group ? String(group.shift.id) : String(catalog.data?.shifts[0]?.id ?? ''),
      code: group?.code ?? '',
      name: group?.name ?? '',
      capacity: String(group?.capacity ?? 35),
      homeroom_teacher_id: group?.homeroom_teacher ? String(group.homeroom_teacher.id) : NONE,
      classroom_id: group?.classroom ? String(group.classroom.id) : NONE,
      subject_ids: [],
    })
  }, [open, group, defaultPeriodId, catalog.data, form])

  const onSubmit = form.handleSubmit(async (v) => {
    const payload: GroupPayload = {
      academic_period_id: Number(v.academic_period_id), academic_level_id: Number(v.academic_level_id), campus_id: Number(v.campus_id),
      shift_id: Number(v.shift_id), code: v.code.toUpperCase(), name: v.name, capacity: Number(v.capacity),
      homeroom_teacher_id: v.homeroom_teacher_id === NONE ? null : Number(v.homeroom_teacher_id),
      classroom_id: v.classroom_id === NONE ? null : Number(v.classroom_id),
    }
    if (!editing) payload.subject_ids = v.subject_ids
    try {
      const saved = await save.mutateAsync({ id: group?.id, payload })
      toast.success(editing ? 'Grupo actualizado' : 'Grupo creado')
      onOpenChange(false)
      onSaved?.(saved)
    } catch (e) {
      applyServerErrors(e, form.setError)
    }
  })

  const { errors, isSubmitting } = form.formState
  const openPeriods = catalog.data?.academic_periods.filter((p) => p.status !== 'closed') ?? []
  const SelectField = ({ name, id, label, options, placeholder }: { name: keyof Values; id: string; label: string; options: { value: string; label: string }[]; placeholder?: string }) => (
    <FormField id={id} label={label} error={errors[name]?.message as string | undefined}>
      <Controller control={form.control} name={name} render={({ field }) => (
        <Select value={field.value as string} onValueChange={field.onChange} disabled={editing && name === 'academic_period_id'}>
          <SelectTrigger id={id} className="w-full" aria-invalid={!!errors[name]}><SelectValue placeholder={placeholder ?? 'Seleccione'} /></SelectTrigger>
          <SelectContent>{options.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}</SelectContent>
        </Select>
      )} />
    </FormField>
  )

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{editing ? `Editar grupo ${group.code}` : 'Nuevo grupo'}</DialogTitle>
          <DialogDescription>{editing ? 'El periodo de un grupo no se cambia.' : 'Puede agregar asignaturas ahora o después, desde el detalle del grupo.'}</DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} className="grid gap-4" noValidate>
          <div className="grid gap-4 sm:grid-cols-2">
            {SelectField({ name: 'academic_period_id', id: 'academic_period_id', label: 'Periodo académico', options: (editing ? catalog.data?.academic_periods ?? [] : openPeriods).map((p) => ({ value: String(p.id), label: `${p.name} · ${p.status_label}` })) })}
            <FormField id="academic_level_id" label="Grado o nivel" error={errors.academic_level_id?.message}>
              <Controller control={form.control} name="academic_level_id" render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="academic_level_id" className="w-full" aria-invalid={!!errors.academic_level_id}><SelectValue placeholder="Seleccione" /></SelectTrigger>
                  <SelectContent>
                    {catalog.data?.programs.flatMap((p) => p.levels.map((l) => (
                      <SelectItem key={l.id} value={String(l.id)}>{l.name}{catalog.data!.programs.length > 1 ? ` · ${p.name}` : ''}</SelectItem>
                    )))}
                  </SelectContent>
                </Select>
              )} />
            </FormField>
            {SelectField({ name: 'campus_id', id: 'campus_id', label: 'Sede', options: catalog.data?.campuses.map((c) => ({ value: String(c.id), label: c.name })) ?? [] })}
            {SelectField({ name: 'shift_id', id: 'shift_id', label: 'Jornada', options: catalog.data?.shifts.map((s) => ({ value: String(s.id), label: s.name })) ?? [] })}
          </div>
          <div className="grid gap-4 sm:grid-cols-[8rem_1fr_8rem]">
            <FormField id="code" label="Código" error={errors.code?.message}>
              <Input id="code" className="uppercase" placeholder="603" aria-invalid={!!errors.code} {...form.register('code')} />
            </FormField>
            <FormField id="name" label="Nombre" error={errors.name?.message}>
              <Input id="name" placeholder="Sexto C" aria-invalid={!!errors.name} {...form.register('name')} />
            </FormField>
            <FormField id="capacity" label="Cupo" error={errors.capacity?.message}>
              <Input id="capacity" type="number" min="1" max="200" inputMode="numeric" aria-invalid={!!errors.capacity} {...form.register('capacity')} />
            </FormField>
          </div>
          {SelectField({ name: 'classroom_id', id: 'classroom_id', label: 'Aula habitual', options: [{ value: NONE, label: 'Sin aula fija' }, ...(classrooms.data?.data.map((c) => ({ value: String(c.id), label: `${c.name} · ${c.campus.name}` })) ?? [])] })}
          {SelectField({ name: 'homeroom_teacher_id', id: 'homeroom_teacher_id', label: 'Director de grupo', options: [{ value: NONE, label: 'Sin director' }, ...(teachers.data?.data.map((t) => ({ value: String(t.id), label: t.full_name })) ?? [])] })}
          {!editing && (
            <fieldset className="grid gap-2">
              <div className="flex items-center justify-between">
                <legend className="text-sm font-semibold">Asignaturas del grupo</legend>
                <Button type="button" variant="link" size="sm" className="h-auto p-0" onClick={() => form.setValue('subject_ids', subjects.data?.data.map((s) => s.id) ?? [])}>Seleccionar todas</Button>
              </div>
              <Controller control={form.control} name="subject_ids" render={({ field }) => (
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                  {subjects.data?.data.map((s) => (
                    <Label key={s.id} className="font-normal">
                      <Checkbox checked={field.value.includes(s.id)} onCheckedChange={(on) => field.onChange(on ? [...field.value, s.id] : field.value.filter((x) => x !== s.id))} />
                      {s.name} <span className="text-muted-foreground text-xs tabular-nums">{s.default_weekly_hours} h</span>
                    </Label>
                  ))}
                </div>
              )} />
            </fieldset>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="animate-spin" />}
              {editing ? 'Guardar cambios' : 'Crear grupo'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
