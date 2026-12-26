import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import type { NoteInput, NoteTone, SessionStudent } from './types'

const TONE = { positive: 'data-[on=true]:border-success data-[on=true]:bg-success/10', negative: 'data-[on=true]:border-destructive data-[on=true]:bg-destructive/10', neutral: 'data-[on=true]:border-primary data-[on=true]:bg-primary/10' }

export function NoteDialog({ student, types, canObserve, onClose, onSave }: {
  student: SessionStudent
  types: { value: string; label: string; tone: NoteTone }[]
  canObserve: boolean
  onClose: () => void
  onSave: (body: Omit<NoteInput, 'client_uuid'>) => Promise<void>
}) {
  const [type, setType] = useState(types[0]?.value ?? 'otra')
  const [description, setDescription] = useState('')
  const [toObserver, setToObserver] = useState(false)
  const [error, setError] = useState<string>()
  const [busy, setBusy] = useState(false)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    setBusy(true)
    try {
      await onSave({ student_id: student.student.id, type, description: description.trim() || null, to_observer: toObserver })
    } catch (err) {
      setError(err instanceof ApiError ? (Object.values(err.errors)[0]?.[0] ?? err.message) : err instanceof Error ? err.message : 'No fue posible registrar la novedad.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>Novedad de {student.student.short_name}</DialogTitle>
            <DialogDescription>Queda en la ficha del estudiante. La llegada tarde se marca en la asistencia.</DialogDescription>
          </DialogHeader>
          <div role="radiogroup" aria-label="Tipo de novedad" className="flex flex-wrap gap-2">
            {types.map((t) => (
              <button key={t.value} type="button" role="radio" aria-checked={type === t.value} data-on={type === t.value} onClick={() => setType(t.value)}
                className={cn('rounded-md border px-3 py-1.5 text-sm', TONE[t.tone])}>
                {t.label}
              </button>
            ))}
          </div>
          <FormField id="note-description" label={type === 'otra' ? 'Descripción' : 'Detalle (opcional)'} error={error}>
            <Textarea id="note-description" rows={3} maxLength={500} value={description} onChange={(e) => setDescription(e.target.value)} />
          </FormField>
          {canObserve && (
            <div className="flex items-start gap-2">
              <Checkbox id="note-observer" checked={toObserver} onCheckedChange={(v) => setToObserver(v === true)} />
              <Label htmlFor="note-observer" className="font-normal leading-snug">Registrar también en el observador del estudiante (necesita conexión)</Label>
            </div>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={busy}>{busy && <Loader2 className="animate-spin" />} Registrar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
