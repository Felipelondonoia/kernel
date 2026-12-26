import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { useRevokeDocument } from './api'
import type { IssuedDocument } from './types'

export function RevokeDialog({ doc, onClose }: { doc: IssuedDocument; onClose: () => void }) {
  const revoke = useRevokeDocument()
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string>()

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    try {
      const r = await revoke.mutateAsync({ id: doc.id, reason })
      toast.success(r.message)
      onClose()
    } catch (err) {
      setError(fieldErrors(err).reason ?? errorText(err))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>Anular {doc.number}</DialogTitle>
            <DialogDescription>
              {doc.title} de {doc.student.name}. Al verificar el código QR aparecerá como anulado. La familia deja de verlo. No se puede deshacer.
            </DialogDescription>
          </DialogHeader>
          <FormField id="revoke-reason" label="Motivo" error={error}>
            <Textarea id="revoke-reason" rows={3} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} />
          </FormField>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" variant="destructive" disabled={revoke.isPending}>{revoke.isPending && <Loader2 className="animate-spin" />} Anular</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
