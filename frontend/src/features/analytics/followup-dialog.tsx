import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { useAddFollowup } from './api'
import { RiskBadge } from './risk'
import type { StudentAlert } from './types'

/** Registra qué se hizo frente a una alerta. Se guarda con una copia de las causas del momento. */
export function FollowupDialog({ alert, actions, corteId, onClose }: {
  alert: StudentAlert | null
  actions: { value: string; label: string }[]
  corteId?: number
  onClose: () => void
}) {
  return (
    <Dialog open={!!alert} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        {alert && <FollowupForm key={alert.student_id} alert={alert} actions={actions} corteId={corteId} onClose={onClose} />}
      </DialogContent>
    </Dialog>
  )
}

function FollowupForm({ alert, actions, corteId, onClose }: { alert: StudentAlert; actions: { value: string; label: string }[]; corteId?: number; onClose: () => void }) {
  const suggested = alert.actions[0]?.code
  const [action, setAction] = useState(actions.some((a) => a.value === suggested) ? suggested : actions[0]?.value ?? '')
  const [notes, setNotes] = useState('')
  const [due, setDue] = useState('')
  const add = useAddFollowup(alert.student_id)
  const [error, setError] = useState<string | null>(null)

  const submit = () => {
    if (notes.trim().length < 10) {
      setError('Describa lo que se hizo o se acordó (mínimo 10 caracteres).')
      return
    }
    setError(null)
    add.mutate({ action, notes: notes.trim(), due_on: due || undefined, assessment_period_id: corteId }, {
      onSuccess: () => {
        toast.success('Seguimiento registrado')
        onClose()
      },
      onError: (e) => setError(errorText(e)),
    })
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>Registrar seguimiento</DialogTitle>
        <DialogDescription className="flex flex-wrap items-center gap-2">
          {alert.student} · {alert.group} <RiskBadge risk={alert.risk} />
        </DialogDescription>
      </DialogHeader>
      <div className="space-y-3">
        {alert.reasons.length > 0 && (
          <ul className="text-muted-foreground list-disc space-y-0.5 pl-5 text-xs">
            {alert.reasons.map((r) => <li key={r.code}>{r.text}</li>)}
          </ul>
        )}
        <div className="space-y-1.5">
          <Label htmlFor="fu-action">Acción</Label>
          <Choice id="fu-action" value={action} onChange={setAction} options={actions} />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="fu-notes">Qué se hizo o se acordó</Label>
          <Textarea id="fu-notes" rows={4} maxLength={2000} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Ej.: se citó a la acudiente para el martes; se acordó un plan de estudio en casa." />
          <p className="text-muted-foreground text-xs">Se guarda cifrado. Lo ven coordinación, orientación y los docentes del estudiante.</p>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="fu-due">Revisar de nuevo el (opcional)</Label>
          <Input id="fu-due" type="date" value={due} onChange={(e) => setDue(e.target.value)} className="w-44" />
        </div>
        {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
      </div>
      <DialogFooter>
        <Button variant="outline" onClick={onClose}>Cancelar</Button>
        <Button onClick={submit} disabled={add.isPending}>{add.isPending && <Loader2 className="animate-spin" />} Guardar seguimiento</Button>
      </DialogFooter>
    </>
  )
}
