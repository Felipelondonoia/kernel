import { useMemo, useState } from 'react'
import { ChevronLeft, ChevronRight, Download, FileText, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { decideDraft, useAiFeature, useAiGenerate } from '@/features/ai/api'
import { AiButton, AiNotice } from '@/features/ai/ai-parts'
import type { AiDraft, FeedbackDraft } from '@/features/ai/types'
import { cn } from '@/lib/utils'
import { formatScore, parseScore, validationError } from '@/features/grades/grade-logic'
import type { GradingScale } from '@/features/grades/types'
import { downloadSubmission, useReviewSubmission, useRubricActions, useRubricSheet, useSubmissions } from './api'
import { SUBMISSION_STATUS, formatBytes, formatDate, rubricScore } from './logic'
import { RubricGrid } from './rubric-grid'
import { ScoreBadge } from './rubric-tab'
import type { SubmissionStatus, SubmissionsInbox } from './types'

type Filter = 'all' | 'pending' | SubmissionStatus

export function SubmissionsTab({ assessmentId, scale, canManage, closed }: { assessmentId: number; scale: GradingScale; canManage: boolean; closed: boolean }) {
  const inbox = useSubmissions(assessmentId)
  const [filter, setFilter] = useState<Filter>('all')
  const [open, setOpen] = useState<number | null>(null)

  const rows = useMemo(() => {
    const all = inbox.data?.students ?? []
    if (filter === 'all') return all
    if (filter === 'pending') return all.filter((s) => s.status === 'submitted' || s.status === 'late')
    return all.filter((s) => s.status === filter)
  }, [inbox.data, filter])

  if (inbox.isError) return <ErrorState error={inbox.error} onRetry={() => inbox.refetch()} />
  if (!inbox.data) return <Skeleton className="h-64 w-full" />
  const c = inbox.data.counts
  const cards: { key: Filter; label: string; value: number }[] = [
    { key: 'all', label: 'Entregaron', value: c.submitted },
    { key: 'pending', label: 'Por revisar', value: c.submitted - c.reviewed },
    { key: 'late', label: 'Entregaron tarde', value: c.late },
    { key: 'missing', label: 'Sin entregar', value: c.missing },
    { key: 'reviewed', label: 'Revisadas', value: c.reviewed },
  ]

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-2 sm:grid-cols-5">
        {cards.map((k) => (
          <button key={k.key} type="button" aria-pressed={filter === k.key} onClick={() => setFilter(filter === k.key ? 'all' : k.key)}
            className={cn('rounded-lg border p-3 text-left transition-colors', filter === k.key && k.key !== 'all' ? 'border-primary bg-primary/5' : 'hover:bg-muted/50')}>
            <div className="text-2xl font-semibold tabular-nums">{k.value}{k.key === 'all' && <span className="text-muted-foreground text-sm font-normal"> / {c.total}</span>}</div>
            <div className="text-muted-foreground text-xs">{k.label}</div>
          </button>
        ))}
      </div>
      <Card className="py-0">
        <CardContent className="p-0">
          <table className="w-full text-sm" aria-label="Entregas de los estudiantes">
            <thead className="bg-muted/60 text-left">
              <tr>
                <th scope="col" className="px-4 py-2 font-medium">Estudiante</th>
                <th scope="col" className="px-3 py-2 font-medium">Estado</th>
                <th scope="col" className="hidden px-3 py-2 font-medium md:table-cell">Entregada</th>
                <th scope="col" className="px-3 py-2 font-medium">Nota</th>
                <th scope="col" className="px-3 py-2"><span className="sr-only">Acciones</span></th>
              </tr>
            </thead>
            <tbody>
              {rows.map((s) => (
                <tr key={s.sse_id} className="border-t">
                  <td className="px-4 py-2">{s.name}</td>
                  <td className="px-3 py-2">
                    <Badge className={cn('border-transparent', SUBMISSION_STATUS[s.status].className)}>{SUBMISSION_STATUS[s.status].label}</Badge>
                    {s.status === 'reviewed' && s.submission?.is_late && <span className="text-muted-foreground ml-1 text-xs">· tarde</span>}
                  </td>
                  <td className="text-muted-foreground hidden px-3 py-2 md:table-cell">
                    {s.submission ? formatDate(s.submission.submitted_at, true) : '—'}
                    {s.submission?.file && <FileText className="ml-1.5 inline size-3.5" aria-label="con archivo" />}
                  </td>
                  <td className="px-3 py-2"><ScoreBadge score={s.score} scale={scale} /></td>
                  <td className="px-3 py-2 text-right">
                    {s.submission && (
                      <Button size="sm" variant={s.status === 'reviewed' || !canManage ? 'ghost' : 'outline'} onClick={() => setOpen(s.sse_id)} aria-label={`${canManage ? 'Revisar' : 'Ver'} entrega de ${s.name}`}>
                        {canManage && s.status !== 'reviewed' ? 'Revisar' : 'Ver'}
                      </Button>
                    )}
                  </td>
                </tr>
              ))}
              {rows.length === 0 && <tr><td colSpan={5} className="text-muted-foreground px-4 py-8 text-center">No hay estudiantes en este filtro.</td></tr>}
            </tbody>
          </table>
        </CardContent>
      </Card>
      {open !== null && <ReviewDialog key={open} inbox={inbox.data} sseId={open} onSse={setOpen} assessmentId={assessmentId} scale={scale} canManage={canManage && !closed} />}
    </div>
  )
}

