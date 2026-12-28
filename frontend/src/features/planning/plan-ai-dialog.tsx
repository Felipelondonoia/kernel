import { useState } from 'react'
import { Sparkles } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { decideDraft, useAiFeature, useAiGenerate } from '@/features/ai/api'
import { AI_STEPS, AiNotice } from '@/features/ai/ai-parts'
import type { AiDraft, PlanDraft } from '@/features/ai/types'
import { CONTENT_FIELDS } from './status'

export type ApplyMode = 'empty' | 'all'

/** Copiloto de planeación: propone el plan del corte; el docente elige cómo aplicarlo y luego guarda. */
export function PlanAiDialog({ planId, onClose, onApply }: { planId: number; onClose: () => void; onApply: (d: PlanDraft, mode: ApplyMode) => void }) {
  const [focus, setFocus] = useState('')
  const [result, setResult] = useState<AiDraft<PlanDraft> | null>(null)
  const [mode, setMode] = useState<ApplyMode>('empty')
  const f = useAiFeature('plan_draft')
  const gen = useAiGenerate<string, PlanDraft>(() => `/ai/lesson-plans/${planId}/draft`, (focus) => ({ focus: focus.trim() || null }))

  const close = () => {
    if (result) decideDraft(result.generation_id, 'discarded')
    onClose()
  }
  const apply = () => {
    if (!result) return
    decideDraft(result.generation_id, 'accepted')
    onApply(result.draft, mode)
    onClose()
  }
  const d = result?.draft
  const prev = Number(result?.context?.previous_plans ?? 0)

  return (
    <Dialog open onOpenChange={(o) => !o && close()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2"><Sparkles className="size-5 text-violet-600" aria-hidden /> Proponer el plan con IA</DialogTitle>
          <DialogDescription>La IA propone referentes, criterios, unidades y niveles de desempeño para este corte. Usted decide qué usar y guarda el plan.</DialogDescription>
        </DialogHeader>

        {!d ? (
          <div className="space-y-3">
            <div>
              <Label htmlFor="ai-focus">Indicaciones (opcional)</Label>
              <Textarea id="ai-focus" rows={3} maxLength={1000} value={focus} onChange={(e) => setFocus(e.target.value)} className="mt-1.5"
                placeholder="Ej.: enfoque por proyectos, énfasis en resolución de problemas, salida pedagógica en la semana 4." />
              <p className="text-muted-foreground mt-1 text-xs">Se usan como contexto los planes anteriores de esta asignatura y grado en el colegio.</p>
            </div>
            {gen.isError && <p role="alert" className="text-destructive text-sm">{errorText(gen.error, 'No fue posible generar el borrador.')}</p>}
            {gen.isPending && <p className="text-muted-foreground text-sm" aria-live="polite">Redactando el plan… {AI_STEPS}</p>}
          </div>
        ) : (
          <div className="space-y-4">
            <AiNotice simulated={f?.simulated} />
            {prev > 0 && <p className="text-muted-foreground text-xs">Se tomaron como referencia {prev} {prev === 1 ? 'plan anterior' : 'planes anteriores'} de la asignatura.</p>}
            <dl className="divide-y rounded-lg border text-sm">
              {CONTENT_FIELDS.map((c) => (
                <div key={c.key} className="grid gap-1 p-3 sm:grid-cols-[10rem_1fr]">
                  <dt className="font-medium">{c.label}</dt>
                  <dd className="text-muted-foreground whitespace-pre-line">{d[c.key] || '—'}</dd>
                </div>
              ))}
              <div className="grid gap-1 p-3 sm:grid-cols-[10rem_1fr]">
                <dt className="font-medium">Unidades</dt>
                <dd><ol className="text-muted-foreground list-decimal space-y-1 pl-4">{d.units.map((u, i) => <li key={i}><span className="text-foreground">{u.title}</span> · {u.starts_on} a {u.ends_on}</li>)}</ol></dd>
              </div>
              <div className="grid gap-1 p-3 sm:grid-cols-[10rem_1fr]">
                <dt className="font-medium">Niveles</dt>
                <dd className="text-muted-foreground space-y-1">{Object.entries(d.performance_levels).map(([k, v]) => <p key={k}><span className="text-foreground">{k}:</span> {v}</p>)}</dd>
              </div>
            </dl>
            <fieldset className="space-y-2">
              <legend className="text-sm font-medium">¿Cómo aplicarlo?</legend>
              {([['empty', 'Completar solo lo que está vacío', 'Conserva lo que ya escribió.'], ['all', 'Reemplazar todo el contenido', 'Incluye unidades y niveles.']] as const).map(([v, label, hint]) => (
                <label key={v} className="flex cursor-pointer items-start gap-2 text-sm">
                  <input type="radio" name="ai-mode" value={v} checked={mode === v} onChange={() => setMode(v)} className="accent-primary mt-0.5 size-4" />
                  <span>{label} <span className="text-muted-foreground">— {hint}</span></span>
                </label>
              ))}
            </fieldset>
          </div>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={close}>{d ? 'Descartar' : 'Cancelar'}</Button>
          {!d ? (
            <Button disabled={gen.isPending} onClick={async () => { try { setResult(await gen.mutateAsync(focus)) } catch { /* se muestra arriba */ } }}>
              <Sparkles /> {gen.isPending ? 'Generando…' : 'Generar borrador'}
            </Button>
          ) : (
            <Button onClick={apply}>Usar en el formulario</Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
