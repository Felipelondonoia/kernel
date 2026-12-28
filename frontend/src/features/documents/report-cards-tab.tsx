import { useState } from 'react'
import { Link } from 'react-router'
import { AlertTriangle, Download, Eye, FileCheck2, Loader2, Pencil } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardAction, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { decideDraft, useAiFeature, useAiGenerate } from '@/features/ai/api'
import { AiButton, AiNotice } from '@/features/ai/ai-parts'
import { downloadPdf, useIssueReportCards, useReportCards, useSaveComment, viewPdf } from './api'
import { formatDateTime } from '@/lib/utils'
import type { DocumentOptions, ReportCardRow, ReportCardStatus } from './types'

const MAX = 800

/** Boletines por grupo y corte: observaciones del director, vista previa, emisión y descarga. */
export function ReportCardsTab({ options, groupId, periodId, onChange }: {
  options: DocumentOptions
  groupId?: number
  periodId?: number
  onChange: (patch: { grupo?: string; corte?: string }) => void
}) {
  const query = useReportCards(groupId, periodId)
  const issue = useIssueReportCards()
  const [editing, setEditing] = useState<ReportCardRow | null>(null)
  const [confirm, setConfirm] = useState(false)
  const d = query.data
  const issuedCount = d?.students.filter((s) => s.document).length ?? 0
  const withComment = d?.students.filter((s) => s.comment).length ?? 0

  const run = async (fn: () => Promise<void>) => {
    try {
      await fn()
    } catch (err) {
      toast.error(errorText(err, 'No fue posible generar el PDF.'))
    }
  }
  const groupLabel = (g: DocumentOptions['groups'][number]) => `${g.code} · ${g.name}${g.director ? ` — ${g.director}` : ''}`

  return (
    <div className="space-y-4">
      <div className="flex flex-col gap-3 sm:flex-row">
        <Choice ariaLabel="Grupo" className="sm:w-80" placeholder="Seleccione el grupo" value={groupId ? String(groupId) : ''}
          onChange={(v) => onChange({ grupo: v })} options={options.groups.map((g) => ({ value: String(g.id), label: groupLabel(g) }))} />
        <Choice ariaLabel="Corte" className="sm:w-64" placeholder="Seleccione el corte" value={periodId ? String(periodId) : ''}
          onChange={(v) => onChange({ corte: v })}
          options={options.assessment_periods.map((p) => ({ value: String(p.id), label: `${p.name}${p.closed ? '' : ' (abierto)'}` }))} />
      </div>

      {options.groups.length === 0 ? (
        <Card><EmptyState title="No tiene grupos asignados" description="Las observaciones del boletín las escribe el director de cada grupo." /></Card>
      ) : !groupId || !periodId ? (
        <Card><EmptyState title="Seleccione un grupo y un corte" /></Card>
      ) : query.isError ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : (
        <Card className="gap-0 py-0">
          <CardHeader className="border-b py-4">
            <CardTitle className="text-base">{d ? `${d.group.code} · ${d.period.name}` : 'Boletines'}</CardTitle>
            {d && (
              <CardDescription>
                {withComment} de {d.students.length} con observación · {issuedCount} de {d.students.length} boletines emitidos
                {!d.period.closed && ' · El corte está abierto: puede escribir observaciones y ver la vista previa; los boletines se emiten al cerrarlo.'}
              </CardDescription>
            )}
            {d && (
              <CardAction className="flex flex-wrap gap-2">
                {options.permissions.view && issuedCount > 0 && (
                  <Button variant="outline" onClick={() => run(() => downloadPdf('/documents/report-cards/pdf', `boletines-${d.group.code}-${d.period.name}.pdf`, { group_id: d.group.id, assessment_period_id: d.period.id }))}>
                    <Download /> PDF del grupo
                  </Button>
                )}
                {d.permissions.issue && (
                  <Button onClick={() => setConfirm(true)}><FileCheck2 /> {issuedCount > 0 ? 'Volver a emitir' : 'Emitir boletines'}</Button>
                )}
              </CardAction>
            )}
          </CardHeader>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Estudiante</TableHead>
                <TableHead>Observación del director</TableHead>
                <TableHead>Boletín</TableHead>
                <TableHead className="text-right">Acciones</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!d ? <TableSkeletonRows columns={4} /> : d.students.map((s) => (
                <TableRow key={s.enrollment_id}>
                  <TableCell className="min-w-48">
                    <Link to={`/estudiantes/${s.student.id}`} className="font-medium hover:underline">{s.student.name}</Link>
                    <div className="text-muted-foreground text-xs">{s.student.code}</div>
                  </TableCell>
                  <TableCell className="max-w-md min-w-64 text-sm whitespace-normal">
                    {s.comment ? <p className="line-clamp-2">{s.comment}</p> : <span className="text-muted-foreground">Sin observación</span>}
                  </TableCell>
                  <TableCell className="text-sm">
                    {s.document ? (
                      <div>
                        <div className="font-medium">{s.document.number}</div>
                        <div className="text-muted-foreground text-xs">{formatDateTime(s.document.issued_at)}</div>
                        {s.document.outdated && <Badge variant="outline" className="mt-1 border-amber-500/50 text-amber-700"><AlertTriangle /> Observación posterior</Badge>}
                      </div>
                    ) : <span className="text-muted-foreground">Sin emitir</span>}
                  </TableCell>
                  <TableCell className="text-right">
                    <div className="flex justify-end gap-1">
                      {d.permissions.comment && (
                        <Button size="sm" variant="ghost" aria-label={`Observación de ${s.student.name}`} onClick={() => setEditing(s)}><Pencil /></Button>
                      )}
                      <Button size="sm" variant="ghost" aria-label={`Vista previa de ${s.student.name}`}
                        onClick={() => run(() => viewPdf('/documents/report-cards/preview', { enrollment_id: s.enrollment_id, assessment_period_id: d.period.id }))}><Eye /></Button>
                      {s.document && (
                        <Button size="sm" variant="ghost" aria-label={`Descargar boletín de ${s.student.name}`}
                          onClick={() => run(() => downloadPdf(`/documents/${s.document!.id}/pdf`, `${s.document!.number}.pdf`))}><Download /></Button>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}

      {editing && d && <CommentDialog row={editing} status={d} onClose={() => setEditing(null)} />}
      {confirm && d && (
        <Dialog open onOpenChange={(o) => !o && setConfirm(false)}>
          <DialogContent>
            <DialogHeader>
              <DialogTitle>Emitir boletines de {d.group.code}</DialogTitle>
              <DialogDescription>
                Se emitirán {d.students.length} boletines del {d.period.name}, cada uno con consecutivo y código QR de verificación.
                {issuedCount > 0 && ' Los boletines emitidos antes quedarán anulados y reemplazados por los nuevos.'}
                {withComment < d.students.length && ` ${d.students.length - withComment} estudiantes aún no tienen observación del director.`}
              </DialogDescription>
            </DialogHeader>
            <DialogFooter>
              <Button variant="outline" onClick={() => setConfirm(false)}>Cancelar</Button>
              <Button disabled={issue.isPending} onClick={async () => {
                try {
                  const r = await issue.mutateAsync({ group_id: d.group.id, assessment_period_id: d.period.id })
                  toast.success(r.message)
                  setConfirm(false)
                } catch (err) {
                  toast.error(errorText(err))
                }
              }}>{issue.isPending && <Loader2 className="animate-spin" />} Emitir</Button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      )}
    </div>
  )
}

function CommentDialog({ row, status, onClose }: { row: ReportCardRow; status: ReportCardStatus; onClose: () => void }) {
  const save = useSaveComment()
  const [text, setText] = useState(row.comment ?? '')
  const [error, setError] = useState<string>()
  const [notes, setNotes] = useState('')
  const [aiDraft, setAiDraft] = useState<number | null>(null)
  const aiFeature = useAiFeature('report_comment')
  const ai = useAiGenerate<void, { comment: string }>(() => '/ai/report-comments/draft',
    () => ({ enrollment_id: row.enrollment_id, assessment_period_id: status.period.id, notes: notes.trim() || null }))

  async function draft() {
    setError(undefined)
    try {
      const r = await ai.mutateAsync()
      if (aiDraft) decideDraft(aiDraft, 'discarded')
      setAiDraft(r.generation_id)
      setText(r.draft.comment.slice(0, MAX))
    } catch (err) {
      setError(errorText(err, 'No fue posible redactar la observación.'))
    }
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    try {
      const r = await save.mutateAsync({ enrollment_id: row.enrollment_id, assessment_period_id: status.period.id, comment: text.trim() || null })
      if (aiDraft) decideDraft(aiDraft, 'accepted')
      toast.success(r.message)
      onClose()
    } catch (err) {
      setError(errorText(err))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>Observación de {row.student.name}</DialogTitle>
            <DialogDescription>Aparece en el boletín del {status.period.name}. La lee la familia: escriba fortalezas y aspectos por mejorar, sin diagnósticos ni datos sensibles.</DialogDescription>
          </DialogHeader>
          {aiFeature && (
            <div className="grid gap-2 rounded-lg border border-dashed p-3">
              <Label htmlFor="ai-notes" className="text-xs">Redactar con IA a partir de las notas del periodo y, si quiere, de sus apuntes</Label>
              <Input id="ai-notes" value={notes} maxLength={500} onChange={(e) => setNotes(e.target.value)} placeholder="Opcional. Ej.: participa mucho en clase; le cuesta entregar a tiempo." />
              <AiButton feature="report_comment" pending={ai.isPending} onClick={draft}>{ai.isPending ? 'Redactando…' : aiDraft ? 'Redactar otra versión' : 'Redactar con IA'}</AiButton>
            </div>
          )}
          {aiDraft && <AiNotice simulated={aiFeature?.simulated} />}
          <div className="grid gap-1.5">
            <Textarea aria-label="Observación" rows={6} maxLength={MAX} value={text} onChange={(e) => setText(e.target.value)} />
            <div className="text-muted-foreground flex justify-between text-xs">
              <span>{row.document ? 'El boletín ya emitido no cambia: habrá que volver a emitirlo.' : ''}</span>
              <span>{text.length}/{MAX}</span>
            </div>
            {error && <p role="alert" className="text-destructive text-xs">{error}</p>}
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => { if (aiDraft) decideDraft(aiDraft, 'discarded'); onClose() }}>Cancelar</Button>
            <Button type="submit" disabled={save.isPending || ai.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