/** Revisión de una entrega: texto, archivo, retroalimentación y nota (con la rúbrica si la actividad la tiene). */
function ReviewDialog({ inbox, sseId, onSse, assessmentId, scale, canManage }: {
  inbox: SubmissionsInbox
  sseId: number
  onSse: (id: number | null) => void
  assessmentId: number
  scale: GradingScale
  canManage: boolean
}) {
  const withWork = inbox.students.filter((s) => s.submission)
  const idx = withWork.findIndex((s) => s.sse_id === sseId)
  const row = withWork[idx]
  const sub = row.submission!
  const sheet = useRubricSheet(assessmentId)
  const rubric = sheet.data?.rubric ?? null
  const saved = sheet.data?.students.find((s) => s.sse_id === sseId)
  const review = useReviewSubmission(assessmentId)
  const { score: scoreRubric } = useRubricActions(assessmentId)
  const [feedback, setFeedback] = useState(sub.feedback ?? '')
  const [levels, setLevels] = useState<Record<string, number>>(saved?.levels ?? {})
  const [raw, setRaw] = useState(row.score !== null ? formatScore(row.score, scale.decimals) : '')
  const [touched, setTouched] = useState(false)
  const effectiveLevels = touched ? levels : (saved?.levels ?? {})
  const live = rubric ? rubricScore(rubric, effectiveLevels, scale) : null
  const parsed = parseScore(raw)
  const scoreError = !rubric && raw.trim() ? (parsed === undefined ? 'Ingrese un número.' : parsed !== null ? validationError(parsed, scale) : null) : null
  const busy = review.isPending || scoreRubric.isPending
  const ai = useAiGenerate<number, FeedbackDraft>((id) => `/ai/submissions/${id}/feedback`)
  const aiFeature = useAiFeature('submission_feedback')
  const [suggestion, setSuggestion] = useState<AiDraft<FeedbackDraft> | null>(null)
  const suggest = async () => {
    try {
      const r = await ai.mutateAsync(sub.id)
      setSuggestion(r)
    } catch (e) {
      toast.error(errorText(e, 'No fue posible generar la sugerencia.'))
    }
  }
  const useSuggestion = () => {
    if (!suggestion) return
    setFeedback(suggestion.draft.feedback)
    if (rubric && canManage && suggestion.draft.suggested_levels.length) {
      const next = { ...effectiveLevels }
      for (const l of suggestion.draft.suggested_levels) next[String(l.criterion_id)] = l.level_index
      setTouched(true)
      setLevels(next)
    }
    decideDraft(suggestion.generation_id, 'accepted')
    setSuggestion(null)
  }
  const dropSuggestion = () => {
    if (suggestion) decideDraft(suggestion.generation_id, 'discarded')
    setSuggestion(null)
  }

  const save = async (next: boolean) => {
    try {
      if (rubric && live !== null && touched) await scoreRubric.mutateAsync({ sseId, levels: effectiveLevels })
      await review.mutateAsync({ id: sub.id, feedback: feedback.trim() || null, ...(!rubric && raw.trim() && parsed !== undefined ? { score: parsed } : {}) })
      toast.success(`Entrega de ${row.name} revisada.`)
      const following = withWork.slice(idx + 1).find((s) => s.status !== 'reviewed')
      onSse(next && following ? following.sse_id : null)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onSse(null)}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-4xl">
        <DialogHeader>
          <DialogTitle>{row.name}</DialogTitle>
          <DialogDescription>
            Entregada el {formatDate(sub.submitted_at, true)}{sub.is_late && ' · fuera de plazo'}{sub.versions > 1 && ` · ${sub.versions} versiones`}
          </DialogDescription>
        </DialogHeader>
        {sub.is_late && <Badge className={cn('w-fit border-transparent', SUBMISSION_STATUS.late.className)}>Entregada tarde</Badge>}
        {sub.body && <div className="bg-muted/40 rounded-lg border p-4 text-sm leading-relaxed whitespace-pre-wrap" aria-label="Respuesta del estudiante">{sub.body}</div>}
        {sub.file && (
          <Button variant="outline" className="w-fit" onClick={() => downloadSubmission(sub.id, sub.file!.name).catch((e) => toast.error(errorText(e)))}>
            <Download /> {sub.file.name} <span className="text-muted-foreground text-xs">{formatBytes(sub.file.size)}</span>
          </Button>
        )}
        {rubric ? (
          <div className="space-y-2">
            <div className="text-sm font-medium">Rúbrica: {rubric.title}</div>
            <RubricGrid rubric={rubric} selected={effectiveLevels} decimals={scale.decimals} onPick={canManage ? (cid, lvl) => { setTouched(true); setLevels({ ...effectiveLevels, [cid]: lvl }) } : undefined} />
            <div className="flex items-center gap-2 text-sm" aria-live="polite">Nota: <ScoreBadge score={live} scale={scale} /></div>
          </div>
        ) : (
          <div className="max-w-40">
            <Label htmlFor="review-score">Nota</Label>
            <Input id="review-score" inputMode="decimal" value={raw} disabled={!canManage} onChange={(e) => setRaw(e.target.value)} aria-invalid={!!scoreError} className="mt-1.5 tabular-nums" />
            {scoreError && <p className="text-destructive mt-1 text-xs">{scoreError}</p>}
          </div>
        )}
        {canManage && (sub.body || sub.file) && (
          <div className="space-y-2">
            {!suggestion && <AiButton feature="submission_feedback" pending={ai.isPending} onClick={suggest}>{ai.isPending ? 'Analizando la entrega…' : 'Sugerir retroalimentación'}</AiButton>}
            {suggestion && (
              <div className="space-y-2 rounded-lg border p-3 text-sm" aria-label="Sugerencia de la IA">
                <AiNotice simulated={aiFeature?.simulated} />
                {suggestion.draft.has_file && !sub.body && <p className="text-muted-foreground text-xs">La IA no lee archivos adjuntos: la sugerencia se basa solo en la actividad y la rúbrica. Revise el archivo.</p>}
                <p className="whitespace-pre-line">{suggestion.draft.feedback}</p>
                {suggestion.draft.suggested_levels.length > 0 && (
                  <ul className="text-muted-foreground space-y-1 text-xs">
                    {suggestion.draft.suggested_levels.map((l) => <li key={l.criterion_id}><span className="text-foreground font-medium">{l.criterion}: {l.level}</span> — {l.reason}</li>)}
                  </ul>
                )}
                <div className="flex gap-2">
                  <Button size="sm" onClick={useSuggestion}>{rubric && suggestion.draft.suggested_levels.length ? 'Usar texto y niveles' : 'Usar el texto'}</Button>
                  <Button size="sm" variant="outline" onClick={dropSuggestion}>Descartar</Button>
                </div>
              </div>
            )}
          </div>
        )}
        <div>
          <Label htmlFor="review-feedback">Retroalimentación para el estudiante</Label>
          <Textarea id="review-feedback" rows={3} value={feedback} disabled={!canManage} onChange={(e) => setFeedback(e.target.value)} className="mt-1.5" placeholder="Qué hizo bien y qué puede mejorar." />
        </div>
        <DialogFooter className="gap-2 sm:justify-between">
          <div className="flex gap-2">
            <Button variant="ghost" size="sm" disabled={idx === 0} onClick={() => onSse(withWork[idx - 1].sse_id)}><ChevronLeft /> Anterior</Button>
            <Button variant="ghost" size="sm" disabled={idx === withWork.length - 1} onClick={() => onSse(withWork[idx + 1].sse_id)}>Siguiente <ChevronRight /></Button>
          </div>
          {canManage && (
            <div className="flex gap-2">
              <Button variant="outline" disabled={busy || !!scoreError} onClick={() => save(false)}>Guardar</Button>
              <Button disabled={busy || !!scoreError} onClick={() => save(true)}>{busy && <Loader2 className="animate-spin" />} Guardar y siguiente</Button>
            </div>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
