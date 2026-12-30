import { useState } from 'react'
import { Check, Eye, EyeOff, Library, Loader2, Pencil, Plus, Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { formatScore } from '@/features/grades/grade-logic'
import type { GradingScale } from '@/features/grades/types'
import { useAttempt, useQuizActions, useQuizOverview } from './api'
import { AiButton } from '@/features/ai/ai-parts'
import { QuizAiDialog } from './quiz-ai-dialog'
import { BankPickerDialog, SaveToBankDialog } from '@/features/resources/bank-dialogs'
import { useAuth } from '@/features/auth/use-auth'
import { QUESTION_TYPES, emptyQuestion, formatDate, fromLocalInput, questionError, toLocalInput } from './logic'
import { ScoreBadge } from './rubric-tab'
import type { QuizInfo, QuizQuestion, QuizSettings } from './types'

export function QuizTab({ assessmentId, scale, canManage, closed }: { assessmentId: number; scale: GradingScale; canManage: boolean; closed: boolean }) {
  const overview = useQuizOverview(assessmentId)
  const actions = useQuizActions(assessmentId)
  const [editing, setEditing] = useState(false)
  const [attemptId, setAttemptId] = useState<number | null>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [savingToBank, setSavingToBank] = useState(false)
  const { can } = useAuth()

  if (overview.isError) return <ErrorState error={overview.error} onRetry={() => overview.refetch()} />
  if (!overview.data) return <Skeleton className="h-64 w-full" />
  const { quiz, students, counts } = overview.data
  const editable = canManage && !closed

  if (editing) {
    return <QuizEditor assessmentId={assessmentId} quiz={quiz} locked={counts.submitted + counts.in_progress > 0} onCancel={() => setEditing(false)} onSave={async (p) => {
      await actions.save.mutateAsync(p)
      toast.success('Prueba guardada.')
      setEditing(false)
    }} />
  }
  if (!quiz) {
    return (
      <Card>
        <EmptyState title="Esta actividad no tiene prueba en línea"
          description={editable ? 'Cree preguntas de selección múltiple, verdadero o falso y respuesta corta. Cada estudiante recibe su propia variante y la nota pasa sola a la planilla.' : 'El docente no ha creado una prueba en línea para esta actividad.'}
          action={editable && <Button onClick={() => setEditing(true)}><Plus /> Crear prueba en línea</Button>} />
      </Card>
    )
  }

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
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
          <div className="space-y-1">
            <CardTitle className="flex items-center gap-2">
              Prueba en línea
              {quiz.published_at ? <Badge variant="success">Publicada</Badge> : <Badge variant="secondary">Borrador</Badge>}
            </CardTitle>
            <p className="text-muted-foreground text-sm">
              {quiz.questions_count} preguntas · {formatScore(quiz.total_points, 1)} puntos · {quiz.time_limit_minutes ? `${quiz.time_limit_minutes} minutos` : 'sin límite de tiempo'}
              {' · '}{quiz.opens_at ? `abre ${formatDate(quiz.opens_at, true)}` : 'abre al publicar'}{quiz.closes_at && ` · cierra ${formatDate(quiz.closes_at, true)}`}
            </p>
            <p className="text-muted-foreground text-xs">
              {quiz.shuffle_questions ? 'Preguntas en orden aleatorio' : 'Preguntas en orden fijo'} · {quiz.shuffle_options ? 'opciones mezcladas' : 'opciones en orden fijo'} · {quiz.show_results ? 'el estudiante ve su resultado al enviar' : 'el resultado se publica al cerrar el corte'}
            </p>
          </div>
          {editable && (
            <div className="flex flex-wrap gap-2">
              <Button variant="outline" size="sm" onClick={() => setEditing(true)}><Pencil /> Editar</Button>
              {quiz.published_at ? (
                counts.submitted + counts.in_progress === 0 && <Button variant="outline" size="sm" onClick={() => run(() => actions.publish.mutateAsync(false), 'La prueba volvió a borrador.')}><EyeOff /> Despublicar</Button>
              ) : (
                <Button size="sm" onClick={() => run(() => actions.publish.mutateAsync(true), 'Prueba publicada: los estudiantes ya la ven.')} disabled={actions.publish.isPending}><Eye /> Publicar</Button>
              )}
              {counts.submitted + counts.in_progress === 0 && <Button variant="ghost" size="sm" onClick={() => setConfirmDelete(true)}><Trash2 /> Eliminar</Button>}
            </div>
          )}
          {canManage && can('resources.use') && quiz.questions_count > 0 && (
            <Button variant="outline" size="sm" onClick={() => setSavingToBank(true)}><Library /> Guardar en el banco</Button>
          )}
        </CardHeader>
        {quiz.instructions && <CardContent className="text-sm">{quiz.instructions}</CardContent>}
      </Card>
      {savingToBank && <SaveToBankDialog assessmentId={assessmentId} count={quiz.questions_count} onClose={() => setSavingToBank(false)} />}

      <Card className="py-0">
        <CardContent className="p-0">
          <div className="text-muted-foreground border-b px-4 py-2 text-sm">{counts.submitted} de {counts.total} enviaron la prueba{counts.in_progress > 0 && ` · ${counts.in_progress} la están presentando`}</div>
          <table className="w-full text-sm" aria-label="Resultados de la prueba">
            <thead className="bg-muted/60 text-left">
              <tr>
                <th scope="col" className="px-4 py-2 font-medium">Estudiante</th>
                <th scope="col" className="px-3 py-2 font-medium">Estado</th>
                <th scope="col" className="hidden px-3 py-2 font-medium md:table-cell">Enviada</th>
                <th scope="col" className="px-3 py-2 font-medium">Nota</th>
                <th scope="col" className="px-3 py-2"><span className="sr-only">Acciones</span></th>
              </tr>
            </thead>
            <tbody>
              {students.map((s) => (
                <tr key={s.sse_id} className="border-t">
                  <td className="px-4 py-2">{s.name}</td>
                  <td className="px-3 py-2">
                    {!s.attempt ? <span className="text-muted-foreground">Sin presentar</span> : s.attempt.status === 'in_progress' ? <Badge variant="secondary">Presentando</Badge> : <Badge variant="success">Enviada</Badge>}
                    {s.attempt?.pending_review && <Badge variant="outline" className="ml-1.5">Revisar respuesta corta</Badge>}
                  </td>
                  <td className="text-muted-foreground hidden px-3 py-2 md:table-cell">{formatDate(s.attempt?.submitted_at ?? null, true)}</td>
                  <td className="px-3 py-2"><ScoreBadge score={s.attempt?.status === 'submitted' ? s.attempt.score : null} scale={scale} /></td>
                  <td className="px-3 py-2 text-right">
                    {s.attempt?.status === 'submitted' && <Button size="sm" variant="ghost" onClick={() => setAttemptId(s.attempt!.id)} aria-label={`Ver respuestas de ${s.name}`}>Ver respuestas</Button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </CardContent>
      </Card>

      {attemptId !== null && <AttemptDialog key={attemptId} attemptId={attemptId} quiz={quiz} scale={scale} canAdjust={editable} onClose={() => setAttemptId(null)} assessmentId={assessmentId} />}

      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Eliminar la prueba en línea?</AlertDialogTitle>
            <AlertDialogDescription>Se borran sus preguntas. La actividad sigue en la planilla para calificarla a mano.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => run(() => actions.remove.mutateAsync(), 'Prueba eliminada.')}>Eliminar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}

/** Respuestas de un estudiante; el docente puede ajustar los puntos (p. ej. respuestas cortas casi correctas). */
function AttemptDialog({ attemptId, quiz, scale, canAdjust, onClose, assessmentId }: { attemptId: number; quiz: QuizInfo; scale: GradingScale; canAdjust: boolean; onClose: () => void; assessmentId: number }) {
  const attempt = useAttempt(attemptId)
  const { adjust } = useQuizActions(assessmentId)
  const [points, setPoints] = useState<Record<number, string>>({})
  const byId = new Map((quiz.questions ?? []).map((q) => [q.id, q]))
  const a = attempt.data

  const save = async () => {
    const payload = Object.fromEntries(Object.entries(points).filter(([, v]) => v.trim() !== '').map(([k, v]) => [Number(k), Number(v.replace(',', '.'))]))
    try {
      await adjust.mutateAsync({ attemptId, points: payload })
      toast.success('Puntos ajustados; la nota se actualizó en la planilla.')
      onClose()
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>{a?.student ?? 'Respuestas'}</DialogTitle>
          <DialogDescription>{a ? <>Nota: <ScoreBadge score={a.score} scale={scale} /> · enviada {formatDate(a.submitted_at, true)}</> : 'Cargando…'}</DialogDescription>
        </DialogHeader>
        {a && (
          <ol className="space-y-3">
            {a.questions.map((q, i) => {
              const full = byId.get(q.id)
              const ok = (q.earned ?? 0) >= q.points
              const answerText = q.type === 'single' ? q.options?.find((o) => o.key === q.answer)?.text : q.type === 'true_false' ? (q.answer === null ? null : q.answer ? 'Verdadero' : 'Falso') : (q.answer as string | null)
              const correctText = q.type === 'single' ? full?.options?.find((o) => o.correct)?.text : q.type === 'true_false' ? (q.correct ? 'Verdadero' : 'Falso') : (full?.accepted_answers ?? []).join(' · ')
              return (
                <li key={q.id} className="rounded-lg border p-3 text-sm">
                  <div className="flex items-start justify-between gap-3">
                    <div className="font-medium">{i + 1}. {q.prompt}</div>
                    <span className={cn('flex shrink-0 items-center gap-1 text-xs', ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-destructive')}>
                      {ok ? <Check className="size-3.5" /> : <X className="size-3.5" />} {formatScore(q.earned ?? 0, 1)} / {formatScore(q.points, 1)}
                    </span>
                  </div>
                  <div className="mt-1">Respuesta: <span className={cn(!answerText && 'text-muted-foreground italic')}>{answerText || 'Sin responder'}</span></div>
                  {!ok && <div className="text-muted-foreground">Correcta: {correctText}</div>}
                  {canAdjust && (
                    <div className="mt-2 flex items-center gap-2">
                      <Label htmlFor={`pts-${q.id}`} className="text-xs font-normal">Puntos</Label>
                      <Input id={`pts-${q.id}`} inputMode="decimal" className="h-8 w-20 tabular-nums" placeholder={formatScore(q.earned ?? 0, 1)} value={points[q.id] ?? ''} onChange={(e) => setPoints({ ...points, [q.id]: e.target.value })} />
                    </div>
                  )}
                </li>
              )
            })}
          </ol>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cerrar</Button>
          {canAdjust && <Button onClick={save} disabled={adjust.isPending || Object.values(points).every((v) => !v.trim())}>{adjust.isPending && <Loader2 className="animate-spin" />} Guardar ajuste</Button>}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Editor de la prueba: configuración y preguntas. Si ya hay intentos, solo se cambian fechas, tiempo e instrucciones. */
function QuizEditor({ assessmentId, quiz, locked, onCancel, onSave }: { assessmentId: number; quiz: QuizInfo | null; locked: boolean; onCancel: () => void; onSave: (p: QuizSettings & { questions: QuizQuestion[] }) => Promise<void> }) {
  const [settings, setSettings] = useState<QuizSettings>({
    instructions: quiz?.instructions ?? '', time_limit_minutes: quiz?.time_limit_minutes ?? 30, opens_at: quiz?.opens_at ?? null, closes_at: quiz?.closes_at ?? null,
    shuffle_questions: quiz?.shuffle_questions ?? true, shuffle_options: quiz?.shuffle_options ?? true, show_results: quiz?.show_results ?? false,
  })
  const [questions, setQuestions] = useState<QuizQuestion[]>(quiz?.questions?.map((q) => ({ ...q })) ?? [emptyQuestion()])
  const [showErrors, setShowErrors] = useState(false)
  const [aiOpen, setAiOpen] = useState(false)
  const [bankOpen, setBankOpen] = useState(false)
  const { can } = useAuth()
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const setQ = (i: number, patch: Partial<QuizQuestion>) => setQuestions((qs) => qs.map((q, j) => (j === i ? { ...q, ...patch } : q)))

  const submit = async () => {
    setShowErrors(true)
    if (questions.some((q) => questionError(q))) return
    if (settings.opens_at && settings.closes_at && settings.closes_at <= settings.opens_at) {
      setError('El cierre debe ser posterior a la apertura.')
      return
    }
    setSaving(true)
    setError(null)
    try {
      await onSave({ ...settings, instructions: settings.instructions?.trim() || null, questions: questions.map((q) => ({ ...q, options: q.options?.filter((o) => o.text.trim()) ?? null, accepted_answers: q.accepted_answers?.filter((a) => a.trim()) ?? null })) })
    } catch (e) {
      setError(errorText(e))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader><CardTitle>Configuración</CardTitle></CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <div className="md:col-span-2">
            <Label htmlFor="quiz-instructions">Instrucciones para el estudiante</Label>
            <Textarea id="quiz-instructions" rows={2} value={settings.instructions ?? ''} onChange={(e) => setSettings({ ...settings, instructions: e.target.value })} className="mt-1.5" />
          </div>
          <div>
            <Label htmlFor="quiz-time">Tiempo límite (minutos)</Label>
            <Input id="quiz-time" type="number" min={1} max={300} value={settings.time_limit_minutes ?? ''} placeholder="Sin límite" onChange={(e) => setSettings({ ...settings, time_limit_minutes: e.target.value ? Number(e.target.value) : null })} className="mt-1.5 w-40" />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <Label htmlFor="quiz-opens">Abre</Label>
              <Input id="quiz-opens" type="datetime-local" value={toLocalInput(settings.opens_at)} onChange={(e) => setSettings({ ...settings, opens_at: fromLocalInput(e.target.value) })} className="mt-1.5" />
            </div>
            <div>
              <Label htmlFor="quiz-closes">Cierra</Label>
              <Input id="quiz-closes" type="datetime-local" value={toLocalInput(settings.closes_at)} onChange={(e) => setSettings({ ...settings, closes_at: fromLocalInput(e.target.value) })} className="mt-1.5" />
            </div>
          </div>
          {([['shuffle_questions', 'Preguntas en orden aleatorio para cada estudiante'], ['shuffle_options', 'Mezclar las opciones de respuesta'], ['show_results', 'Mostrar el resultado al estudiante al enviar']] as const).map(([k, label]) => (
            <label key={k} className="flex items-center gap-3 text-sm">
              <Switch checked={settings[k]} onCheckedChange={(v) => setSettings({ ...settings, [k]: v })} aria-label={label} />
              {label}
            </label>
          ))}
        </CardContent>
      </Card>

      {locked && <p className="bg-muted rounded-lg p-3 text-sm">Hay estudiantes que ya presentaron la prueba: las preguntas no se pueden cambiar.</p>}
      <ol className="space-y-3" aria-label="Preguntas">
        {questions.map((q, i) => {
          const err = showErrors ? questionError(q) : null
          return (
            <li key={i}>
              <Card className={cn(err && 'border-destructive')}>
                <CardContent className="space-y-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="bg-muted flex size-7 items-center justify-center rounded-full text-xs font-medium">{i + 1}</span>
                    <Choice ariaLabel={`Tipo de la pregunta ${i + 1}`} className="w-52" value={q.type} onChange={(v) => setQuestions((qs) => qs.map((x, j) => (j === i ? { ...emptyQuestion(v as QuizQuestion['type']), prompt: x.prompt, points: x.points } : x)))}
                      options={Object.entries(QUESTION_TYPES).map(([value, label]) => ({ value, label }))} />
                    <Label htmlFor={`q-points-${i}`} className="ml-auto text-xs font-normal">Puntos</Label>
                    <Input id={`q-points-${i}`} type="number" min={0.5} step={0.5} value={q.points} disabled={locked} onChange={(e) => setQ(i, { points: Number(e.target.value) })} className="h-8 w-20" />
                    {!locked && questions.length > 1 && <Button variant="ghost" size="icon" aria-label={`Eliminar pregunta ${i + 1}`} onClick={() => setQuestions((qs) => qs.filter((_, j) => j !== i))}><Trash2 /></Button>}
                  </div>
                  <Textarea aria-label={`Enunciado de la pregunta ${i + 1}`} placeholder="Enunciado" rows={2} value={q.prompt} disabled={locked} onChange={(e) => setQ(i, { prompt: e.target.value })} />
                  {q.type === 'single' && (
                    <div className="space-y-2" role="radiogroup" aria-label={`Opciones de la pregunta ${i + 1}`}>
                      {q.options!.map((o, k) => (
                        <div key={k} className="flex items-center gap-2">
                          <input type="radio" name={`correct-${i}`} checked={o.correct} disabled={locked} aria-label={`Opción ${k + 1} es la correcta`} className="accent-primary size-4"
                            onChange={() => setQ(i, { options: q.options!.map((x, m) => ({ ...x, correct: m === k })) })} />
                          <Input aria-label={`Opción ${k + 1} de la pregunta ${i + 1}`} value={o.text} disabled={locked} onChange={(e) => setQ(i, { options: q.options!.map((x, m) => (m === k ? { ...x, text: e.target.value } : x)) })} className="h-8" />
                          {!locked && q.options!.length > 2 && <Button variant="ghost" size="icon" className="size-8" aria-label={`Quitar opción ${k + 1}`} onClick={() => setQ(i, { options: q.options!.filter((_, m) => m !== k) })}><X className="size-3.5" /></Button>}
                        </div>
                      ))}
                      {!locked && q.options!.length < 6 && <Button variant="outline" size="sm" onClick={() => setQ(i, { options: [...q.options!, { text: '', correct: false }] })}><Plus /> Opción</Button>}
                    </div>
                  )}
                  {q.type === 'true_false' && (
                    <div className="flex gap-4 text-sm">
                      {[true, false].map((v) => (
                        <label key={String(v)} className="flex items-center gap-2">
                          <input type="radio" name={`tf-${i}`} disabled={locked} checked={q.options![0].correct === v} className="accent-primary size-4"
                            onChange={() => setQ(i, { options: [{ text: 'Verdadero', correct: v }, { text: 'Falso', correct: !v }] })} />
                          Respuesta correcta: {v ? 'Verdadero' : 'Falso'}
                        </label>
                      ))}
                    </div>
                  )}
                  {q.type === 'short' && (
                    <div>
                      <Label htmlFor={`q-accepted-${i}`} className="text-xs">Respuestas válidas (separadas por punto y coma; no importan mayúsculas ni tildes)</Label>
                      <Input id={`q-accepted-${i}`} value={(q.accepted_answers ?? []).join('; ')} disabled={locked} onChange={(e) => setQ(i, { accepted_answers: e.target.value.split(';').map((s) => s.trimStart()) })} className="mt-1.5" />
                    </div>
                  )}
                  {err && <p className="text-destructive text-sm">{err}</p>}
                </CardContent>
              </Card>
            </li>
          )
        })}
      </ol>
      {!locked && (
        <div className="flex flex-wrap items-start gap-2">
          <Button variant="outline" onClick={() => setQuestions((qs) => [...qs, emptyQuestion()])}><Plus /> Agregar pregunta</Button>
          {can('resources.use') && <Button variant="outline" onClick={() => setBankOpen(true)}><Library /> Agregar desde el banco</Button>}
          <AiButton feature="quiz_questions" size="default" onClick={() => setAiOpen(true)}>Generar preguntas con IA</AiButton>
        </div>
      )}
      {bankOpen && <BankPickerDialog onClose={() => setBankOpen(false)} onAdd={(added) => setQuestions((qs) => [...qs.filter((q) => q.prompt.trim() || q.id), ...added])} />}
      {aiOpen && (
        <QuizAiDialog assessmentId={assessmentId} onClose={() => setAiOpen(false)}
          onAdd={(added) => setQuestions((qs) => [...qs.filter((q) => q.prompt.trim() || q.id), ...added])} />
      )}
      {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
      <div className="bg-background/95 sticky bottom-0 flex justify-end gap-2 border-t py-3 backdrop-blur">
        <Button variant="outline" onClick={onCancel}>Cancelar</Button>
        <Button onClick={submit} disabled={saving}>{saving && <Loader2 className="animate-spin" />} Guardar prueba</Button>
      </div>
      {!quiz?.published_at && <p className="text-muted-foreground text-xs">Al guardar queda en borrador hasta que la publique.</p>}
    </div>
  )
}
