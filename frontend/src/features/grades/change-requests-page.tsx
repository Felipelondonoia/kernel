import { useState } from 'react'
import { Link } from 'react-router'
import { Check, Loader2, X } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { cn, formatDateTime } from '@/lib/utils'
import { useChangeRequestMutations, useChangeRequests } from './api'
import { formatScore } from './grade-logic'
import type { GradeChangeRequest } from './types'

const STATUS: Record<GradeChangeRequest['status'], { label: string; variant: 'secondary' | 'success' | 'destructive' }> = {
  pending: { label: 'Pendiente', variant: 'secondary' },
  approved: { label: 'Aprobada', variant: 'success' },
  rejected: { label: 'Rechazada', variant: 'destructive' },
}

export function ChangeRequestsPage() {
  const [status, setStatus] = useState<'pending' | 'all'>('pending')
  const query = useChangeRequests(status)
  const { review } = useChangeRequestMutations()
  const [decision, setDecision] = useState<{ req: GradeChangeRequest; approve: boolean } | null>(null)
  const [notes, setNotes] = useState('')
  const [notesError, setNotesError] = useState<string | null>(null)

  const open = (req: GradeChangeRequest, approve: boolean) => {
    setNotes('')
    setNotesError(null)
    setDecision({ req, approve })
  }

  const submit = async () => {
    if (!decision) return
    if (!decision.approve && notes.trim().length === 0) {
      setNotesError('Indique por qué se rechaza la solicitud.')
      return
    }
    try {
      await review.mutateAsync({ id: decision.req.id, approve: decision.approve, notes: notes.trim() })
      toast.success(decision.approve ? 'Solicitud aprobada: la nota fue actualizada' : 'Solicitud rechazada')
      setDecision(null)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible registrar la decisión.')
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader title="Solicitudes de cambio de nota" description="Correcciones de notas en cortes cerrados. Al aprobar, la nota se actualiza y queda en el historial con la solicitud." />
      <div role="tablist" className="bg-muted inline-flex gap-1 rounded-lg p-1">
        {(['pending', 'all'] as const).map((s) => (
          <button
            key={s}
            role="tab"
            aria-selected={status === s}
            onClick={() => setStatus(s)}
            className={cn('rounded-md px-3 py-1.5 text-sm', status === s ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}
          >
            {s === 'pending' ? 'Pendientes' : 'Todas'}
          </button>
        ))}
      </div>
      <Card className="gap-0 py-0">
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Estudiante</TableHead>
                <TableHead>Asignatura · actividad</TableHead>
                <TableHead className="text-center">Nota</TableHead>
                <TableHead>Motivo</TableHead>
                <TableHead>Solicitó</TableHead>
                <TableHead>Estado</TableHead>
                <TableHead className="w-0" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isPending && <TableSkeletonRows columns={7} />}
              {query.data?.map((r) => (
                <TableRow key={r.id}>
                  <TableCell className="font-medium">{r.student}</TableCell>
                  <TableCell>
                    <Link className="hover:underline" to={`/calificaciones/${r.offering_id}`}>
                      {r.subject} · {r.group}
                    </Link>
                    <div className="text-muted-foreground text-xs">
                      {r.assessment_period} · {r.assessment}
                    </div>
                  </TableCell>
                  <TableCell className="text-center whitespace-nowrap tabular-nums">
                    <span className="text-muted-foreground line-through">{formatScore(r.current_score) || '—'}</span> → <strong>{formatScore(r.requested_score)}</strong>
                  </TableCell>
                  <TableCell className="max-w-xs text-sm">{r.reason}</TableCell>
                  <TableCell className="text-sm">
                    {r.requested_by}
                    <div className="text-muted-foreground text-xs">{formatDateTime(r.requested_at)}</div>
                  </TableCell>
                  <TableCell>
                    <Badge variant={STATUS[r.status].variant}>{STATUS[r.status].label}</Badge>
                    {r.review_notes && <div className="text-muted-foreground mt-1 max-w-48 text-xs">{r.review_notes}</div>}
                  </TableCell>
                  <TableCell>
                    {r.can_review && (
                      <div className="flex gap-1">
                        <Button size="sm" onClick={() => open(r, true)} aria-label={`Aprobar solicitud de ${r.student}`}>
                          <Check /> Aprobar
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => open(r, false)} aria-label={`Rechazar solicitud de ${r.student}`}>
                          <X />
                        </Button>
                      </div>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        {query.data?.length === 0 && <EmptyState title={status === 'pending' ? 'No hay solicitudes pendientes' : 'No hay solicitudes'} />}
      </Card>

      <Dialog open={decision !== null} onOpenChange={(o) => !o && setDecision(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{decision?.approve ? 'Aprobar' : 'Rechazar'} solicitud</DialogTitle>
            <DialogDescription>
              {decision?.req.student} · {decision?.req.subject} · {decision?.req.assessment}: {formatScore(decision?.req.current_score ?? null) || 'sin nota'} →{' '}
              {formatScore(decision?.req.requested_score ?? null)}
            </DialogDescription>
          </DialogHeader>
          <div className="grid gap-1.5">
            <Label htmlFor="notes">Observación {decision?.approve ? '(opcional)' : ''}</Label>
            <Textarea id="notes" rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} aria-invalid={!!notesError} />
            {notesError && (
              <p role="alert" className="text-destructive text-xs">
                {notesError}
              </p>
            )}
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDecision(null)}>
              Cancelar
            </Button>
            <Button variant={decision?.approve ? 'default' : 'destructive'} onClick={submit} disabled={review.isPending}>
              {review.isPending && <Loader2 className="animate-spin" />} {decision?.approve ? 'Aprobar y aplicar' : 'Rechazar'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
