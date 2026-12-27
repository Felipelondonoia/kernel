import { useEffect } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { z } from 'zod'
import { applyServerErrors } from '@/lib/form'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useAssessmentMutations } from './api'
import { CATEGORY_LABELS, formatWeight } from './grade-logic'
import type { Assessment, Category } from './types'

const NONE = '__none__'

export function AssessmentDialog({
  open,
  onOpenChange,
  assessment,
  offeringId,
  periodId,
  weightTotal,
}: {
  open: boolean
  onOpenChange: (o: boolean) => void
  assessment: Assessment | null
  offeringId: number
  periodId: number
  weightTotal: number
}) {
  const { create, update } = useAssessmentMutations()
  const available = Math.round((100 - weightTotal + (assessment?.weight ?? 0)) * 100) / 100
  const schema = z.object({
    title: z.string().trim().min(2, 'Ingrese el nombre de la actividad.').max(150),
    category: z.string(),
    weight: z.coerce
      .number<string>({ error: 'Ingrese el porcentaje.' })
      .min(1, 'Mínimo 1 %.')
      .max(available, available > 0 ? `Disponible: ${formatWeight(available)}.` : 'Ya se asignó el 100 % del corte.'),
    due_date: z.string(),
    description: z.string().trim().max(1000, 'Máximo 1000 caracteres.'),
    accepts_submissions: z.boolean(),
  })
  type Values = z.infer<typeof schema>
  const form = useForm<z.input<typeof schema>, unknown, Values>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (open) {
      form.reset({
        title: assessment?.title ?? '',
        category: assessment?.category ?? NONE,
        weight: String(assessment?.weight ?? (available > 0 ? available : '')),
        due_date: assessment?.due_date ?? '',
        description: assessment?.description ?? '',
        accepts_submissions: assessment?.accepts_submissions ?? false,
      })
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, assessment])

  const onSubmit = form.handleSubmit(async (v) => {
    const payload = { title: v.title, category: v.category === NONE ? null : (v.category as Category), weight: v.weight, due_date: v.due_date || null, description: v.description || null, accepts_submissions: v.accepts_submissions }
    try {
      if (assessment) await update.mutateAsync({ id: assessment.id, ...payload })
      else await create.mutateAsync({ ...payload, subject_offering_id: offeringId, assessment_period_id: periodId })
      toast.success(assessment ? 'Actividad actualizada' : 'Actividad creada')
      onOpenChange(false)
    } catch (e) {
      applyServerErrors(e, form.setError)
    }
  })
  const { errors, isSubmitting } = form.formState
  const category = useWatch({ control: form.control, name: 'category' })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{assessment ? 'Editar actividad' : 'Nueva actividad evaluativa'}</DialogTitle>
          <DialogDescription>
            Los porcentajes de las actividades del corte deben sumar 100 %. Asignado: {formatWeight(weightTotal)}.
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} className="grid gap-4" noValidate>
          <FormField id="title" label="Nombre" error={errors.title?.message}>
            <Input id="title" placeholder="Ej.: Taller de fracciones" aria-invalid={!!errors.title} {...form.register('title')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-3">
            <FormField id="category" label="Componente" error={errors.category?.message}>
              <Select value={category} onValueChange={(v) => form.setValue('category', v)}>
                <SelectTrigger id="category" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={NONE}>Sin componente</SelectItem>
                  {Object.entries(CATEGORY_LABELS).map(([k, l]) => (
                    <SelectItem key={k} value={k}>
                      {l}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>
            <FormField id="weight" label="Porcentaje (%)" error={errors.weight?.message} hint={`Disponible: ${formatWeight(Math.max(available, 0))}`}>
              <Input id="weight" inputMode="decimal" aria-invalid={!!errors.weight} {...form.register('weight')} />
            </FormField>
            <FormField id="due_date" label="Fecha" error={errors.due_date?.message}>
              <Input id="due_date" type="date" {...form.register('due_date')} />
            </FormField>
          </div>
          <FormField id="description" label="Indicaciones para el estudiante (opcional)" error={errors.description?.message}>
            <Textarea id="description" rows={2} {...form.register('description')} />
          </FormField>
          <label className="flex items-start gap-3 text-sm">
            <input type="checkbox" className="accent-primary mt-0.5 size-4" disabled={!!assessment?.quiz} {...form.register('accepts_submissions')} />
            <span>
              Recibir entregas en la plataforma
              <span className="text-muted-foreground block text-xs">
                {assessment?.quiz ? 'No disponible: esta actividad es una prueba en línea.' : 'Los estudiantes suben su trabajo en «Mis actividades» y usted lo revisa desde la planilla.'}
              </span>
            </span>
          </label>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Cancelar
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="animate-spin" />} Guardar
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
