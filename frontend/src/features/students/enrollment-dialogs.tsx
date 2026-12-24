import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { ApiError } from '@/lib/api'
import { useGroupOptions, useStudentAction } from './api'
import { today } from './form-utils'
import type { Student } from './types'

type Mode = 'enroll' | 'transfer' | 'withdraw'

function firstError(e: unknown): string {
  if (e instanceof ApiError && Object.keys(e.errors).length) return Object.values(e.errors)[0][0]
  return e instanceof Error ? e.message : 'No fue posible completar la acción.'
}

export function EnrollmentDialog({ student, mode, onClose }: { student: Student; mode: Mode | null; onClose: () => void }) {
  const action = useStudentAction(student.id)
  const groups = useGroupOptions(mode !== null && mode !== 'withdraw')
  const [group, setGroup] = useState('')
  const [date, setDate] = useState(today())
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const current = student.enrollment?.status === 'enrolled' ? student.enrollment : null

  const close = () => {
    setGroup('')
    setReason('')
    setDate(today())
    setError(null)
    onClose()
  }

  async function submit() {
    setError(null)
    try {
      if (mode === 'enroll') await action.mutateAsync({ action: 'enroll', body: { academic_group_id: Number(group), enrolled_at: date } })
      if (mode === 'transfer' && current) await action.mutateAsync({ action: 'transfer', enrollmentId: current.id, body: { academic_group_id: Number(group), reason } })
      if (mode === 'withdraw' && current) await action.mutateAsync({ action: 'withdraw', enrollmentId: current.id, body: { withdrawn_at: date, reason } })
      toast.success(mode === 'enroll' ? 'Estudiante matriculado' : mode === 'transfer' ? 'Traslado registrado' : 'Retiro registrado')
      close()
    } catch (e) {
      setError(firstError(e))
    }
  }

  const titles: Record<Mode, [string, string]> = {
    enroll: ['Matricular', 'El estudiante quedará inscrito en todas las asignaturas del grupo.'],
    transfer: ['Trasladar de grupo', `Desde ${current?.group?.code ?? ''}. Las notas ya registradas se conservan en el historial; en el nuevo grupo empieza con las asignaturas de ese grupo.`],
    withdraw: ['Retirar del grupo', 'Deja de aparecer en las planillas. Sus notas e historial se conservan.'],
  }
  const valid = mode === 'withdraw' ? reason.trim().length >= 5 && !!date : !!group && (mode === 'enroll' || reason.trim().length >= 5)
  const options = groups.data?.groups.filter((g) => g.id !== current?.group?.id) ?? []

  return (
    <Dialog open={mode !== null} onOpenChange={(o) => !o && close()}>
      <DialogContent>
        {mode && (
          <>
            <DialogHeader>
              <DialogTitle>{titles[mode][0]}: {student.full_name}</DialogTitle>
              <DialogDescription>{titles[mode][1]}</DialogDescription>
            </DialogHeader>
            <div className="grid gap-4">
              {mode !== 'withdraw' && (
                <FormField id="enroll-group" label={mode === 'transfer' ? 'Nuevo grupo' : 'Grupo'}>
                  <Select value={group} onValueChange={setGroup}>
                    <SelectTrigger id="enroll-group"><SelectValue placeholder="Seleccione el grupo" /></SelectTrigger>
                    <SelectContent>
                      {options.map((g) => (
                        <SelectItem key={g.id} value={String(g.id)} disabled={g.enrolled >= g.capacity}>
                          {g.code} · {g.level.name} · {g.shift} · {g.enrolled}/{g.capacity}{g.enrolled >= g.capacity ? ' (lleno)' : ''}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </FormField>
              )}
              {mode !== 'transfer' && (
                <FormField id="enroll-date" label={mode === 'enroll' ? 'Fecha de matrícula' : 'Fecha de retiro'}>
                  <Input id="enroll-date" type="date" max={today()} value={date} onChange={(e) => setDate(e.target.value)} />
                </FormField>
              )}
              {mode !== 'enroll' && (
                <FormField id="enroll-reason" label="Motivo" hint="Mínimo 5 caracteres. Queda en la línea de tiempo y la auditoría.">
                  <Textarea id="enroll-reason" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />
                </FormField>
              )}
              {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
            </div>
            <DialogFooter>
              <Button variant="outline" onClick={close}>Cancelar</Button>
              <Button variant={mode === 'withdraw' ? 'destructive' : 'default'} disabled={!valid || action.isPending} onClick={submit}>
                {action.isPending && <Loader2 className="animate-spin" />} {titles[mode][0]}
              </Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}
