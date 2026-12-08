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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import type { Subject } from '@/types/api'
import { useAcademicCatalog, useSaveSubject } from '@/features/academic/api'

const NONE = '__none__'

const schema = z.object({
  code: z.string().trim().min(1, 'Ingrese el código.').max(30).regex(/^[A-Za-z0-9_-]+$/, 'Use letras, números, guion o guion bajo.'),
  name: z.string().trim().min(3, 'Ingrese el nombre.').max(150),
  knowledge_area_id: z.string(),
  default_weekly_hours: z.coerce.number<string>().min(0.5, 'Mínimo 0,5 horas.').max(40, 'Máximo 40 horas.'),
  default_credits: z.string(),
  description: z.string().max(2000),
})
type Values = z.infer<typeof schema>

export function SubjectFormDialog({ open, onOpenChange, subject }: { open: boolean; onOpenChange: (o: boolean) => void; subject?: Subject | null }) {
  const catalog = useAcademicCatalog()
  const save = useSaveSubject()
  const form = useForm<z.input<typeof schema>, unknown, Values>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (open) {
      form.reset({
        code: subject?.code ?? '',
        name: subject?.name ?? '',
        knowledge_area_id: subject?.knowledge_area ? String(subject.knowledge_area.id) : NONE,
        default_weekly_hours: String(subject?.default_weekly_hours ?? 2),
        default_credits: subject?.default_credits != null ? String(subject.default_credits) : '',
        description: subject?.description ?? '',
      })
    }
  }, [open, subject, form])

  const onSubmit = form.handleSubmit(async (v) => {
    try {
      await save.mutateAsync({
        id: subject?.id,
        payload: {
          code: v.code.toUpperCase(),
          name: v.name,
          knowledge_area_id: v.knowledge_area_id === NONE ? null : Number(v.knowledge_area_id),
          default_weekly_hours: v.default_weekly_hours,
          default_credits: v.default_credits ? Number(v.default_credits) : null,
          description: v.description || null,
        },
      })
      toast.success(subject ? 'Asignatura actualizada' : 'Asignatura creada')
      onOpenChange(false)
    } catch (e) {
      applyServerErrors(e, form.setError)
    }
  })
  const { errors, isSubmitting } = form.formState
  const areaId = useWatch({ control: form.control, name: 'knowledge_area_id' })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{subject ? 'Editar asignatura' : 'Nueva asignatura'}</DialogTitle>
          <DialogDescription>La intensidad horaria es el valor sugerido al agregarla a un grupo; cada grupo puede ajustarla.</DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} className="grid gap-4" noValidate>
          <div className="grid gap-4 sm:grid-cols-[8rem_1fr]">
            <FormField id="code" label="Código" error={errors.code?.message}>
              <Input id="code" className="uppercase" aria-invalid={!!errors.code} {...form.register('code')} />
            </FormField>
            <FormField id="name" label="Nombre" error={errors.name?.message}>
              <Input id="name" aria-invalid={!!errors.name} {...form.register('name')} />
            </FormField>
          </div>
          <FormField id="knowledge_area_id" label="Área de formación" error={errors.knowledge_area_id?.message}>
            <Select value={areaId} onValueChange={(v) => form.setValue('knowledge_area_id', v)}>
              <SelectTrigger id="knowledge_area_id" className="w-full">
                <SelectValue placeholder="Seleccione" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={NONE}>Sin área</SelectItem>
                {catalog.data?.knowledge_areas.map((a) => (
                  <SelectItem key={a.id} value={String(a.id)}>
                    {a.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="default_weekly_hours" label="Horas semanales" error={errors.default_weekly_hours?.message}>
              <Input id="default_weekly_hours" type="number" step="0.5" min="0.5" inputMode="decimal" aria-invalid={!!errors.default_weekly_hours} {...form.register('default_weekly_hours')} />
            </FormField>
            <FormField id="default_credits" label="Créditos (educación superior)" error={errors.default_credits?.message} hint="Déjelo vacío si no aplica.">
              <Input id="default_credits" type="number" min="0" inputMode="numeric" {...form.register('default_credits')} />
            </FormField>
          </div>
          <FormField id="description" label="Descripción" error={errors.description?.message}>
            <Textarea id="description" rows={2} {...form.register('description')} />
          </FormField>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Cancelar
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="animate-spin" />}
              {subject ? 'Guardar cambios' : 'Crear asignatura'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
