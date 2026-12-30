import { useState } from 'react'
import { ArchiveRestore, Ban, Loader2, Pencil, Plus, Search, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { emptyQuestion, questionError } from '@/features/evaluation/logic'
import type { QuizQuestion } from '@/features/evaluation/types'
import { useBank, useBankActions, type BankFilters } from './api'
import { DIFFICULTY, QUESTION_TYPE, VISIBILITY } from './logic'
import { QuestionFields, QuestionPreview } from './question-fields'
import { RetireDialog } from './resource-page'
import type { BankQuestion, Difficulty, QuestionType, ResourceOptions, Visibility } from './types'

export function BankFiltersBar({ options, f, set, extra }: { options: ResourceOptions; f: BankFilters; set: (p: Partial<BankFilters>) => void; extra?: React.ReactNode }) {
  const [search, setSearch] = useState(f.search ?? '')
  return (
    <div className="flex flex-wrap items-center gap-2">
      <form className="relative min-w-52 flex-1" onSubmit={(e) => { e.preventDefault(); set({ search: search.trim() }) }}>
        <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" aria-hidden />
        <Input aria-label="Buscar preguntas" placeholder="Buscar en el enunciado o el tema" value={search} onChange={(e) => setSearch(e.target.value)} onBlur={() => set({ search: search.trim() })} className="pl-8" />
      </form>
      <Choice ariaLabel="Asignatura" className="w-44" value={f.subject_id || 'all'} onChange={(v) => set({ subject_id: v === 'all' ? '' : v })}
        options={[{ value: 'all', label: 'Todas las asignaturas' }, ...options.subjects.map((s) => ({ value: String(s.id), label: s.name }))]} />
      <Choice ariaLabel="Grado" className="w-36" value={f.level_id || 'all'} onChange={(v) => set({ level_id: v === 'all' ? '' : v })}
        options={[{ value: 'all', label: 'Todos los grados' }, ...options.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
      <Choice ariaLabel="Tipo de pregunta" className="w-44" value={f.type || 'all'} onChange={(v) => set({ type: v === 'all' ? '' : v })}
        options={[{ value: 'all', label: 'Todos los tipos' }, ...Object.entries(QUESTION_TYPE).map(([value, label]) => ({ value, label }))]} />
      <Choice ariaLabel="Dificultad" className="w-36" value={f.difficulty || 'all'} onChange={(v) => set({ difficulty: v === 'all' ? '' : v })}
        options={[{ value: 'all', label: 'Toda dificultad' }, ...Object.entries(DIFFICULTY).map(([value, label]) => ({ value, label }))]} />
      {extra}
    </div>
  )
}

export function BankTab({ options }: { options: ResourceOptions }) {
  const [f, setF] = useState<BankFilters>({ scope: 'all', page: 1 })
  const [editing, setEditing] = useState<BankQuestion | 'new' | null>(null)
  const [retiring, setRetiring] = useState<BankQuestion | null>(null)
  const query = useBank(f)
  const actions = useBankActions()
  const set = (p: Partial<BankFilters>) => setF((x) => ({ ...x, ...p, page: p.page ?? 1 }))
  const scopes = [{ value: 'all', label: 'Todas' }, { value: 'mine', label: 'Mis preguntas' }, ...(options.can.curate ? [{ value: 'removed', label: 'Retiradas' }] : [])]
  const run = async (fn: () => Promise<unknown>, ok: string) => {
    try {
      await fn()
      toast.success(ok)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <div className="space-y-4">
      <BankFiltersBar options={options} f={f} set={set} extra={<Button onClick={() => setEditing('new')}><Plus /> Nueva pregunta</Button>} />
      <div role="radiogroup" aria-label="Mostrar" className="flex flex-wrap items-center gap-2">
        {scopes.map((s) => (
          <button key={s.value} role="radio" aria-checked={f.scope === s.value} onClick={() => set({ scope: s.value })}
            className={cn('rounded-full border px-3 py-1 text-sm', f.scope === s.value ? 'border-primary bg-primary/10 text-primary font-medium' : 'text-muted-foreground hover:bg-muted')}>{s.label}</button>
        ))}
        {query.data && <span className="text-muted-foreground ml-auto text-sm">{query.data.total} pregunta{query.data.total === 1 ? '' : 's'}</span>}
      </div>
      <p className="text-muted-foreground text-sm">Para usarlas, abra una prueba en línea en Evaluación y pulse «Agregar desde el banco». También puede guardar en el banco las preguntas de una prueba que ya hizo.</p>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!query.data && !query.isError && <Skeleton className="h-72 w-full" />}
      {query.data?.rows.length === 0 && <Card><EmptyState title="No hay preguntas con esos filtros" description="Cree preguntas o guarde en el banco las de sus pruebas en línea." /></Card>}
      {query.data && query.data.rows.length > 0 && (
        <ul className="space-y-2" aria-label="Preguntas del banco">
          {query.data.rows.map((q) => (
            <li key={q.id}>
              <Card className={cn('py-3', q.removed && 'opacity-75')}>
                <CardContent className="space-y-2">
                  <div className="flex flex-wrap items-center gap-2 text-xs">
                    <Badge variant="secondary">{q.type_label}</Badge>
                    <Badge variant="outline">{q.difficulty_label}</Badge>
                    {q.topic && <Badge variant="outline">{q.topic}</Badge>}
                    <span className="text-muted-foreground">{[q.subject?.name ?? 'General', q.level?.name, q.owner, `${q.uses} uso${q.uses === 1 ? '' : 's'}`].filter(Boolean).join(' · ')}</span>
                    {q.is_mine && <Badge variant="outline">{VISIBILITY[q.visibility].label}</Badge>}
                    {q.removed && <Badge variant="destructive">Retirada</Badge>}
                    <div className="ml-auto flex gap-1">
                      {q.can.edit && <Button variant="ghost" size="icon" className="size-7" aria-label="Editar pregunta" onClick={() => setEditing(q)}><Pencil className="size-3.5" /></Button>}
                      {q.can.edit && <Button variant="ghost" size="icon" className="size-7" aria-label="Eliminar pregunta" onClick={() => run(() => actions.remove.mutateAsync(q.id), 'Pregunta eliminada.')}><Trash2 className="size-3.5" /></Button>}
                      {q.can.curate && (q.removed
                        ? <Button variant="ghost" size="sm" onClick={() => run(() => actions.restore.mutateAsync(q.id), 'Pregunta restaurada.')}><ArchiveRestore /> Restaurar</Button>
                        : <Button variant="ghost" size="sm" className="text-destructive" onClick={() => setRetiring(q)}><Ban /> Retirar</Button>)}
                    </div>
                  </div>
                  <QuestionPreview q={q} />
                  {q.removed && <p className="text-destructive text-xs">Retirada por coordinación: {q.removed.reason}</p>}
                </CardContent>
              </Card>
            </li>
          ))}
        </ul>
      )}
      {query.data && query.data.last_page > 1 && (
        <div className="flex items-center justify-center gap-2 text-sm">
          <Button variant="outline" size="sm" disabled={query.data.page <= 1} onClick={() => set({ page: query.data!.page - 1 })}>Anterior</Button>
          <span className="text-muted-foreground tabular-nums">{query.data.page} / {query.data.last_page}</span>
          <Button variant="outline" size="sm" disabled={query.data.page >= query.data.last_page} onClick={() => set({ page: query.data!.page + 1 })}>Siguiente</Button>
        </div>
      )}
      {editing && <QuestionDialog options={options} question={editing === 'new' ? undefined : editing} topics={query.data?.topics ?? []} onClose={() => setEditing(null)} />}
      {retiring && <RetireDialog title="la pregunta" onClose={() => setRetiring(null)} onConfirm={(reason) => actions.retire.mutateAsync({ id: retiring.id, reason })} />}
    </div>
  )
}

function QuestionDialog({ options, question, topics, onClose }: { options: ResourceOptions; question?: BankQuestion; topics: string[]; onClose: () => void }) {
  const actions = useBankActions()
  const [q, setQ] = useState<QuizQuestion>(question ? { type: question.type, prompt: question.prompt, points: question.points, options: question.options, accepted_answers: question.accepted_answers } : emptyQuestion())
  const [subject, setSubject] = useState(question?.subject ? String(question.subject.id) : '')
  const [level, setLevel] = useState(question?.level ? String(question.level.id) : '')
  const [topic, setTopic] = useState(question?.topic ?? '')
  const [difficulty, setDifficulty] = useState<Difficulty>(question?.difficulty ?? 'medium')
  const [visibility, setVisibility] = useState<Visibility>(question?.visibility ?? 'institution')
  const [error, setError] = useState<string | null>(null)
  const saving = actions.create.isPending || actions.update.isPending

  const submit = async () => {
    const err = questionError(q)
    if (err) return setError(err)
    const body = {
      type: q.type, prompt: q.prompt.trim(), points: q.points, options: q.options?.filter((o) => o.text.trim()) ?? null, accepted_answers: q.accepted_answers?.filter((a) => a.trim()) ?? null,
      topic: topic.trim() || null, difficulty, visibility, subject_id: subject ? Number(subject) : null, academic_level_id: level ? Number(level) : null,
    }
    try {
      if (question) await actions.update.mutateAsync({ id: question.id, ...body })
      else await actions.create.mutateAsync(body)
      toast.success(question ? 'Pregunta actualizada.' : 'Pregunta guardada en el banco.')
      onClose()
    } catch (e) {
      setError(errorText(e))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{question ? 'Editar pregunta' : 'Nueva pregunta para el banco'}</DialogTitle>
          <DialogDescription>Quedará disponible para armar pruebas en línea en Evaluación.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 md:grid-cols-3">
          <div>
            <Label htmlFor="bq-type">Tipo</Label>
            <Choice id="bq-type" className="mt-1.5 w-full" value={q.type} onChange={(v) => setQ((x) => ({ ...emptyQuestion(v as QuestionType), prompt: x.prompt, points: x.points }))}
              options={Object.entries(QUESTION_TYPE).map(([value, label]) => ({ value, label }))} />
          </div>
          <div>
            <Label htmlFor="bq-difficulty">Dificultad</Label>
            <Choice id="bq-difficulty" className="mt-1.5 w-full" value={difficulty} onChange={(v) => setDifficulty(v as Difficulty)} options={Object.entries(DIFFICULTY).map(([value, label]) => ({ value, label }))} />
          </div>
          <div>
            <Label htmlFor="bq-points">Puntos</Label>
            <Input id="bq-points" type="number" min={0.5} step={0.5} value={q.points} onChange={(e) => setQ((x) => ({ ...x, points: Number(e.target.value) }))} className="mt-1.5" />
          </div>
          <div>
            <Label htmlFor="bq-subject">Asignatura</Label>
            <Choice id="bq-subject" className="mt-1.5 w-full" value={subject || 'none'} onChange={(v) => setSubject(v === 'none' ? '' : v)}
              options={[{ value: 'none', label: 'General' }, ...options.subjects.map((s) => ({ value: String(s.id), label: s.name }))]} />
          </div>
          <div>
            <Label htmlFor="bq-level">Grado</Label>
            <Choice id="bq-level" className="mt-1.5 w-full" value={level || 'none'} onChange={(v) => setLevel(v === 'none' ? '' : v)}
              options={[{ value: 'none', label: 'Todos' }, ...options.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
          </div>
          <div>
            <Label htmlFor="bq-topic">Tema</Label>
            <Input id="bq-topic" list="bq-topics" maxLength={120} value={topic} onChange={(e) => setTopic(e.target.value)} className="mt-1.5" />
            <datalist id="bq-topics">{topics.map((t) => <option key={t} value={t} />)}</datalist>
          </div>
        </div>
        <QuestionFields q={q} onChange={(p) => setQ((x) => ({ ...x, ...p }))} />
        <div>
          <Label htmlFor="bq-visibility">Quién la ve</Label>
          <Choice id="bq-visibility" className="mt-1.5 w-full md:w-72" value={visibility} onChange={(v) => setVisibility(v as Visibility)} options={options.visibility.map((v) => ({ value: v.value, label: v.label }))} />
        </div>
        {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={submit} disabled={saving}>{saving && <Loader2 className="animate-spin" />} Guardar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
