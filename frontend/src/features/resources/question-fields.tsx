import { Plus, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import type { QuizQuestion } from '@/features/evaluation/types'

/** Enunciado y respuestas de una pregunta (mismos tipos de las pruebas de Evaluar). */
export function QuestionFields({ q, onChange }: { q: QuizQuestion; onChange: (patch: Partial<QuizQuestion>) => void }) {
  return (
    <div className="space-y-3">
      <div>
        <Label htmlFor="bq-prompt">Enunciado</Label>
        <Textarea id="bq-prompt" rows={3} maxLength={2000} value={q.prompt} onChange={(e) => onChange({ prompt: e.target.value })} className="mt-1.5" />
      </div>
      {q.type === 'single' && (
        <div className="space-y-2" role="radiogroup" aria-label="Opciones">
          <p className="text-sm font-medium">Opciones (marque la correcta)</p>
          {q.options!.map((o, k) => (
            <div key={k} className="flex items-center gap-2">
              <input type="radio" name="bq-correct" checked={o.correct} aria-label={`Opción ${k + 1} es la correcta`} className="accent-primary size-4"
                onChange={() => onChange({ options: q.options!.map((x, m) => ({ ...x, correct: m === k })) })} />
              <Input aria-label={`Opción ${k + 1}`} value={o.text} maxLength={500} onChange={(e) => onChange({ options: q.options!.map((x, m) => (m === k ? { ...x, text: e.target.value } : x)) })} className="h-8" />
              {q.options!.length > 2 && <Button variant="ghost" size="icon" className="size-8" aria-label={`Quitar opción ${k + 1}`} onClick={() => onChange({ options: q.options!.filter((_, m) => m !== k) })}><X className="size-3.5" /></Button>}
            </div>
          ))}
          {q.options!.length < 6 && <Button variant="outline" size="sm" onClick={() => onChange({ options: [...q.options!, { text: '', correct: false }] })}><Plus /> Opción</Button>}
        </div>
      )}
      {q.type === 'true_false' && (
        <div className="flex gap-4 text-sm" role="radiogroup" aria-label="Respuesta correcta">
          {[true, false].map((v) => (
            <label key={String(v)} className="flex items-center gap-2">
              <input type="radio" name="bq-tf" checked={q.options![0].correct === v} className="accent-primary size-4" onChange={() => onChange({ options: [{ text: 'Verdadero', correct: v }, { text: 'Falso', correct: !v }] })} />
              Respuesta correcta: {v ? 'Verdadero' : 'Falso'}
            </label>
          ))}
        </div>
      )}
      {q.type === 'short' && (
        <div>
          <Label htmlFor="bq-accepted">Respuestas válidas (separadas por punto y coma)</Label>
          <Input id="bq-accepted" value={(q.accepted_answers ?? []).join('; ')} onChange={(e) => onChange({ accepted_answers: e.target.value.split(';').map((s) => s.trimStart()) })} className="mt-1.5" />
        </div>
      )}
    </div>
  )
}

/** Vista compacta de una pregunta con su respuesta correcta. */
export function QuestionPreview({ q }: { q: Pick<QuizQuestion, 'type' | 'prompt' | 'options' | 'accepted_answers'> }) {
  return (
    <div className="space-y-1 text-sm">
      <p className="whitespace-pre-line">{q.prompt}</p>
      {q.type === 'single' && (
        <ul className="text-muted-foreground grid gap-0.5 sm:grid-cols-2">
          {q.options?.map((o, i) => <li key={i} className={o.correct ? 'text-success font-medium' : undefined}>{String.fromCharCode(97 + i)}) {o.text}{o.correct && ' ✓'}</li>)}
        </ul>
      )}
      {q.type === 'true_false' && <p className="text-success text-xs font-medium">Correcta: {q.options?.[0]?.correct ? 'Verdadero' : 'Falso'}</p>}
      {q.type === 'short' && <p className="text-success text-xs font-medium">Respuestas válidas: {q.accepted_answers?.join('; ')}</p>}
    </div>
  )
}
