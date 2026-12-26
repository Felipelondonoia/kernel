import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { CalendarClock, CircleCheck, CircleDashed, CircleMinus, FileText, Lock, MessageSquarePlus, Pencil, Send, Unlock, UserRound } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useCase } from './api'
import {
  CitationDialog, CitationResultDialog, CloseDialog, CommitmentDialog, CommitmentReviewDialog, EditCaseDialog, EntryDialog, ExternalReferralDialog, ReferralDialog, StepDialog,
} from './case-dialogs'
import { CaseStatusBadge, TypeBadge } from './badges'
import { formatDate } from './labels'
import type { CaseDetail, CaseStep, Citation, Commitment } from './types'

type DialogState =
  | { kind: 'step'; step: CaseStep }
  | { kind: 'entry'; statement: boolean }
  | { kind: 'citation' }
  | { kind: 'citation-result'; citation: Citation }
  | { kind: 'commitment' }
  | { kind: 'commitment-review'; commitment: Commitment }
  | { kind: 'referral' }
  | { kind: 'external'; id: number; status: string }
  | { kind: 'edit' }
  | { kind: 'close'; reopen: boolean }

export function CaseDetailPage() {
  const id = Number(useParams().id)
  const query = useCase(id)
  const [dialog, setDialog] = useState<DialogState | null>(null)

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <div className="space-y-4"><Skeleton className="h-10 w-2/3" /><Skeleton className="h-64" /></div>
  const c = query.data
  const manage = c.permissions.manage
  const close = () => setDialog(null)

  return (
    <div className="space-y-6">
      <PageHeader
        title={c.title}
        description={`${c.code} · ${c.category_label} · hechos del ${formatDate(c.occurred_on)}`}
        actions={
          <>
            {manage && <Button variant="outline" onClick={() => setDialog({ kind: 'edit' })}><Pencil /> Clasificación</Button>}
            {manage && <Button variant="outline" onClick={() => setDialog({ kind: 'close', reopen: false })}><Lock /> Cerrar caso</Button>}
            {c.permissions.reopen && <Button variant="outline" onClick={() => setDialog({ kind: 'close', reopen: true })}><Unlock /> Reabrir</Button>}
          </>
        }
      />
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <TypeBadge type={c.situation_type} />
        <CaseStatusBadge status={c.status} label={c.status_label} />
        <span className="text-muted-foreground">{c.type_label}</span>
        <span className="text-muted-foreground ml-auto flex items-center gap-1"><UserRound className="size-4" /> {c.responsible?.name ?? 'Sin responsable asignado'}</span>
      </div>
      {c.access === 'family' && (
        <p className="bg-muted rounded-md px-4 py-3 text-sm">
          La institución atiende esta situación según la ruta de la Ley 1620. Aquí ve el avance, las citaciones y los compromisos de su hijo. Para más información comuníquese con coordinación.
        </p>
      )}
      {c.access === 'reporter' && (
        <p className="bg-muted rounded-md px-4 py-3 text-sm">Usted reportó esta situación. Coordinación y orientación la gestionan; aquí ve el avance de la ruta.</p>
      )}
      {c.status === 'closed' && c.closing_summary && (
        <Card><CardHeader><CardTitle className="text-base">Cierre</CardTitle><CardDescription>{c.closed_at && formatDate(c.closed_at)}</CardDescription></CardHeader>
          <CardContent className="text-sm whitespace-pre-line">{c.closing_summary}</CardContent></Card>
      )}

      <div className="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="space-y-6">
          <Route c={c} onStep={manage ? (step) => setDialog({ kind: 'step', step }) : undefined} />
          {c.actions && (
            <Card>
              <CardHeader>
                <CardTitle className="text-base">Bitácora</CardTitle>
                <CardDescription>Lo más reciente primero.</CardDescription>
                {manage && (
                  <CardAction className="flex gap-2">
                    <Button size="sm" variant="outline" onClick={() => setDialog({ kind: 'entry', statement: true })}><FileText /> Descargos</Button>
                    <Button size="sm" variant="outline" onClick={() => setDialog({ kind: 'entry', statement: false })}><MessageSquarePlus /> Nota</Button>
                  </CardAction>
                )}
              </CardHeader>
              <CardContent>
                <ol className="space-y-3" aria-label="Bitácora del caso">
                  {c.actions.map((a) => (
                    <li key={a.id} className={cn('border-l-2 pl-3', a.type === 'statement' ? 'border-amber-500' : a.type === 'note' ? 'border-primary' : 'border-muted')}>
                      <div className="text-sm font-medium">{a.summary}</div>
                      {a.body && <p className="text-sm whitespace-pre-line">{a.body}</p>}
                      <div className="text-muted-foreground text-xs">{formatDate(a.created_at, true)} · {a.author}</div>
                    </li>
                  ))}
                </ol>
              </CardContent>
            </Card>
          )}
        </div>

        <div className="space-y-6">
          {c.description !== undefined && (
            <Card>
              <CardHeader><CardTitle className="text-base">Hechos</CardTitle></CardHeader>
              <CardContent className="space-y-3 text-sm">
                <p className="whitespace-pre-line">{c.description}</p>
                <dl className="text-muted-foreground grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
                  {c.place && <><dt>Lugar</dt><dd>{c.place}</dd></>}
                  <dt>Reportó</dt><dd>{c.reporter} · {c.reported_at && formatDate(c.reported_at, true)}</dd>
                  {c.source_note && (
                    <><dt>Origen</dt><dd>Novedad «{c.source_note.label}» en {c.source_note.subject}, {formatDate(c.source_note.date)}</dd></>
                  )}
                </dl>
              </CardContent>
            </Card>
          )}
          <Card>
            <CardHeader><CardTitle className="text-base">{c.access === 'family' ? 'Estudiante' : 'Estudiantes involucrados'}</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y text-sm">
                {c.students.map((s) => (
                  <li key={s.id} className="flex items-center justify-between gap-2 py-2">
                    <div>
                      <Link to={`/estudiantes/${s.id}`} className="font-medium hover:underline">{s.name}</Link>
                      <div className="text-muted-foreground text-xs">{s.group ?? s.code}</div>
                    </div>
                    {c.access !== 'family' && <Badge variant={s.role === 'afectado' ? 'default' : 'outline'}>{s.role_label}</Badge>}
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
          {c.citations && (
            <Section title="Citaciones a acudientes" empty="Sin citaciones." action={manage ? <Button size="sm" variant="outline" onClick={() => setDialog({ kind: 'citation' })}><CalendarClock /> Citar</Button> : undefined}>
              {c.citations.map((x) => (
                <li key={x.id} className="py-2">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-medium">{formatDate(x.scheduled_at, true)}</span>
                    <Badge variant={x.status === 'attended' ? 'secondary' : x.status === 'missed' ? 'destructive' : 'outline'}>{x.status_label}</Badge>
                  </div>
                  <div className="text-muted-foreground text-xs">Acudiente de {x.student.name}{x.guardian ? ` · ${x.guardian}` : ''} · {x.place}</div>
                  <p className="mt-1">{x.reason}</p>
                  {x.outcome && <p className="text-muted-foreground mt-1 whitespace-pre-line">Resultado: {x.outcome}</p>}
                  {manage && <Button size="sm" variant="link" className="h-auto px-0" onClick={() => setDialog({ kind: 'citation-result', citation: x })}>Registrar resultado</Button>}
                </li>
              ))}
            </Section>
          )}
          {c.commitments && (
            <Section title="Compromisos" empty="Sin compromisos." action={manage ? <Button size="sm" variant="outline" onClick={() => setDialog({ kind: 'commitment' })}>Agregar</Button> : undefined}>
              {c.commitments.map((x) => (
                <li key={x.id} className="py-2">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-muted-foreground text-xs">{x.party_label}{x.student ? ` · ${x.student.name}` : ''} · revisión {formatDate(x.due_on)}</span>
                    <Badge variant={x.status === 'fulfilled' ? 'secondary' : x.status === 'unfulfilled' ? 'destructive' : 'outline'}>{x.status_label}</Badge>
                  </div>
                  <p className="mt-1">{x.description}</p>
                  {x.review_notes && <p className="text-muted-foreground mt-1">{x.review_notes}</p>}
                  {manage && <Button size="sm" variant="link" className="h-auto px-0" onClick={() => setDialog({ kind: 'commitment-review', commitment: x })}>Revisar</Button>}
                </li>
              ))}
            </Section>
          )}
          {c.referrals && (
            <Section title="Remisiones" empty="Sin remisiones." action={manage ? <Button size="sm" variant="outline" onClick={() => setDialog({ kind: 'referral' })}><Send /> Remitir</Button> : undefined}>
              {c.referrals.map((r) => (
                <li key={r.id} className="py-2">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-medium">{r.destination_label}</span>
                    <Badge variant={r.status === 'sent' ? 'default' : 'outline'}>{r.status_label}</Badge>
                  </div>
                  <div className="text-muted-foreground text-xs">{r.student.name} · {formatDate(r.created_at)}</div>
                  <p className="mt-1">{r.reason}</p>
                  {r.response ? <p className="text-muted-foreground mt-1 whitespace-pre-line">Respuesta: {r.response}</p>
                    : r.has_response && <p className="text-muted-foreground mt-1 flex items-center gap-1 text-xs"><Lock className="size-3" /> Respuesta reservada de orientación escolar.</p>}
                  {r.can_respond && r.destination === 'orientacion' && <Button size="sm" variant="link" className="h-auto px-0" asChild><Link to="/convivencia/remisiones">Atender en la bandeja</Link></Button>}
                  {r.can_respond && r.destination !== 'orientacion' && (
                    <Button size="sm" variant="link" className="h-auto px-0" onClick={() => setDialog({ kind: 'external', id: r.id, status: r.status })}>Actualizar</Button>
                  )}
                </li>
              ))}
            </Section>
          )}
        </div>
      </div>

      {dialog?.kind === 'step' && <StepDialog c={c} step={dialog.step} onClose={close} />}
      {dialog?.kind === 'entry' && <EntryDialog c={c} statement={dialog.statement} onClose={close} />}
      {dialog?.kind === 'citation' && <CitationDialog c={c} onClose={close} />}
      {dialog?.kind === 'citation-result' && <CitationResultDialog c={c} citation={dialog.citation} onClose={close} />}
      {dialog?.kind === 'commitment' && <CommitmentDialog c={c} onClose={close} />}
      {dialog?.kind === 'commitment-review' && <CommitmentReviewDialog c={c} commitment={dialog.commitment} onClose={close} />}
      {dialog?.kind === 'referral' && <ReferralDialog c={c} onClose={close} />}
      {dialog?.kind === 'external' && <ExternalReferralDialog c={c} referralId={dialog.id} current={dialog.status} onClose={close} />}
      {dialog?.kind === 'edit' && <EditCaseDialog c={c} onClose={close} />}
      {dialog?.kind === 'close' && <CloseDialog c={c} reopen={dialog.reopen} onClose={close} />}
    </div>
  )
}

function Route({ c, onStep }: { c: CaseDetail; onStep?: (s: CaseStep) => void }) {
  const done = c.steps.filter((s) => s.status !== 'pending').length
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Ruta de atención</CardTitle>
        <CardDescription>{done} de {c.steps.length} pasos · protocolo para situaciones tipo {['', 'I', 'II', 'III'][c.situation_type]}</CardDescription>
      </CardHeader>
      <CardContent>
        <ol className="space-y-2" aria-label="Ruta de atención">
          {c.steps.map((s) => {
            const Icon = s.status === 'done' ? CircleCheck : s.status === 'not_applicable' ? CircleMinus : CircleDashed
            return (
              <li key={s.id} data-testid={`step-${s.code}`} className={cn('flex items-start gap-3 rounded-md border p-3', s.overdue && 'border-destructive/50 bg-destructive/5')}>
                <Icon className={cn('mt-0.5 size-5 shrink-0', s.status === 'done' ? 'text-success' : s.status === 'not_applicable' ? 'text-muted-foreground' : s.overdue ? 'text-destructive' : 'text-muted-foreground')} />
                <div className="min-w-0 flex-1 text-sm">
                  <div className={cn('font-medium', s.status === 'not_applicable' && 'line-through decoration-1')}>{s.title}</div>
                  <div className="text-muted-foreground text-xs">
                    {s.status === 'pending'
                      ? <>Plazo: {formatDate(s.due_on)}{s.overdue && <Badge variant="destructive" className="ml-2">Vencido</Badge>}</>
                      : <>{s.status_label}{s.completed_at && ` el ${formatDate(s.completed_at)}`}{s.completed_by && ` · ${s.completed_by}`}</>}
                  </div>
                  {s.notes && <p className="mt-1 whitespace-pre-line">{s.notes}</p>}
                </div>
                {onStep && <Button size="sm" variant={s.status === 'pending' ? 'default' : 'ghost'} onClick={() => onStep(s)}>{s.status === 'pending' ? 'Registrar' : 'Editar'}</Button>}
              </li>
            )
          })}
        </ol>
      </CardContent>
    </Card>
  )
}

function Section({ title, empty, action, children }: { title: string; empty: string; action?: React.ReactNode; children: React.ReactNode[] }) {
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">{title}</CardTitle>
        {action && <CardAction>{action}</CardAction>}
      </CardHeader>
      <CardContent>
        {children.length === 0 ? <p className="text-muted-foreground text-sm">{empty}</p> : <ul className="divide-y text-sm">{children}</ul>}
      </CardContent>
    </Card>
  )
}
