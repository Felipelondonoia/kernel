import { useMemo, useState } from 'react'
import { BookmarkPlus, ChevronLeft, ChevronRight, Library, Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Choice } from '@/components/common/choice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { formatScore, levelOf, levelTone } from '@/features/grades/grade-logic'
import type { GradingScale } from '@/features/grades/types'
import { useRubricActions, useRubricLibrary, useRubricSheet } from './api'
import { rubricScore } from './logic'
import { RubricEditor } from './rubric-editor'
import { RubricGrid } from './rubric-grid'
import type { Rubric, RubricInput, RubricSheet } from './types'

const toInput = (r: Rubric): RubricInput => ({ title: r.title, description: r.description, levels: r.levels, criteria: r.criteria.map((c) => ({ id: c.id, title: c.title, weight: c.weight, descriptors: c.descriptors })) })

export function RubricTab({ assessmentId, scale, canManage }: { assessmentId: number; scale: GradingScale; canManage: boolean }) {
  const sheet = useRubricSheet(assessmentId)
  const actions = useRubricActions(assessmentId)
  const library = useRubricLibrary(canManage)
  const [editing, setEditing] = useState(false)
  const [picking, setPicking] = useState(false)
  const [grading, setGrading] = useState<number | null>(null)
  const [libraryId, setLibraryId] = useState('')

  if (sheet.isError) return <ErrorState error={sheet.error} onRetry={() => sheet.refetch()} />
  if (!sheet.data) return <Skeleton className="h-64 w-full" />
  const { rubric, students } = sheet.data
  const graded = students.filter((s) => Object.keys(s.levels).length > 0).length

  const fromLibrary = async () => {
    try {
      await actions.attach.mutateAsync({ from_rubric_id: Number(libraryId) })
      toast.success('Rúbrica aplicada a la actividad.')
      setPicking(false)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <div className="space-y-4">
      {!rubric ? (
        <Card>
          <EmptyState
            title="Esta actividad no tiene rúbrica"
            description={canManage ? 'Cree una rúbrica o use una de su biblioteca. Al calificar, elija un nivel por criterio y la nota pasa a la planilla.' : 'El docente aún no ha definido una rúbrica para esta actividad.'}
            action={canManage && (
              <div className="flex flex-wrap justify-center gap-2">
                <Button onClick={() => setEditing(true)}><Plus /> Crear rúbrica</Button>
                <Button variant="outline" onClick={() => setPicking(true)} disabled={!library.data?.rubrics.length}><Library /> Usar de mi biblioteca</Button>
              </div>
            )}
          />
        </Card>
      ) : (
        <>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 className="text-lg font-semibold">{rubric.title}</h2>
              <p className="text-muted-foreground text-sm">{rubric.description ?? 'Rúbrica de la actividad'} · {graded} de {students.length} calificados</p>
            </div>
            {canManage && (
              <div className="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" onClick={() => setEditing(true)}><Pencil /> Editar</Button>
                <Button variant="outline" size="sm" onClick={async () => {
                  try {
                    await actions.toLibrary.mutateAsync()
                    toast.success('Rúbrica guardada en su biblioteca.')
                  } catch (e) {
                    toast.error(errorText(e))
                  }
                }}><BookmarkPlus /> Guardar en mi biblioteca</Button>
                {!sheet.data.scored && (
                  <Button variant="ghost" size="sm" onClick={async () => {
                    try {
                      await actions.detach.mutateAsync()
                      toast.success('Rúbrica quitada.')
                    } catch (e) {
                      toast.error(errorText(e))
                    }
                  }}><Trash2 /> Quitar</Button>
                )}
              </div>
            )}
          </div>
          <RubricGrid rubric={rubric} decimals={scale.decimals} />
          <Card className="py-0">
            <CardContent className="p-0">
              <table className="w-full text-sm" aria-label="Calificación con rúbrica">
                <thead className="bg-muted/60 text-left">
                  <tr>
                    <th scope="col" className="px-4 py-2 font-medium">Estudiante</th>
                    {rubric.criteria.map((c) => <th key={c.id} scope="col" className="hidden px-3 py-2 font-medium lg:table-cell">{c.title}</th>)}
                    <th scope="col" className="px-3 py-2 font-medium">Nota</th>
                    <th scope="col" className="px-3 py-2"><span className="sr-only">Acciones</span></th>
                  </tr>
                </thead>
                <tbody>
                  {students.map((s, i) => (
                    <tr key={s.sse_id} className="border-t">
                      <td className="px-4 py-2">{s.name}</td>
                      {rubric.criteria.map((c) => <td key={c.id} className="text-muted-foreground hidden px-3 py-2 lg:table-cell">{s.levels[c.id] !== undefined ? rubric.levels[s.levels[c.id]].name : '—'}</td>)}
                      <td className="px-3 py-2"><ScoreBadge score={s.score} scale={scale} /></td>
                      <td className="px-3 py-2 text-right">
                        {canManage && <Button size="sm" variant="outline" onClick={() => setGrading(i)} aria-label={`Calificar a ${s.name}`}>Calificar</Button>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </CardContent>
          </Card>
        </>
      )}

      <RubricEditor
        open={editing}
        onOpenChange={setEditing}
        initial={rubric ? toInput(rubric) : null}
        defaultLevels={sheet.data.default_levels}
        locked={sheet.data.scored}
        title={rubric ? 'Editar rúbrica' : 'Nueva rúbrica'}
        onSave={async (input) => {
          await actions.attach.mutateAsync(input)
          toast.success('Rúbrica guardada.')
        }}
      />

      <Dialog open={picking} onOpenChange={setPicking}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Usar una rúbrica de mi biblioteca</DialogTitle>
            <DialogDescription>Se copia a esta actividad; los cambios posteriores no afectan la de la biblioteca.</DialogDescription>
          </DialogHeader>
          <Choice ariaLabel="Rúbrica de la biblioteca" value={libraryId} onChange={setLibraryId} options={(library.data?.rubrics ?? []).map((r) => ({ value: String(r.id), label: `${r.title} · ${r.criteria.length} criterios` }))} />
          <DialogFooter>
            <Button variant="outline" onClick={() => setPicking(false)}>Cancelar</Button>
            <Button onClick={fromLibrary} disabled={!libraryId || actions.attach.isPending}>{actions.attach.isPending && <Loader2 className="animate-spin" />} Aplicar</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {rubric && grading !== null && (
        <RubricScoreDialog sheet={sheet.data} rubric={rubric} index={grading} onIndex={setGrading} scale={scale} assessmentId={assessmentId} />
      )}
    </div>
  )
}

export function ScoreBadge({ score, scale }: { score: number | null; scale: GradingScale }) {
  if (score === null) return <span className="text-muted-foreground">—</span>
  const level = levelOf(score, scale)
  return (
    <span className="inline-flex items-center gap-1.5">
      <span className={cn('font-semibold tabular-nums', score < scale.passing_score && 'text-destructive')}>{formatScore(score, scale.decimals)}</span>
      {level && <Badge className={cn('border-transparent', levelTone(level))}>{level}</Badge>}
    </span>
  )
}

/** Calificar estudiante por estudiante: un toque por criterio y «Guardar y siguiente». */
function RubricScoreDialog({ sheet, rubric, index, onIndex, scale, assessmentId }: {
  sheet: RubricSheet
  rubric: Rubric
  index: number
  onIndex: (i: number | null) => void
  scale: GradingScale
  assessmentId: number
}) {
  const student = sheet.students[index]
  const { score } = useRubricActions(assessmentId)
  const [picked, setPicked] = useState<Record<number, Record<string, number>>>({})
  const levels = useMemo(() => picked[student.sse_id] ?? student.levels, [picked, student])
  const live = rubricScore(rubric, levels, scale)

  const save = async (next: boolean) => {
    try {
      const res = await score.mutateAsync({ sseId: student.sse_id, levels })
      toast.success(`${student.name}: ${formatScore(res.score, scale.decimals)}`)
      if (next && index < sheet.students.length - 1) onIndex(index + 1)
      else onIndex(null)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onIndex(null)}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl">
        <DialogHeader>
          <DialogTitle>{student.name}</DialogTitle>
          <DialogDescription>Estudiante {index + 1} de {sheet.students.length}. Toque un nivel en cada criterio.</DialogDescription>
        </DialogHeader>
        <RubricGrid rubric={rubric} selected={levels} decimals={scale.decimals} onPick={(cid, lvl) => setPicked((p) => ({ ...p, [student.sse_id]: { ...levels, [cid]: lvl } }))} />
        <div className="flex items-center gap-2 text-sm" aria-live="polite">
          Nota calculada: <ScoreBadge score={live} scale={scale} />
          {live === null && <span className="text-muted-foreground">(falta elegir algún criterio)</span>}
        </div>
        <DialogFooter className="gap-2 sm:justify-between">
          <div className="flex gap-2">
            <Button variant="ghost" size="sm" disabled={index === 0} onClick={() => onIndex(index - 1)} aria-label="Estudiante anterior"><ChevronLeft /> Anterior</Button>
            <Button variant="ghost" size="sm" disabled={index === sheet.students.length - 1} onClick={() => onIndex(index + 1)} aria-label="Estudiante siguiente">Siguiente <ChevronRight /></Button>
          </div>
          <div className="flex gap-2">
            <Button variant="outline" disabled={live === null || score.isPending} onClick={() => save(false)}>Guardar</Button>
            <Button disabled={live === null || score.isPending} onClick={() => save(true)}>{score.isPending && <Loader2 className="animate-spin" />} Guardar y siguiente</Button>
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
