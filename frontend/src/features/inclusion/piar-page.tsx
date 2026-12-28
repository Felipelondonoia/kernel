import { useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { ArrowLeft, Check, Download, FileText, Loader2, RotateCcw, Undo2 } from 'lucide-react'
import { toast } from 'sonner'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { formatDate } from '@/features/evaluation/logic'
import { downloadPiar, useAcknowledgePiar, usePiar, useReviewPiar } from './api'
import { DiagnosisForm } from './diagnosis-form'
import { Annex1, Annex2, Annex3, FollowupView } from './annexes'
import { accommodationLines, STATUS_CLASS } from './logic'
import { EasyReadTab } from './easy-read'
import type { PiarDetail } from './types'

type Tab = 'anexo1' | 'anexo2' | 'anexo3' | 'lectura' | 'seguimiento' | 'historial'
const TABS: [Tab, string][] = [['anexo1', 'Anexo 1 · Información general'], ['anexo2', 'Anexo 2 · Ajustes razonables'], ['anexo3', 'Anexo 3 · Acta de acuerdo'], ['lectura', 'Lectura fácil'], ['seguimiento', 'Seguimiento'], ['historial', 'Historial']]

export function PiarPage() {
  const studentId = Number(useParams().studentId)
  const query = usePiar(studentId)
  useBreadcrumbLabel(`/inclusion/${studentId}`, query.data?.student.name)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  return <PiarView d={query.data} />
}

export function PiarView({ d, embedded = false }: { d: PiarDetail; embedded?: boolean }) {
  const [params, setParams] = useSearchParams()
  const [editing, setEditing] = useState(false)
  const [reviewMode, setReviewMode] = useState<'approve' | 'return' | null>(null)
  const [downloading, setDownloading] = useState(false)
  const ack = useAcknowledgePiar(d.student.id)
  const p = d.piar
  const tab = (TABS.find((t) => t[0] === params.get('anexo'))?.[0] ?? 'anexo1') as Tab

  const download = async () => {
    setDownloading(true)
    try {
      await downloadPiar(d.student.id, d.student.name)
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      setDownloading(false)
    }
  }

  return (
    <div className="space-y-4">
      {!embedded && (
        <>
          <Link to="/inclusion" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-sm"><ArrowLeft className="size-4" /> Inclusión (PIAR)</Link>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h1 className="text-2xl font-semibold tracking-tight">PIAR de {d.student.name}</h1>
              <p className="text-muted-foreground text-sm">{d.student.group ?? 'Sin grupo'} · {d.academic_period.name}{p && ` · versión ${p.version}`}</p>
            </div>
            {p && (
              <div className="flex flex-wrap gap-2">
                <Button variant="outline" onClick={download} disabled={downloading}>{downloading ? <Loader2 className="animate-spin" /> : <Download />} Descargar PDF</Button>
                {d.can.create && !editing && <Button variant="outline" onClick={() => setEditing(true)}><RotateCcw /> Cambiar el diagnóstico</Button>}
              </div>
            )}
          </div>
        </>
      )}

      {!p && (d.can.create ? (
        <DiagnosisForm studentId={d.student.id} categories={d.categories} />
      ) : (
        <Card><CardContent className="text-muted-foreground text-sm">{d.enrolled ? 'El estudiante no tiene PIAR en este año lectivo.' : 'El estudiante no está matriculado en el año lectivo actual.'}</CardContent></Card>
      ))}

      {p && editing && <DiagnosisForm studentId={d.student.id} categories={d.categories} initial={p} onDone={() => setEditing(false)} />}

      {p && (
        <>
          <Card className="gap-3 py-5">
            <CardContent className="space-y-3 px-5">
              <div className="flex flex-wrap items-center gap-2">
                <Badge className={STATUS_CLASS[p.status]}>{p.status_label}</Badge>
                {p.categories.map((c) => <Badge key={c} variant="outline">{c}</Badge>)}
                {p.status === 'approved' && <Badge variant={p.family_ack_at ? 'success' : 'outline'}>{p.family_ack_at ? `Familia confirmó el ${formatDate(p.family_ack_at)}` : 'Falta la confirmación de la familia'}</Badge>}
                {embedded && <Button size="sm" variant="outline" className="ml-auto" asChild><Link to={`/inclusion/${d.student.id}`}><FileText /> Abrir el PIAR</Link></Button>}
              </div>
              {p.status === 'returned' && p.review_comment && (
                <div className="rounded-md border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200" role="status">
                  <strong>Devuelto por {p.reviewer}:</strong> {p.review_comment} {d.can.create && 'Corrija el diagnóstico para regenerar el PIAR.'}
                </div>
              )}
              {p.status === 'in_review' && <p className="text-muted-foreground text-sm">Los ajustes se aplicarán en la plataforma cuando orientación o coordinación apruebe el PIAR.</p>}
              {p.status === 'approved' && (
                <div className="text-sm">
                  <span className="font-medium">Ajustes que ya aplica la plataforma: </span>
                  {accommodationLines(p.accommodations).join(' · ') || 'ninguno automático; aplique los ajustes del Anexo 2 en clase.'}
                </div>
              )}
              {(d.can.review || d.can.acknowledge) && (
                <div className="flex flex-wrap gap-2 border-t pt-3">
                  {d.can.review && (
                    <>
                      <Button onClick={() => setReviewMode('approve')}><Check /> Aprobar</Button>
                      <Button variant="outline" onClick={() => setReviewMode('return')}><Undo2 /> Devolver</Button>
                    </>
                  )}
                  {d.can.acknowledge && (
                    <Button onClick={() => ack.mutateAsync(p.id).then(() => toast.success('Gracias. Quedó registrado que conoce y acepta el PIAR.')).catch((e) => toast.error(errorText(e)))} disabled={ack.isPending}>
                      {ack.isPending ? <Loader2 className="animate-spin" /> : <Check />} Conozco y acepto el PIAR
                    </Button>
                  )}
                </div>
              )}
            </CardContent>
          </Card>

          <div role="tablist" aria-label="Anexos del PIAR" className="bg-muted flex gap-1 overflow-x-auto rounded-lg p-1">
            {TABS.map(([key, label]) => (
              <button key={key} role="tab" type="button" aria-selected={tab === key}
                onClick={() => setParams((prev) => { const n = new URLSearchParams(prev); n.set('anexo', key); return n }, { replace: true })}
                className={cn('shrink-0 rounded-md px-3 py-1.5 text-sm whitespace-nowrap', tab === key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>
                {label}
              </button>
            ))}
          </div>
          <p className="text-muted-foreground text-xs">Generado automáticamente por la plataforma el {formatDate(p.content.generated_at, true)} a partir del diagnóstico. No se diligencia a mano: para cambiarlo, se actualiza el diagnóstico.</p>
          {tab === 'anexo1' && <Annex1 c={p.content} />}
          {tab === 'anexo2' && <Annex2 c={p.content} />}
          {tab === 'anexo3' && <Annex3 c={p.content} reviewer={p.status === 'approved' ? p.reviewer : null} reviewedAt={p.status === 'approved' ? p.reviewed_at : null} familyAck={p.family_ack_at ? { by: p.family_ack_by, at: p.family_ack_at } : null} />}
          {tab === 'lectura' && <EasyReadTab piarId={p.id} studentId={d.student.id} saved={p.content.easy_read ?? null} canEdit={d.can.create} />}
          {tab === 'seguimiento' && <FollowupView f={d.followup} />}
          {tab === 'historial' && (
            <Card><CardContent>
              <ol className="space-y-2 text-sm">
                {p.events.map((e, i) => (
                  <li key={i} className="flex flex-wrap gap-x-2"><span className="font-medium">{e.action}</span><span className="text-muted-foreground">{e.by} · {e.at && formatDate(e.at, true)}</span>{e.comment && <span className="w-full">«{e.comment}»</span>}</li>
                ))}
              </ol>
            </CardContent></Card>
          )}
        </>
      )}
      {p && reviewMode && <ReviewDialog studentId={d.student.id} piarId={p.id} mode={reviewMode} onClose={() => setReviewMode(null)} />}
    </div>
  )
}

function ReviewDialog({ studentId, piarId, mode, onClose }: { studentId: number; piarId: number; mode: 'approve' | 'return'; onClose: () => void }) {
  const [comment, setComment] = useState('')
  const [error, setError] = useState<string | null>(null)
  const review = useReviewPiar(studentId)
  const send = async () => {
    setError(null)
    try {
      await review.mutateAsync({ id: piarId, decision: mode, comment: comment.trim() || undefined })
      toast.success(mode === 'approve' ? 'PIAR aprobado. Los ajustes ya se aplican.' : 'PIAR devuelto al docente.')
      onClose()
    } catch (e) {
      setError(errorText(e))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{mode === 'approve' ? 'Aprobar el PIAR' : 'Devolver el PIAR'}</DialogTitle>
          <DialogDescription>{mode === 'approve' ? 'Al aprobarlo, la plataforma aplica los ajustes y avisa a la familia para que confirme el acta.' : 'El docente debe corregir el diagnóstico para que la plataforma regenere los formatos.'}</DialogDescription>
        </DialogHeader>
        <div className="space-y-1.5">
          <Label htmlFor="piar-review-comment">{mode === 'approve' ? 'Observación (opcional)' : 'Qué debe corregirse'}</Label>
          <Textarea id="piar-review-comment" rows={3} maxLength={1000} value={comment} onChange={(e) => setComment(e.target.value)} />
        </div>
        {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={send} disabled={review.isPending || (mode === 'return' && !comment.trim())}>{review.isPending && <Loader2 className="animate-spin" />} {mode === 'approve' ? 'Aprobar' : 'Devolver'}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

