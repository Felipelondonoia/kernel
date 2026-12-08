import { useEffect } from 'react'
import { useForm } from 'react-hook-form'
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
import { useChangeRequestMutations } from './api'
import { formatScore, parseScore, validationError } from './grade-logic'
import type { GradingScale } from './types'

export interface ChangeTarget {
  assessmentId: number
  assessmentTitle: string
  sseId: number
  studentName: string
  current: number | null
}

/** Una nota de un corte cerrado solo cambia con una solicitud que aprueba coordinación. */
export function ChangeRequestDialog({ target, onClose, scale }: { target: ChangeTarget | null; onClose: () => void; scale: GradingScale }) {
  const { create } = useChangeRequestMutations()
  const schema = z.object({
    requested_score: z.string().superRefine((v, ctx) => {
      const n = parseScore(v)
      if (n === null || n === undefined) ctx.addIssue({ code: 'custom', message: 'Ingrese una nota válida.' })
      else {
        const err = validationError(n, scale)
        if (err) ctx.addIssue({ code: 'custom', message: err })
        else if (n === target?.current) ctx.addIssue({ code: 'custom', message: 'La nota solicitada es igual a la actual.' })
      }
    }),
    reason: z.string().trim().min(10, 'Explique el motivo (mínimo 10 caracteres).').max(1000),
  })
  type Values = z.infer<typeof schema>
  const form = useForm<Values>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (target) form.reset({ requested_score: '', reason: '' })
  }, [target, form])

  const onSubmit = form.handleSubmit(async (v) => {
    if (!target) return
    try {
      await create.mutateAsync({ assessment_id: target.assessmentId, student_subject_enrollment_id: target.sseId, requested_score: parseScore(v.requested_score)!, reason: v.reason })
      toast.success('Solicitud enviada a coordinación')
      onClose()
    } catch (e) {
      applyServerErrors(e, form.setError)
    }
  })
  const { errors, isSubmitting } = form.formState

  return (
    <Dialog open={target !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Solicitar cambio de nota</DialogTitle>
          <DialogDescription>
            {target?.studentName} · {target?.assessmentTitle}. El corte está cerrado: el cambio se aplica cuando coordinación lo apruebe y queda registrado en el historial.
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} className="grid gap-4" noValidate>
          <div className="grid grid-cols-2 gap-4">
            <FormField id="current" label="Nota actual">
              <Input id="current" value={formatScore(target?.current ?? null, scale.decimals) || 'Sin nota'} disabled />
            </FormField>
            <FormField id="requested_score" label="Nota solicitada" error={errors.requested_score?.message}>
              <Input id="requested_score" inputMode="decimal" autoFocus aria-invalid={!!errors.requested_score} {...form.register('requested_score')} />
            </FormField>
          </div>
          <FormField id="reason" label="Motivo" error={errors.reason?.message}>
            <Textarea id="reason" rows={3} aria-invalid={!!errors.reason} {...form.register('reason')} />
          </FormField>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              Cancelar
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="animate-spin" />} Enviar solicitud
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
