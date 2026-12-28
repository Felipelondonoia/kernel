import { useState } from 'react'
import { Copy, Sparkles } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { decideDraft, useAiFeature, useAiGenerate } from '@/features/ai/api'
import { AI_STEPS, AiNotice } from '@/features/ai/ai-parts'
import { minutesText } from '@/features/ai/logic'
import type { MinutesDraft } from '@/features/ai/types'

/** Borrador del acta de la comisión de evaluación y promoción a partir del consolidado. */
export function MinutesAiDialog({ groupId, corte, header, onClose }: { groupId: number; corte: string; header: string; onClose: () => void }) {
  const [text, setText] = useState<string | null>(null)
  const [gid, setGid] = useState<number | null>(null)
  const f = useAiFeature('commission_minutes')
  const gen = useAiGenerate<void, MinutesDraft>(() => '/ai/commission/minutes', () => ({ group_id: groupId, assessment_period_id: corte }))

  const close = () => {
    if (gid) decideDraft(gid, 'discarded')
    onClose()
  }
  const generate = async () => {
    try {
      const r = await gen.mutateAsync()
      setGid(r.generation_id)
      setText(minutesText(r.draft, header))
    } catch { /* se muestra abajo */ }
  }
  const copy = async () => {
    if (!text) return
    try {
      await navigator.clipboard.writeText(text)
      if (gid) decideDraft(gid, 'accepted')
      setGid(null)
      toast.success('Acta copiada. Péguela en el formato de actas del colegio.')
    } catch {
      toast.error('No fue posible copiar. Seleccione el texto y cópielo manualmente.')
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && close()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2"><Sparkles className="size-5 text-violet-600" aria-hidden /> Redactar acta con IA</DialogTitle>
          <DialogDescription>La IA redacta el borrador del acta con los resultados del consolidado. Los nombres se reemplazan por etiquetas antes de enviarse y se restauran en el colegio.</DialogDescription>
        </DialogHeader>
        {text === null ? (
          <div className="space-y-2 text-sm">
            <p>Se envían el promedio del grupo, los estudiantes con asignaturas en Bajo (sin nombres ni documentos) y el estado de promoción.</p>
            {gen.isError && <p role="alert" className="text-destructive">{errorText(gen.error, 'No fue posible redactar el acta.')}</p>}
            {gen.isPending && <p className="text-muted-foreground" aria-live="polite">Redactando el acta… {AI_STEPS}</p>}
          </div>
        ) : (
          <div className="space-y-3">
            <AiNotice simulated={f?.simulated} />
            <Textarea aria-label="Borrador del acta" rows={18} value={text} onChange={(e) => setText(e.target.value)} className="font-mono text-xs leading-relaxed" />
          </div>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={close}>{text === null ? 'Cancelar' : 'Cerrar'}</Button>
          {text === null ? (
            <Button disabled={gen.isPending} onClick={generate}><Sparkles /> {gen.isPending ? 'Redactando…' : 'Redactar borrador'}</Button>
          ) : (
            <Button onClick={copy}><Copy /> Copiar acta</Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
