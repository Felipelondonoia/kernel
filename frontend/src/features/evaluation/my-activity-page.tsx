import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, Check, Clock, Download, Loader2, Paperclip, Send, X } from 'lucide-react'
import { toast } from 'sonner'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { formatScore, formatWeight } from '@/features/grades/grade-logic'
import { downloadSubmission, useMyActivity, useStudentWork } from './api'
import { extraMinutes, formatBytes, formatDate } from './logic'
import { ReadAloud } from '@/features/inclusion/read-aloud'
import type { Attempt, StudentActivityDetail } from './types'

export function MyActivityPage() {
  const id = Number(useParams().id)
  const query = useMyActivity(id)
  const data = query.data
  useBreadcrumbLabel(`/mis-actividades/${id}`, data?.title)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!data) return <Skeleton className="h-96 w-full" />
  return (
    <div className={cn('mx-auto max-w-3xl space-y-4', data.accommodations?.large_text && 'text-lg [&_.text-sm]:text-base [&_.text-xs]:text-sm')} data-large-text={data.accommodations?.large_text || undefined}>
      <Link to="/mis-actividades" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-sm"><ArrowLeft className="size-4" /> Mis actividades</Link>
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">{data.title}</h1>
        <p className="text-muted-foreground text-sm">{data.subject} · {data.teacher} · {data.assessment_period} · {formatWeight(data.weight)}</p>
        {data.description && <p className="mt-2 text-sm">{data.description}</p>}
        {data.accommodations && (
          <div className="mt-2 flex flex-wrap items-center gap-2">
            <Badge variant="secondary">Ajustes de su PIAR</Badge>
            {data.accommodations.read_aloud && data.description && <ReadAloud text={`${data.title}. ${data.description}`} label="Escuchar la actividad" />}
          </div>
        )}
      </div>
      {data.kind === 'submission' ? <SubmissionForm data={data} /> : <QuizRunner data={data} />}
    </div>
  )
}

