import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Link } from 'react-router'
import { ClipboardCheck, Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { z } from 'zod'
import { Choice } from '@/components/common/choice'
import { FormField } from '@/components/common/form-field'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { CATEGORY_LABELS, formatWeight } from '@/features/grades/grade-logic'
import type { Category } from '@/features/grades/types'
import { errorText } from '@/lib/api-errors'
import { applyServerErrors } from '@/lib/form'
import { cn } from '@/lib/utils'
import { usePlanActivityMutations } from './api'
import type { PlanActivity, PlanDetail, PlanUnit } from './types'

const NONE = 'none'
const dayFmt = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short' })

/** Actividades evaluativas del corte: son las mismas de la planilla de notas. */
export function PlanActivities({ detail, editable }: { detail: PlanDetail; editable: boolean }) {
  const units = detail.plan?.units ?? []
  const [editing, setEditing] = useState<PlanActivity | 'new' | null>(null)
  const [deleting, setDeleting] = useState<PlanActivity | null>(null)
  const { remove } = usePlanActivityMutations(detail.offering.id, detail.assessment_period.id)
  const total = detail.weight_total
  const ok = Math.abs(total - 100) < 0.01
  const unitName = (id: number | null) => units.findIndex((u) => u.id === id)

  return (
    <Card>
      <CardHeader className="flex flex-row items-start justify-between gap-3">
        <div>
          <CardTitle className="text-base">Actividades evaluativas *</CardTitle>
          <CardDescription>
            Son las actividades de la planilla de notas: lo que agregue o cambie aquí se ve de inmediato en Calificaciones. Deben sumar 100 %.
          </CardDescription>
        </div>
        <div className="flex shrink-0 gap-2">
          <Button variant="ghost" size="sm" asChild>
            <Link to={`/calificaciones/${detail.offering.id}?corte=${detail.assessment_period.id}`}><ClipboardCheck /> Planilla</Link>
          </Button>
          {editable && <Button size="sm" onClick={() => setEditing('new')} disabled={total >= 100}><Plus /> Actividad</Button>}
        </div>
      </CardHeader>
      <CardContent className="space-y-3">
        <div className="flex items-center gap-3" aria-label={`Porcentaje asignado: ${formatWeight(total)}`}>
          <div className="bg-muted h-2 flex-1 overflow-hidden rounded-full">
            <div className={cn('h-full rounded-full', ok ? 'bg-success' : total > 100 ? 'bg-destructive' : 'bg-primary')} style={{ width: `${Math.min(total, 100)}%` }} />
          </div>
          <span className={cn('text-sm font-medium tabular-nums', !ok && 'text-amber-700 dark:text-amber-300')}>{formatWeight(total)}</span>
        </div>
        {detail.activities.length === 0 ? (
          <p className="text-muted-foreground rounded-lg border border-dashed p-4 text-center text-sm">Aún no hay actividades en este corte.</p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Actividad</TableHead>
                <TableHead className="hidden md:table-cell">Unidad</TableHead>
                <TableHead className="hidden sm:table-cell">Fecha</TableHead>
                <TableHead className="text-right">%</TableHead>
                {editable && <TableHead className="w-0" />}
              </TableRow>
            </TableHeader>
            <TableBody>
              {detail.activities.map((a) => {
                const u = unitName(a.lesson_plan_unit_id)
                return (
                  <TableRow key={a.id}>
                    <TableCell>
                      <div className="font-medium">{a.title}{a.category && <span className="text-muted-foreground ml-2 text-xs font-normal">{CATEGORY_LABELS[a.category]}</span>}</div>
                      {a.description && <div className="text-muted-foreground text-xs">{a.description}</div>}
                      {a.graded_count > 0 && <div className="text-muted-foreground text-xs">{a.graded_count} notas registradas</div>}
                    </TableCell>
                    <TableCell className="hidden text-sm md:table-cell">{u >= 0 ? `${u + 1}. ${units[u].title}` : <span className="text-muted-foreground">—</span>}</TableCell>
                    <TableCell className="hidden text-sm sm:table-cell">{a.due_date ? dayFmt.format(new Date(`${a.due_date}T12:00:00`)) : '—'}</TableCell>
                    <TableCell className="text-right tabular-nums">{formatWeight(a.weight)}</TableCell>
                    {editable && (
                      <TableCell>
                        <div className="flex">
                          <Button variant="ghost" size="icon" onClick={() => setEditing(a)} aria-label={`Editar ${a.title}`}><Pencil /></Button>
                          <Button variant="ghost" size="icon" onClick={() => setDeleting(a)} aria-label={`Eliminar ${a.title}`} disabled={a.graded_count > 0} title={a.graded_count > 0 ? 'Tiene notas registradas' : undefined}><Trash2 /></Button>
                        </div>
                      </TableCell>
                    )}
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
        )}
      </CardContent>
      {editing !== null && (
        <ActivityDialog detail={detail} units={units} activity={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />
      )}
      <AlertDialog open={deleting !== null} onOpenChange={(o) => !o && setDeleting(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Eliminar «{deleting?.title}»?</AlertDialogTitle>
            <AlertDialogDescription>También desaparece de la planilla de notas. No tiene notas registradas.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={async () => {
                if (!deleting) return
                try {
                  await remove.mutateAsync(deleting.id)
                  toast.success('Actividad eliminada.')
                } catch (e) {
                  toast.error(errorText(e))
                }
              }}
            >
              Eliminar
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </Card>
  )
}

function ActivityDialog({ detail, units, activity, onClose }: { detail: PlanDetail; units: PlanUnit[]; activity: PlanActivity | null; onClose: () => void }) {
  const corte = detail.assessment_period
  const { create, update } = usePlanActivityMutations(detail.offering.id, corte.id)
  const available = Math.round((100 - detail.weight_total + (activity?.weight ?? 0)) * 100) / 100
  const schema = z.object({
    title: z.string().trim().min(2, 'Escriba el nombre de la actividad.').max(150),
    description: z.string().max(1000),
    category: z.string(),
    unit: z.string(),
    weight: z.coerce.number<string>({ error: 'Escriba el porcentaje.' }).min(1, 'Mínimo 1 %.').max(available, `Disponible: ${formatWeight(available)}.`),
    due_date: z.string().refine((d) => !d || (d >= corte.starts_on && d <= corte.ends_on), 'La fecha debe quedar dentro del corte.'),
  })
  type V = z.infer<typeof schema>
  const form = useForm<z.input<typeof schema>, unknown, V>({ resolver: zodResolver(schema) })
  const { errors, isSubmitting } = form.formState

  useEffect(() => {
    form.reset({
      title: activity?.title ?? '',
      description: activity?.description ?? '',
      category: activity?.category ?? NONE,
      unit: activity?.lesson_plan_unit_id ? String(activity.lesson_plan_unit_id) : NONE,
      weight: String(activity?.weight ?? available),
      due_date: activity?.due_date ?? '',
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [activity])

  const onSubmit = form.handleSubmit(async (v) => {
    const unitId = v.unit === NONE ? null : Number(v.unit)
    // Si no se eligió fecha, se toma el último día de la unidad.
    const due = v.due_date || (unitId ? units.find((u) => u.id === unitId)?.ends_on ?? null : null)
    const payload = { title: v.title.trim(), description: v.description.trim() || null, category: v.category === NONE ? null : (v.category as Category),
      weight: v.weight, due_date: due, lesson_plan_unit_id: unitId }
    try {
      if (activity) await update.mutateAsync({ id: activity.id, ...payload })
      else await create.mutateAsync(payload)
      toast.success(activity ? 'Actividad actualizada.' : 'Actividad agregada al plan y a la planilla.')
      onClose()
    } catch (e) {
      applyServerErrors(e, form.setError, { lesson_plan_unit_id: 'unit' })
      toast.error(errorText(e))
    }
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{activity ? 'Editar actividad' : 'Nueva actividad'}</DialogTitle>
          <DialogDescription>Disponible en el corte: {formatWeight(Math.max(available, 0))}.</DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} noValidate className="grid gap-4">
          <FormField id="act-title" label="Nombre" error={errors.title?.message}>
            <Input id="act-title" placeholder="Ej.: Taller de comprensión lectora" aria-invalid={!!errors.title} {...form.register('title')} />
          </FormField>
          <FormField id="act-description" label="Descripción (opcional)" error={errors.description?.message}>
            <Textarea id="act-description" rows={2} {...form.register('description')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="act-unit" label="Unidad">
              <Choice id="act-unit" value={form.watch('unit')} onChange={(v) => form.setValue('unit', v)}
                options={[{ value: NONE, label: 'Sin unidad' }, ...units.map((u, i) => ({ value: String(u.id), label: `${i + 1}. ${u.title}` }))]} />
            </FormField>
            <FormField id="act-category" label="Componente">
              <Choice id="act-category" value={form.watch('category')} onChange={(v) => form.setValue('category', v)}
                options={[{ value: NONE, label: 'Sin componente' }, ...Object.entries(CATEGORY_LABELS).map(([value, label]) => ({ value, label }))]} />
            </FormField>
            <FormField id="act-weight" label="Porcentaje (%)" error={errors.weight?.message}>
              <Input id="act-weight" inputMode="decimal" aria-invalid={!!errors.weight} {...form.register('weight')} />
            </FormField>
            <FormField id="act-date" label="Fecha" error={errors.due_date?.message} hint="Si la deja vacía, se usa el fin de la unidad.">
              <Input id="act-date" type="date" min={corte.starts_on} max={corte.ends_on} {...form.register('due_date')} />
            </FormField>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={isSubmitting}>{isSubmitting && <Loader2 className="animate-spin" />} Guardar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
