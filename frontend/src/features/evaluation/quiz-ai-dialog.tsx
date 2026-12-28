import { useState } from 'react'
import { Sparkles } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { errorText } from '@/lib/api-errors'
import { decideDraft, useAiFeature, useAiGenerate } from '@/features/ai/api'
import { AI_STEPS, AiNotice } from '@/features/ai/ai-parts'
import type { AiDraft, QuestionDraft } from '@/features/ai/types'
import { QUESTION_TYPES } from './logic'
import type { QuizQuestion } from './types'

interface Input { topic: string; count: number; types: QuizQuestion['type'][]; difficulty: 'basic' | 'medium' | 'advanced' }

/** Redacta preguntas con su clave; el docente elige cuáles agregar a la prueba. */
export function QuizAiDialog({ assessmentId, onClose, onAdd }: { assessmentId: number; onClose: () => void; onAdd: (q: QuizQuestion[]) => void }) {
  const [input, setInput] = useState<Input>({ topic: '', count: 5, types: ['single', 'true_false'], difficulty: 'medium' })
  const [result, setResult] = useState<AiDraft<{ questions: QuestionDraft[] }> | null>(null)
  const [picked, setPicked] = useState<Set<number>>(new Set())
  const f = useAiFeature('quiz_questions')
  const gen = useAiGenerate<Input, { questions: QuestionDraft[] }>(() => `/ai/assessments/${assessmentId}/questions`, (i) => i)
  const valid = input.topic.trim().length >= 3 && input.count >= 1 && input.count <= 15 && input.types.length > 0

  const close = () => {
    if (result) decideDraft(result.generation_id, 'discarded')
    onClose()
  }
  const generate = async () => {
    try {
      const r = await gen.mutateAsync({ ...input, topic: input.topic.trim() })
      setResult(r)
      setPicked(new Set(r.draft.questions.map((_, i) => i)))
    } catch { /* se muestra abajo */ }
  }
  const add = () => {
    if (!result) return
    decideDraft(result.generation_id, 'accepted')
    onAdd(result.draft.questions.filter((_, i) => picked.has(i)).map((q) => ({ ...q })))
    onClose()
  }
  const toggleType = (t: QuizQuestion['type']) => setInput((i) => ({ ...i, types: i.types.includes(t) ? i.types.filter((x) => x !== t) : [...i.types, t] }))
  const qs = result?.draft.questions

  return (
    <Dialog open onOpenChange={(o) => !o && close()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2"><Sparkles className="size-5 text-violet-600" aria-hidden /> Generar preguntas con IA</DialogTitle>
          <DialogDescription>Las preguntas llegan con su respuesta correcta. Elija cuáles agregar; podrá editarlas antes de guardar la prueba.</DialogDescription>
        </DialogHeader>
        {!qs ? (
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="sm:col-span-2">
              <Label htmlFor="ai-topic">Tema o contenidos</Label>
              <Input id="ai-topic" value={input.topic} maxLength={500} onChange={(e) => setInput({ ...input, topic: e.target.value })} className="mt-1.5" placeholder="Ej.: fracciones equivalentes y simplificación" />
            </div>
            <div>
              <Label htmlFor="ai-count">Número de preguntas</Label>
              <Input id="ai-count" type="number" min={1} max={15} value={input.count} onChange={(e) => setInput({ ...input, count: Number(e.target.value) })} className="mt-1.5 w-28" />
            </div>
            <div>
              <Label htmlFor="ai-difficulty">Dificultad</Label>
              <select id="ai-difficulty" value={input.difficulty} onChange={(e) => setInput({ ...input, difficulty: e.target.value as Input['difficulty'] })}
                className="border-input bg-background mt-1.5 h-9 w-full rounded-md border px-3 text-sm">
                <option value="basic">Básica</option><option value="medium">Media</option><option value="advanced">Avanzada</option>
              </select>
            </div>
            <fieldset className="sm:col-span-2">
              <legend className="text-sm font-medium">Tipos de pregunta</legend>
              <div className="mt-1.5 flex flex-wrap gap-4">
                {Object.entries(QUESTION_TYPES).map(([t, label]) => (
                  <label key={t} className="flex items-center gap-2 text-sm">
                    <input type="checkbox" className="accent-primary size-4" checked={input.types.includes(t as QuizQuestion['type'])} onChange={() => toggleType(t as QuizQuestion['type'])} /> {label}
                  </label>
                ))}
              </div>
            </fieldset>
            {gen.isError && <p role="alert" className="text-destructive text-sm sm:col-span-2">{errorText(gen.error, 'No fue posible generar las preguntas.')}</p>}
            {gen.isPending && <p className="text-muted-foreground text-sm sm:col-span-2" aria-live="polite">Redactando preguntas… {AI_STEPS}</p>}
          </div>
        ) : (
          <div className="space-y-3">
            <AiNotice simulated={f?.simulated} />
            {qs.length === 0 && <p className="text-sm">La IA no devolvió preguntas válidas. Intente con otro tema.</p>}
            <ol className="space-y-2">
              {qs.map((q, i) => (
                <li key={i} className="rounded-lg border p-3 text-sm">
                  <label className="flex items-start gap-2">
                    <input type="checkbox" className="accent-primary mt-0.5 size-4" checked={picked.has(i)} aria-label={`Agregar la pregunta ${i + 1}`}
                      onChange={() => setPicked((s) => { const n = new Set(s); if (n.has(i)) n.delete(i); else n.add(i); return n })} />
                    <span className="space-y-1">
                      <span className="text-muted-foreground block text-xs">{i + 1}. {QUESTION_TYPES[q.type]}</span>
                      <span className="block">{q.prompt}</span>
                      {q.type === 'short' ? (
                        <span className="text-muted-foreground block text-xs">Respuestas válidas: {(q.accepted_answers ?? []).join(' · ')}</span>
                      ) : (
                        <span className="text-muted-foreground block text-xs">{(q.options ?? []).map((o) => (o.correct ? `✓ ${o.text}` : o.text)).join(' · ')}</span>
                      )}
                    </span>
                  </label>
                </li>
              ))}
            </ol>
          </div>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={close}>{qs ? 'Descartar' : 'Cancelar'}</Button>
          {!qs ? (
            <Button disabled={!valid || gen.isPending} onClick={generate}><Sparkles /> {gen.isPending ? 'Generando…' : 'Generar preguntas'}</Button>
          ) : (
            <Button disabled={picked.size === 0} onClick={add}>Agregar {picked.size} {picked.size === 1 ? 'pregunta' : 'preguntas'}</Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
