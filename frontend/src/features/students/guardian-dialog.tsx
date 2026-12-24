import { useEffect } from 'react'
import { useForm } from 'react-hook-form'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { useStudentAction } from './api'
import { applyNestedErrors, clean, emptyGuardian, type GuardianFormValues } from './form-utils'
import { GuardianFields } from './guardian-fields'
import type { Student, StudentGuardian } from './types'

interface Values { g: GuardianFormValues }

function toValues(g: StudentGuardian | null | undefined, first: boolean): GuardianFormValues {
  if (!g) return { ...emptyGuardian(), is_primary: first }
  const v = (x: string | null) => x ?? ''
  return {
    person: {
      document_type: g.person.document_type ?? 'CC', document_number: v(g.person.document_number), first_name: g.person.first_name, middle_name: v(g.person.middle_name),
      last_name: g.person.last_name, second_last_name: v(g.person.second_last_name), mobile: v(g.person.mobile), phone: v(g.person.phone), email: v(g.person.email),
      address: v(g.person.address), city: v(g.person.city),
    },
    relationship: g.relationship, occupation: v(g.occupation), workplace: v(g.workplace), is_primary: g.is_primary,
    lives_with_student: g.lives_with_student, can_pick_up: g.can_pick_up, is_financial_responsible: g.is_financial_responsible,
  }
}

/** `guardian` undefined = cerrado; null = nuevo; objeto = edición. */
export function GuardianDialog({ student, guardian, onClose }: { student: Student; guardian: StudentGuardian | null | undefined; onClose: () => void }) {
  const open = guardian !== undefined
  const editing = !!guardian
  const action = useStudentAction(student.id)
  const form = useForm<Values>({ defaultValues: { g: toValues(null, false) } })

  useEffect(() => {
    if (open) form.reset({ g: toValues(guardian, !student.guardians?.length) })
  }, [open, guardian, student.guardians?.length, form])

  async function onSubmit({ g }: Values) {
    const body = clean(g) as unknown as Record<string, unknown>
    try {
      if (editing) await action.mutateAsync({ action: 'updateGuardian', guardianId: guardian.id, body })
      else await action.mutateAsync({ action: 'addGuardian', body })
      toast.success(editing ? 'Acudiente actualizado' : 'Acudiente vinculado')
      onClose()
    } catch (e) {
      applyNestedErrors(e, (name, err) => form.setError(`g.${name}` as never, err), (f) => /^(person\.|relationship|occupation|workplace)/.test(f))
    }
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <form onSubmit={form.handleSubmit(onSubmit)} noValidate>
          <DialogHeader>
            <DialogTitle>{editing ? `Editar acudiente: ${guardian.full_name}` : 'Agregar acudiente'}</DialogTitle>
            <DialogDescription>{editing ? 'El documento no se cambia desde aquí porque identifica a la persona en toda la institución.' : 'Si la persona ya está registrada, escriba su documento y se precargarán sus datos.'}</DialogDescription>
          </DialogHeader>
          <div className="py-4">
            <GuardianFields prefix="g" control={form.control} register={form.register} errors={form.formState.errors} getValues={form.getValues} setValue={form.setValue} editing={editing} />
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={action.isPending}>{action.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