function SubmissionForm({ data }: { data: Extract<StudentActivityDetail, { kind: 'submission' }> }) {
  const { submit } = useStudentWork(data.id)
  const sub = data.submission
  const [body, setBody] = useState(sub?.body ?? '')
  const [file, setFile] = useState<File | null>(null)
  const [error, setError] = useState<string | null>(null)
  const fileRef = useRef<HTMLInputElement>(null)

  const send = async () => {
    setError(null)
    if (!body.trim() && !file && !sub?.file) return setError('Escriba su respuesta o adjunte un archivo.')
    if (file && file.size > data.max_kb * 1024) return setError('El archivo no puede superar 10 MB.')
    try {
      await submit.mutateAsync({ body, file })
      setFile(null)
      if (fileRef.current) fileRef.current.value = ''
      toast.success('Entrega enviada a su docente.')
    } catch (e) {
      setError(errorText(e))
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2 text-sm">
        {data.due_date && <Badge variant="outline"><Clock /> Entrega hasta el {formatDate(data.due_date)}</Badge>}
        {sub && <Badge variant={sub.feedback_at ? 'success' : 'secondary'}>{sub.feedback_at ? 'Revisada' : 'Entregada'} el {formatDate(sub.submitted_at, true)}</Badge>}
        {sub?.is_late && <Badge className="border-transparent bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200">Entregada tarde</Badge>}
      </div>
      {sub?.feedback && (
        <Card className="border-emerald-300 dark:border-emerald-800">
          <CardHeader><CardTitle className="text-base">Retroalimentación del docente</CardTitle></CardHeader>
          <CardContent className="text-sm whitespace-pre-wrap">{sub.feedback}</CardContent>
        </Card>
      )}
      {data.score !== null ? <p className="text-sm">Nota: <strong>{formatScore(data.score, 1)}</strong></p> : sub?.feedback_at && <p className="text-muted-foreground text-sm">La nota se publica cuando coordinación cierre el corte.</p>}
      {data.can_submit ? (
        <Card>
          <CardContent className="space-y-3">
            <div>
              <Label htmlFor="body">Su respuesta</Label>
              <Textarea id="body" rows={8} value={body} onChange={(e) => setBody(e.target.value)} className="mt-1.5" placeholder="Escriba aquí su trabajo o un comentario para el docente." />
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <input ref={fileRef} id="file" type="file" className="sr-only" accept={data.accept.map((e) => `.${e}`).join(',')} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
              <Button type="button" variant="outline" onClick={() => fileRef.current?.click()}><Paperclip /> {file || sub?.file ? 'Cambiar archivo' : 'Adjuntar archivo'}</Button>
              <span className="text-muted-foreground text-sm">
                {file ? `${file.name} · ${formatBytes(file.size)}` : sub?.file ? `${sub.file.name} (entregado)` : 'PDF, Word, imagen o presentación · máx. 10 MB'}
              </span>
            </div>
            {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
            <div className="flex justify-end">
              <Button onClick={send} disabled={submit.isPending}>{submit.isPending ? <Loader2 className="animate-spin" /> : <Send />} {sub ? 'Reemplazar entrega' : 'Enviar entrega'}</Button>
            </div>
          </CardContent>
        </Card>
      ) : sub ? (
        <Card>
          <CardContent className="space-y-3 text-sm">
            {sub.body && <p className="whitespace-pre-wrap">{sub.body}</p>}
            {sub.file && <Button variant="outline" onClick={() => downloadSubmission(sub.id, sub.file!.name).catch((e) => toast.error(errorText(e)))}><Download /> {sub.file.name}</Button>}
          </CardContent>
        </Card>
      ) : <p className="text-muted-foreground text-sm">El corte está cerrado; ya no se reciben entregas.</p>}
    </div>
  )
}

/** Prueba en línea: inicio, preguntas con guardado automático, cronómetro del servidor y resultado. */
function QuizRunner({ data }: { data: Extract<StudentActivityDetail, { kind: 'quiz' }> }) {
  const { start, answer } = useStudentWork(data.id)
  const { quiz, state, attempt } = data

  if (state === 'submitted' && attempt) return <QuizResult attempt={attempt} showResults={quiz.show_results || data.closed} />
  if (state === 'in_progress' && attempt) return <QuizForm key={attempt.id} attempt={attempt} readAloud={!!data.accommodations?.read_aloud} onSave={(answers, submit) => answer.mutateAsync({ answers, submit })} />

  return (
    <Card>
      <CardContent className="space-y-3 text-sm">
        <ul className="text-muted-foreground space-y-1">
          <li>{quiz.questions_count} preguntas · {formatScore(quiz.total_points, 1)} puntos</li>
          <li>{quiz.time_limit_minutes ? `Tiempo: ${quiz.time_limit_minutes + extraMinutes(quiz.time_limit_minutes, data.accommodations?.extra_time_pct)} minutos desde que la inicie` : 'Sin límite de tiempo'}{quiz.time_limit_minutes && data.accommodations?.extra_time_pct ? ` (incluye ${extraMinutes(quiz.time_limit_minutes, data.accommodations.extra_time_pct)} minutos adicionales de su PIAR)` : ''}{quiz.closes_at && ` · cierra el ${formatDate(quiz.closes_at, true)}`}</li>
          <li>Solo tiene un intento. Sus respuestas se guardan mientras avanza.</li>
        </ul>
        {quiz.instructions && <p>{quiz.instructions}</p>}
        {state === 'available' ? (
          <Button onClick={() => start.mutateAsync().catch((e) => toast.error(errorText(e)))} disabled={start.isPending}>{start.isPending && <Loader2 className="animate-spin" />} Iniciar prueba</Button>
        ) : (
          <p className="font-medium">{state === 'upcoming' ? `La prueba abre el ${formatDate(quiz.opens_at, true)}.` : 'La prueba está cerrada.'}</p>
        )}
      </CardContent>
    </Card>
  )
}

type Answers = Record<number, number | boolean | string | null>

function QuizForm({ attempt, onSave, readAloud = false }: { attempt: Attempt; readAloud?: boolean; onSave: (a: Answers, submit: boolean) => Promise<unknown> }) {
  const [answers, setAnswers] = useState<Answers>(() => Object.fromEntries(attempt.questions.map((q) => [q.id, q.answer])))
  const [confirm, setConfirm] = useState(false)
  const [sending, setSending] = useState(false)
  const dirty = useRef(false)
  // Milisegundos que faltan según la hora del servidor, para no depender del reloj del equipo.
  const [left, setLeft] = useState<number | null>(() => (attempt.deadline_at ? Math.max(0, new Date(attempt.deadline_at).getTime() - new Date(attempt.server_now).getTime()) : null))
  const saveRef = useRef(onSave)
  const answersRef = useRef(answers)
  useEffect(() => {
    saveRef.current = onSave
    answersRef.current = answers
  })

  useEffect(() => {
    if (!attempt.deadline_at) return
    const end = performance.now() + (new Date(attempt.deadline_at).getTime() - new Date(attempt.server_now).getTime())
    const tick = () => {
      const ms = Math.max(0, end - performance.now())
      setLeft(ms)
      if (ms === 0) {
        clearInterval(t)
        saveRef.current(answersRef.current, true).then(() => toast.info('Se acabó el tiempo: la prueba se envió con sus respuestas.')).catch((e) => toast.error(errorText(e)))
      }
    }
    const t = setInterval(tick, 1000)
    return () => clearInterval(t)
  }, [attempt.deadline_at, attempt.server_now])
  // Guardado automático cada 15 s si hubo cambios.
  useEffect(() => {
    const t = setInterval(() => {
      if (!dirty.current) return
      dirty.current = false
      saveRef.current(answersRef.current, false).catch(() => { dirty.current = true })
    }, 15000)
    return () => clearInterval(t)
  }, [])

  const set = (qid: number, v: number | boolean | string) => {
    dirty.current = true
    setAnswers((a) => ({ ...a, [qid]: v }))
  }
  const answered = attempt.questions.filter((q) => answers[q.id] !== null && answers[q.id] !== undefined && answers[q.id] !== '').length
  const send = async () => {
    setSending(true)
    try {
      await onSave(answers, true)
      toast.success('Prueba enviada.')
    } catch (e) {
      toast.error(errorText(e))
      setSending(false)
    }
  }
  const mm = left !== null ? `${Math.floor(left / 60000)}:${String(Math.floor((left % 60000) / 1000)).padStart(2, '0')}` : null

  return (
    <div className="space-y-4">
      <div className="bg-background/95 sticky top-14 z-10 flex items-center justify-between rounded-lg border px-4 py-2 text-sm backdrop-blur">
        <span>{answered} de {attempt.questions.length} respondidas</span>
        {mm && <span className={cn('flex items-center gap-1.5 font-medium tabular-nums', left! < 60000 && 'text-destructive')} role="timer" aria-label={`Tiempo restante ${mm}`}><Clock className="size-4" /> {mm}</span>}
      </div>
      <ol className="space-y-3">
        {attempt.questions.map((q, i) => (
          <li key={q.id}>
            <Card>
              <CardContent className="space-y-3">
                <fieldset>
                  <legend className="mb-3 font-medium">{i + 1}. {q.prompt} <span className="text-muted-foreground text-xs font-normal">({formatScore(q.points, 1)} pt)</span></legend>
                  {readAloud && (
                    <div className="mb-3">
                      <ReadAloud text={[q.prompt, ...(q.type === 'single' ? q.options!.map((o, k) => `Opción ${k + 1}: ${o.text}`) : q.type === 'true_false' ? ['Verdadero o falso'] : [])].join('. ')} label={`Escuchar la pregunta ${i + 1}`} />
                    </div>
                  )}
                  {q.type === 'single' && (
                    <div className="space-y-2">
                      {q.options!.map((o) => (
                        <label key={o.key} className={cn('flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm', answers[q.id] === o.key && 'border-primary bg-primary/5')}>
                          <input type="radio" name={`q-${q.id}`} className="accent-primary size-4" checked={answers[q.id] === o.key} onChange={() => set(q.id, o.key)} />
                          {o.text}
                        </label>
                      ))}
                    </div>
                  )}
                  {q.type === 'true_false' && (
                    <div className="flex gap-2">
                      {[true, false].map((v) => (
                        <label key={String(v)} className={cn('flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 py-2 text-sm', answers[q.id] === v && 'border-primary bg-primary/5')}>
                          <input type="radio" name={`q-${q.id}`} className="accent-primary size-4" checked={answers[q.id] === v} onChange={() => set(q.id, v)} />
                          {v ? 'Verdadero' : 'Falso'}
                        </label>
                      ))}
                    </div>
                  )}
                  {q.type === 'short' && <Input aria-label={`Respuesta ${i + 1}`} value={(answers[q.id] as string | null) ?? ''} onChange={(e) => set(q.id, e.target.value)} maxLength={300} />}
                </fieldset>
              </CardContent>
            </Card>
          </li>
        ))}
      </ol>
      <div className="flex justify-end">
        <Button onClick={() => setConfirm(true)} disabled={sending}>{sending ? <Loader2 className="animate-spin" /> : <Send />} Enviar prueba</Button>
      </div>
      <AlertDialog open={confirm} onOpenChange={setConfirm}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Enviar la prueba?</AlertDialogTitle>
            <AlertDialogDescription>{answered < attempt.questions.length ? `Tiene ${attempt.questions.length - answered} pregunta(s) sin responder. ` : ''}Después de enviarla no podrá cambiar sus respuestas.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Seguir respondiendo</AlertDialogCancel>
            <AlertDialogAction onClick={send}>Enviar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}

function QuizResult({ attempt, showResults }: { attempt: Attempt; showResults: boolean }) {
  return (
    <div className="space-y-4">
      <Card>
        <CardContent className="flex items-center justify-between gap-3">
          <div>
            <p className="font-medium">Prueba enviada</p>
            <p className="text-muted-foreground text-sm">El {formatDate(attempt.submitted_at, true)} · respondió {attempt.answered} de {attempt.questions.length} preguntas.</p>
          </div>
          {showResults && attempt.score !== null ? (
            <div className="text-right"><div className="text-3xl font-semibold tabular-nums">{formatScore(attempt.score, 1)}</div><div className="text-muted-foreground text-xs">nota</div></div>
          ) : <p className="text-muted-foreground max-w-48 text-right text-sm">Su nota se publica cuando coordinación cierre el corte.</p>}
        </CardContent>
      </Card>
      {showResults && attempt.questions[0]?.earned !== undefined && (
        <ol className="space-y-2" aria-label="Revisión de respuestas">
          {attempt.questions.map((q, i) => {
            const ok = (q.earned ?? 0) >= q.points
            const answerText = q.type === 'single' ? q.options?.find((o) => o.key === q.answer)?.text : q.type === 'true_false' ? (q.answer === null ? null : q.answer ? 'Verdadero' : 'Falso') : (q.answer as string | null)
            const correctText = q.type === 'single' ? q.options?.find((o) => o.key === q.correct)?.text : q.type === 'true_false' ? (q.correct ? 'Verdadero' : 'Falso') : (Array.isArray(q.correct) ? q.correct[0] : '')
            return (
              <li key={q.id} className="rounded-lg border p-3 text-sm">
                <div className="flex justify-between gap-3">
                  <span className="font-medium">{i + 1}. {q.prompt}</span>
                  {ok ? <Check className="size-4 shrink-0 text-emerald-600" aria-label="Correcta" /> : <X className="text-destructive size-4 shrink-0" aria-label="Incorrecta" />}
                </div>
                <div className="text-muted-foreground mt-1">Su respuesta: {answerText || 'sin responder'}{!ok && ` · Correcta: ${correctText}`}</div>
              </li>
            )
          })}
        </ol>
      )}
    </div>
  )
}
