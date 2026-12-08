import { useCallback, useEffect, useMemo, useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { AlertTriangle, Loader2, Lock, Plus, Save, Undo2 } from 'lucide-react'
import { toast } from 'sonner'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { EmptyState, ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import { useAssessmentMutations, useGradebook, useSaveGrades, type GradeInput } from './api'
import { AssessmentDialog } from './assessment-dialog'
import { ChangeRequestDialog, type ChangeTarget } from './change-request-dialog'
import { formatWeight, parseScore, validationError } from './grade-logic'
import { GradebookGrid } from './gradebook-grid'
import { GradebookSummaryTable } from './gradebook-summary'
import type { Assessment, Gradebook } from './types'

/** Celdas modificadas respecto a lo guardado, y celdas con errores. */
function pendingChanges(book: Gradebook | undefined, drafts: Record<string, string>) {
  const items: GradeInput[] = []
  let invalid = 0
  if (!book) return { items, invalid }
  for (const [k, raw] of Object.entries(drafts)) {
    const [sse, aid] = k.split(':').map(Number)
    const row = book.students.find((s) => s.sse_id === sse)
    if (!row || !book.assessments.some((a) => a.id === aid)) continue
    const v = parseScore(raw)
    if (v === undefined || (v !== null && validationError(v, book.scale))) {
      invalid++
      continue
    }
    const saved = row.grades[aid]?.score ?? null
    if (v !== saved) items.push({ assessment_id: aid, student_subject_enrollment_id: sse, score: v })
  }
  return { items, invalid }
}

export function GradebookPage() {
  const offeringId = Number(useParams().id)
  const [params, setParams] = useSearchParams()
  const tab = params.get('corte')
  const isSummary = tab === 'definitiva'
  const periodId = tab && !isSummary ? Number(tab) : undefined
  const query = useGradebook(offeringId, periodId)
  const book = query.data
  const save = useSaveGrades(offeringId)
  const { remove } = useAssessmentMutations()

  const [drafts, setDrafts] = useState<Record<string, string>>({})
  const [editing, setEditing] = useState<Assessment | null | undefined>(undefined)
  const [deleting, setDeleting] = useState<Assessment | null>(null)
  const [changeTarget, setChangeTarget] = useState<ChangeTarget | null>(null)
  const [pendingTab, setPendingTab] = useState<string | null>(null)

  useBreadcrumbLabel(`/calificaciones/${offeringId}`, book ? `${book.offering.subject.name} · ${book.offering.group?.code ?? ''}` : undefined)

  const { items, invalid } = useMemo(() => pendingChanges(book, drafts), [book, drafts])
  const dirty = items.length > 0 || invalid > 0

  useEffect(() => {
    if (!dirty) return
    const warn = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])

  const onDraft = useCallback((k: string, v: string) => setDrafts((d) => ({ ...d, [k]: v })), [])

  const goTo = (value: string) => {
    if (dirty) setPendingTab(value)
    else applyTab(value)
  }
  const applyTab = (value: string) => {
    setDrafts({})
    setPendingTab(null)
    setParams({ corte: value }, { replace: true })
  }

  const onSave = async () => {
    if (!book || items.length === 0) return
    try {
      const res = await save.mutateAsync({ assessment_period_id: book.assessment_period.id, grades: items })
      setDrafts({})
      toast.success(`${res.changed ?? items.length} nota(s) guardada(s)`)
    } catch (e) {
      if (e instanceof ApiError && e.status === 422 && Object.keys(e.errors).length) {
        toast.error(Object.values(e.errors)[0][0])
      } else toast.error(e instanceof Error ? e.message : 'No fue posible guardar.')
    }
  }

  const onDelete = async () => {
    if (!deleting) return
    try {
      await remove.mutateAsync(deleting.id)
      toast.success('Actividad eliminada')
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible eliminar.')
    }
    setDeleting(null)
  }

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!book) return <Skeleton className="h-96 w-full" />

  const current = book.assessment_period
  const closed = current.status === 'closed'
  const weightOk = Math.abs(book.weight_total - 100) < 0.01

  return (
    <div className="space-y-4">
      <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">
            {book.offering.subject.name} <span className="text-muted-foreground font-normal">· {book.offering.group?.code}</span>
          </h1>
          <p className="text-muted-foreground text-sm">
            {book.offering.teacher?.name ?? 'Sin docente titular'} · {book.students.length} estudiantes · {book.scale.name}
          </p>
        </div>
        {!isSummary && book.can_edit && (
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" onClick={() => setEditing(null)} disabled={book.weight_total >= 100}>
              <Plus /> Actividad
            </Button>
            <Button variant="outline" onClick={() => setDrafts({})} disabled={!dirty}>
              <Undo2 /> Descartar
            </Button>
            <Button onClick={onSave} disabled={items.length === 0 || invalid > 0 || save.isPending}>
              {save.isPending ? <Loader2 className="animate-spin" /> : <Save />} Guardar{items.length > 0 && ` (${items.length})`}
            </Button>
          </div>
        )}
      </div>

      <div role="tablist" aria-label="Cortes" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
        {book.assessment_periods.map((p) => {
          const active = !isSummary && p.id === current.id
          return (
            <button
              key={p.id}
              role="tab"
              aria-selected={active}
              onClick={() => goTo(String(p.id))}
              className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', active ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}
            >
              {p.status === 'closed' && <Lock className="size-3" aria-label="cerrado" />}
              {p.name} <span className="text-xs opacity-70">{formatWeight(p.weight)}</span>
            </button>
          )
        })}
        <button
          role="tab"
          aria-selected={isSummary}
          onClick={() => goTo('definitiva')}
          className={cn('rounded-md px-3 py-1.5 text-sm', isSummary ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}
        >
          Definitiva
        </button>
      </div>

      {isSummary ? (
        <GradebookSummaryTable offeringId={offeringId} />
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-2 text-sm">
            {closed ? (
              <Badge variant="secondary">
                <Lock /> Corte cerrado {book.can_request_change && '· use el botón de cada nota para solicitar un cambio'}
              </Badge>
            ) : (
              <Badge variant="success">Corte abierto · {current.starts_on} a {current.ends_on}</Badge>
            )}
            <Badge variant={weightOk ? 'outline' : 'destructive'} data-testid="weight-total">
              {!weightOk && <AlertTriangle />} Actividades: {formatWeight(book.weight_total)} de 100 %
            </Badge>
            {invalid > 0 && <Badge variant="destructive">{invalid} nota(s) inválida(s)</Badge>}
            {!book.can_edit && !closed && <span className="text-muted-foreground">Solo lectura.</span>}
          </div>
          {book.assessments.length === 0 ? (
            <Card>
              <EmptyState
                title="Este corte aún no tiene actividades"
                description={book.can_edit ? 'Cree las actividades evaluativas con su porcentaje; deben sumar 100 %.' : 'El docente aún no ha creado actividades evaluativas.'}
                action={
                  book.can_edit && (
                    <Button onClick={() => setEditing(null)}>
                      <Plus /> Nueva actividad
                    </Button>
                  )
                }
              />
            </Card>
          ) : (
            <GradebookGrid
              book={book}
              drafts={drafts}
              onDraft={onDraft}
              onEditAssessment={setEditing}
              onDeleteAssessment={setDeleting}
              onRequestChange={(sseId, a) => {
                const row = book.students.find((s) => s.sse_id === sseId)!
                setChangeTarget({ assessmentId: a.id, assessmentTitle: a.title, sseId, studentName: row.student.name, current: row.grades[a.id]?.score ?? null })
              }}
            />
          )}
          {book.can_edit && book.assessments.length > 0 && (
            <p className="text-muted-foreground text-xs">
              Enter o ↓ baja a la siguiente fila · ←/→ cambian de actividad · Esc deshace la celda. La nota del corte se calcula en vivo; se guarda al pulsar «Guardar».
            </p>
          )}
        </>
      )}

      <AssessmentDialog
        open={editing !== undefined}
        onOpenChange={(o) => !o && setEditing(undefined)}
        assessment={editing ?? null}
        offeringId={offeringId}
        periodId={current.id}
        weightTotal={book.weight_total}
      />
      <ChangeRequestDialog target={changeTarget} onClose={() => setChangeTarget(null)} scale={book.scale} />

      <AlertDialog open={deleting !== null} onOpenChange={(o) => !o && setDeleting(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Eliminar «{deleting?.title}»?</AlertDialogTitle>
            <AlertDialogDescription>
              {deleting && deleting.graded_count > 0
                ? `Tiene ${deleting.graded_count} nota(s) registradas; bórrelas primero o ajuste su porcentaje en lugar de eliminarla.`
                : 'La actividad no tiene notas registradas.'}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={onDelete}>Eliminar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <AlertDialog open={pendingTab !== null} onOpenChange={(o) => !o && setPendingTab(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Hay notas sin guardar</AlertDialogTitle>
            <AlertDialogDescription>Si cambia de corte se perderán los cambios no guardados.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Seguir editando</AlertDialogCancel>
            <AlertDialogAction onClick={() => pendingTab && applyTab(pendingTab)}>Descartar y cambiar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}

