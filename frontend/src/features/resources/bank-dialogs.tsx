import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import type { QuizQuestion } from '@/features/evaluation/types'
import { useBank, useBankActions, useResourceOptions, type BankFilters } from './api'
import { BankFiltersBar } from './bank-tab'
import { DIFFICULTY } from './logic'
import { QuestionPreview } from './question-fields'
import type { Difficulty, Visibility } from './types'

/** En el editor de pruebas: elegir preguntas del banco y agregarlas a la prueba. */
export function BankPickerDialog({ subjectId, onClose, onAdd }: { subjectId?: number; onClose: () => void; onAdd: (qs: QuizQuestion[]) => void }) {
  const options = useResourceOptions()
  const [f, setF] = useState<BankFilters>({ subject_id: subjectId ? String(subjectId) : '', page: 1 })
  const query = useBank(f, !!options.data)
  const actions = useBankActions()
  const [selected, setSelected] = useState<number[]>([])
  const toggle = (id: number) => setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]))
  const add = async () => {
    try {
      const qs = await actions.pick.mutateAsync(selected)
      onAdd(qs)
      toast.success(`${qs.length} pregunta${qs.length === 1 ? '' : 's'} agregada${qs.length === 1 ? '' : 's'} a la prueba.`)
      onClose()
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Agregar desde el banco de preguntas</DialogTitle>
          <DialogDescription>Marque las preguntas que quiere usar. Puede ajustarlas después en la prueba.</DialogDescription>
        </DialogHeader>
        {options.data ? <BankFiltersBar options={options.data} f={f} set={(p) => setF((x) => ({ ...x, ...p, page: 1 }))} /> : <Skeleton className="h-9 w-full" />}
        {!query.data ? <Skeleton className="h-60 w-full" /> : query.data.rows.length === 0 ? (
          <p className="text-muted-foreground py-8 text-center text-sm">No hay preguntas con esos filtros.</p>
        ) : (
          <ul className="max-h-[50vh] space-y-2 overflow-y-auto pr-1" aria-label="Preguntas disponibles">
            {query.data.rows.map((q) => (
              <li key={q.id}>
                <label className="hover:bg-muted/50 has-[:checked]:border-primary flex cursor-pointer gap-3 rounded-lg border p-3">
                  <input type="checkbox" className="accent-primary mt-1 size-4" checked={selected.includes(q.id)} onChange={() => toggle(q.id)} aria-label={`Usar: ${q.prompt.slice(0, 60)}`} />
                  <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap gap-1 text-xs">
                      <Badge variant="secondary">{q.type_label}</Badge><Badge variant="outline">{q.difficulty_label}</Badge>{q.topic && <Badge variant="outline">{q.topic}</Badge>}
                      <span className="text-muted-foreground">{q.subject?.name ?? 'General'}{q.level && ` · ${q.level.name}`} · {q.points} pt</span>
                    </div>
                    <QuestionPreview q={q} />
                  </div>
                </label>
              </li>
            ))}
          </ul>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={add} disabled={selected.length === 0 || actions.pick.isPending}>{actions.pick.isPending && <Loader2 className="animate-spin" />} Agregar {selected.length || ''} pregunta{selected.length === 1 ? '' : 's'}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Guardar en el banco las preguntas de una prueba ya creada. */
export function SaveToBankDialog({ assessmentId, count, onClose }: { assessmentId: number; count: number; onClose: () => void }) {
  const actions = useBankActions()
  const [visibility, setVisibility] = useState<Visibility>('area')
  const [difficulty, setDifficulty] = useState<Difficulty>('medium')
  const [topic, setTopic] = useState('')
  const save = async () => {
    try {
      const r = await actions.importQuiz.mutateAsync({ assessmentId, visibility, difficulty, topic: topic.trim() || null })
      toast.success(r.added ? `${r.added} pregunta${r.added === 1 ? '' : 's'} guardada${r.added === 1 ? '' : 's'} en el banco${r.skipped ? ` (${r.skipped} ya estaba${r.skipped === 1 ? '' : 'n'})` : ''}.` : 'Todas estas preguntas ya estaban en su banco.')
      onClose()
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Guardar en el banco de preguntas</DialogTitle>
          <DialogDescription>Las {count} preguntas de esta prueba quedarán en el banco con la asignatura y el grado del grupo. Las que ya tenga no se repiten.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <Label htmlFor="stb-visibility">Quién las ve</Label>
            <Choice id="stb-visibility" className="mt-1.5 w-full" value={visibility} onChange={(v) => setVisibility(v as Visibility)}
              options={[{ value: 'private', label: 'Solo yo' }, { value: 'area', label: 'Mi área' }, { value: 'institution', label: 'Toda la institución' }]} />
          </div>
          <div>
            <Label htmlFor="stb-difficulty">Dificultad</Label>
            <Choice id="stb-difficulty" className="mt-1.5 w-full" value={difficulty} onChange={(v) => setDifficulty(v as Difficulty)} options={Object.entries(DIFFICULTY).map(([value, label]) => ({ value, label }))} />
          </div>
          <div className="sm:col-span-2">
            <Label htmlFor="stb-topic">Tema (opcional)</Label>
            <Input id="stb-topic" maxLength={120} value={topic} onChange={(e) => setTopic(e.target.value)} className="mt-1.5" />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={save} disabled={actions.importQuiz.isPending}>{actions.importQuiz.isPending && <Loader2 className="animate-spin" />} Guardar en el banco</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
