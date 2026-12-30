import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { AlertTriangle, ArrowLeft, CheckCircle2, CircleDashed, Copy, FilePlus2, History, Loader2, Lock, Send, Undo2 } from 'lucide-react'
import { toast } from 'sonner'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { FormField } from '@/components/common/form-field'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { usePlan, usePlanActions } from './api'
import { CopyPlanDialog } from './copy-plan-dialog'
import { PlanActivities } from './plan-activities'
import { PlanForm } from './plan-form'
import { UnitResources } from '@/features/resources/unit-resources'
import { StatusBadge } from './status-badge'
import { CONTENT_FIELDS, shortRange } from './status'
import type { PlanDetail } from './types'

const dateTime = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' })

export function PlanPage() {
  const params = useParams()
  const offeringId = Number(params.offeringId)
  const periodId = Number(params.periodId)
  const query = usePlan(offeringId, periodId)
  const d = query.data
  useBreadcrumbLabel(`/planeacion/${offeringId}`, d ? `${d.offering.subject.name} · ${d.offering.group?.code ?? ''}` : undefined)
  useBreadcrumbLabel(`/planeacion/${offeringId}/${periodId}`, d?.assessment_period.name)

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!d) return <div className="space-y-4"><Skeleton className="h-10 w-72" /><Skeleton className="h-64 w-full" /></div>

  return (
    <div className="space-y-6">
      <div className="space-y-3">
        <Button variant="ghost" size="sm" className="-ml-2" asChild>
          <Link to={`/planeacion?corte=${d.assessment_period.id}`}><ArrowLeft /> Planeación</Link>
        </Button>
        <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h1 className="text-2xl font-semibold tracking-tight">{d.offering.subject.name} · {d.offering.group?.code}</h1>
            <p className="text-muted-foreground mt-1 text-sm">
              {d.offering.teacher?.name ?? 'Sin docente'} · {d.assessment_period.name}, {shortRange(d.assessment_period.starts_on, d.assessment_period.ends_on)}
            </p>
          </div>
          {d.plan && <StatusBadge status={d.plan.status} />}
        </div>
        <nav className="flex flex-wrap gap-2" aria-label="Cortes">
          {d.assessment_periods.map((c) => (
            <Button key={c.id} size="sm" variant={c.id === d.assessment_period.id ? 'default' : 'outline'} asChild>
              <Link to={`/planeacion/${d.offering.id}/${c.id}`} aria-current={c.id === d.assessment_period.id ? 'page' : undefined}>
                {c.name}{c.status === 'closed' && <Lock className="size-3 opacity-70" aria-label="cerrado" />}
              </Link>
            </Button>
          ))}
        </nav>
      </div>
      {d.plan ? <PlanBody detail={d} /> : <NoPlan detail={d} />}
    </div>
  )
}

function NoPlan({ detail }: { detail: PlanDetail }) {
  const { create } = usePlanActions(detail.offering.id, detail.assessment_period.id)
  const [copying, setCopying] = useState(false)
  if (!detail.can_edit) {
    return (
      <Card>
        <EmptyState title="Sin plan para este corte" description={detail.closed ? 'El corte está cerrado y no se registró planeación.' : 'El docente aún no ha creado la planeación de este corte.'} />
      </Card>
    )
  }
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Esta asignatura aún no tiene plan para el {detail.assessment_period.name}</CardTitle>
        <CardDescription>
          Puede empezar en blanco o copiar un plan suyo o de un colega de la misma asignatura: se copian el contenido, las unidades (con las fechas corridas a este corte) y, si quiere, las actividades.
          {detail.activities.length > 0 && ` La planilla ya tiene ${detail.activities.length} actividades; quedarán en el plan.`}
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-wrap gap-3">
        <Button
          disabled={create.isPending}
          onClick={async () => {
            try {
              await create.mutateAsync({})
              toast.success('Plan creado. Complete el contenido y guárdelo.')
            } catch (e) {
              toast.error(errorText(e))
            }
          }}
        >
          {create.isPending ? <Loader2 className="animate-spin" /> : <FilePlus2 />} Crear plan en blanco
        </Button>
        <Button variant="outline" onClick={() => setCopying(true)}><Copy /> Copiar un plan</Button>
      </CardContent>
      {copying && <CopyPlanDialog detail={detail} onClose={() => setCopying(false)} />}
    </Card>
  )
}

function PlanBody({ detail }: { detail: PlanDetail }) {
  const plan = detail.plan!
  const { submit, withdraw } = usePlanActions(detail.offering.id, detail.assessment_period.id)
  const [dirty, setDirty] = useState(false)
  const onDirty = useCallback((v: boolean) => setDirty(v), [])
  const editable = detail.can_edit && plan.status !== 'submitted'

  useEffect(() => {
    if (!dirty) return
    const warn = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])

  const run = async (fn: () => Promise<unknown>, ok: string) => {
    try {
      await fn()
      toast.success(ok)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <div className="space-y-6">
      <StatusBanner detail={detail} />

      {detail.can_edit && (plan.status === 'draft' || plan.status === 'returned') && (
        <Card className={cn(detail.missing.length === 0 && 'border-success/40')}>
          <CardContent className="flex flex-col gap-3 py-4 md:flex-row md:items-center md:justify-between">
            {detail.missing.length > 0 ? (
              <div>
                <p className="text-sm font-medium">Para enviar el plan a coordinación falta:</p>
                <ul className="text-muted-foreground mt-1 grid gap-1 text-sm" aria-label="Pendientes del plan">
                  {detail.missing.map((m) => <li key={m} className="flex items-center gap-2"><CircleDashed className="size-3.5 shrink-0" />{m}</li>)}
                </ul>
              </div>
            ) : (
              <p className="flex items-center gap-2 text-sm font-medium"><CheckCircle2 className="text-success size-4" /> El plan está completo y listo para enviar.</p>
            )}
            <Button
              className="shrink-0"
              disabled={detail.missing.length > 0 || dirty || submit.isPending}
              title={dirty ? 'Guarde los cambios antes de enviar.' : undefined}
              onClick={() => run(() => submit.mutateAsync(plan.id), 'Plan enviado a coordinación.')}
            >
              {submit.isPending ? <Loader2 className="animate-spin" /> : <Send />} Enviar a revisión
            </Button>
          </CardContent>
        </Card>
      )}

      {detail.can_edit && plan.status === 'submitted' && (
        <div className="flex justify-end">
          <Button variant="outline" disabled={withdraw.isPending} onClick={() => run(() => withdraw.mutateAsync(plan.id), 'Plan retirado de revisión. Puede seguir editándolo.')}>
            <Undo2 /> Retirar de revisión
          </Button>
        </div>
      )}

      {detail.can_review && <ReviewCard detail={detail} />}

      {editable ? <PlanForm detail={detail} onDirtyChange={onDirty} /> : <PlanReadOnly detail={detail} />}

      <UnitResources detail={detail} />
      <PlanActivities detail={detail} editable={detail.can_edit} />

      <Card>
        <CardHeader><CardTitle className="flex items-center gap-2 text-base"><History className="size-4" /> Historial</CardTitle></CardHeader>
        <CardContent>
          <ol className="space-y-3 border-l pl-4" aria-label="Historial del plan">
            {[...plan.events].reverse().map((e, i) => (
              <li key={i} className="relative text-sm">
                <span className="bg-primary absolute top-1.5 -left-[1.3rem] size-2 rounded-full" />
                <span className="font-medium">{e.label}</span> · {e.user ?? 'Sistema'}
                <span className="text-muted-foreground"> · {dateTime.format(new Date(e.at))}</span>
                {e.comment && <p className="text-muted-foreground mt-0.5 whitespace-pre-line">{e.comment}</p>}
              </li>
            ))}
          </ol>
        </CardContent>
      </Card>
    </div>
  )
}

function StatusBanner({ detail }: { detail: PlanDetail }) {
  const p = detail.plan!
  if (detail.closed) {
    return <Banner tone="muted" icon={<Lock className="size-4" />}>El corte está cerrado: el plan queda como registro y no se puede modificar.</Banner>
  }
  if (p.status === 'returned') {
    return (
      <Banner tone="warning" icon={<AlertTriangle className="size-4" />}>
        <strong>Coordinación devolvió el plan</strong>{p.reviewer && ` (${p.reviewer}, ${dateTime.format(new Date(p.reviewed_at!))})`}:
        <span className="mt-1 block whitespace-pre-line">{p.review_comment}</span>
        {detail.can_edit && <span className="mt-1 block text-xs">Haga los ajustes, guarde y envíelo de nuevo.</span>}
      </Banner>
    )
  }
  if (p.status === 'submitted') {
    return (
      <Banner tone="info" icon={<Send className="size-4" />}>
        Enviado a revisión el {dateTime.format(new Date(p.submitted_at!))}
        {detail.can_edit && <span className="mt-1 block text-xs">Mientras esté en revisión el contenido no se edita; las actividades sí se pueden ajustar. Si necesita cambiarlo, retírelo de revisión.</span>}
      </Banner>
    )
  }
  if (p.status === 'approved') {
    return (
      <Banner tone="success" icon={<CheckCircle2 className="size-4" />}>
        Aprobado{p.reviewer && ` por ${p.reviewer}`}{p.reviewed_at && ` el ${dateTime.format(new Date(p.reviewed_at))}`}.
        {p.review_comment && <span className="mt-1 block whitespace-pre-line">{p.review_comment}</span>}
        {detail.can_edit && <span className="mt-1 block text-xs">Si modifica el contenido, el plan vuelve a borrador y debe enviarse de nuevo.</span>}
      </Banner>
    )
  }
  return null
}

function Banner({ tone, icon, children }: { tone: 'warning' | 'info' | 'success' | 'muted'; icon: React.ReactNode; children: React.ReactNode }) {
  const cls = {
    warning: 'border-amber-500/40 bg-amber-500/10 text-amber-900 dark:text-amber-200',
    info: 'border-primary/30 bg-primary/5',
    success: 'border-success/40 bg-success/10',
    muted: 'bg-muted',
  }[tone]
  return <div role="status" className={cn('flex gap-3 rounded-xl border p-4 text-sm', cls)}><span className="mt-0.5 shrink-0">{icon}</span><div>{children}</div></div>
}

function PlanReadOnly({ detail }: { detail: PlanDetail }) {
  const p = detail.plan!
  return (
    <>
      <Card>
        <CardHeader><CardTitle className="text-base">Referentes y evaluación</CardTitle></CardHeader>
        <CardContent className="grid gap-5 lg:grid-cols-2">
          {CONTENT_FIELDS.map((f) => (
            <div key={f.key}>
              <h3 className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{f.label}</h3>
              <p className="mt-1 text-sm whitespace-pre-line">{p[f.key] || <span className="text-muted-foreground italic">Sin diligenciar</span>}</p>
            </div>
          ))}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle className="text-base">Unidades y temas</CardTitle></CardHeader>
        <CardContent>
          {p.units.length === 0 ? <p className="text-muted-foreground text-sm">Sin unidades.</p> : (
            <ol className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
              {p.units.map((u, i) => (
                <li key={u.id} className="rounded-lg border p-3">
                  <div className="text-muted-foreground text-xs">Unidad {i + 1} · {shortRange(u.starts_on, u.ends_on)}</div>
                  <div className="font-medium">{u.title}</div>
                  {u.topics && <p className="text-muted-foreground mt-1 text-sm whitespace-pre-line">{u.topics}</p>}
                </li>
              ))}
            </ol>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle className="text-base">Niveles de desempeño</CardTitle></CardHeader>
        <CardContent className="grid gap-3 md:grid-cols-2">
          {detail.levels.map((l) => (
            <div key={l.name} className="rounded-lg border p-3">
              <div className="text-sm font-medium">{l.name} <span className="text-muted-foreground font-normal">({l.min_score.toFixed(1)} – {l.max_score.toFixed(1)})</span></div>
              <p className="mt-1 text-sm">{p.performance_levels[l.name] || <span className="text-muted-foreground italic">Sin descripción</span>}</p>
            </div>
          ))}
        </CardContent>
      </Card>
    </>
  )
}

function ReviewCard({ detail }: { detail: PlanDetail }) {
  const { review } = usePlanActions(detail.offering.id, detail.assessment_period.id)
  const [comment, setComment] = useState('')
  const [error, setError] = useState<string | null>(null)
  const act = async (approve: boolean) => {
    if (!approve && comment.trim().length < 10) {
      setError('Para devolver el plan escriba una observación de al menos 10 caracteres.')
      return
    }
    setError(null)
    try {
      await review.mutateAsync({ id: detail.plan!.id, approve, comment: comment.trim() || undefined })
      toast.success(approve ? 'Plan aprobado.' : 'Plan devuelto al docente.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card className="border-primary/40">
      <CardHeader>
        <CardTitle className="text-base">Revisión de coordinación</CardTitle>
        <CardDescription>
          {detail.missing.length === 0 ? 'El plan cumple los requisitos mínimos.' : `Atención: falta ${detail.missing.join('; ')}.`} El docente recibe un aviso con su decisión.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        <FormField id="review-comment" label="Observación (obligatoria para devolver)" error={error ?? undefined}>
          <Textarea id="review-comment" rows={3} value={comment} onChange={(e) => {
            setComment(e.target.value)
            setError(null)
          }} aria-invalid={!!error} />
        </FormField>
        <div className="flex flex-wrap justify-end gap-2">
          <Button variant="outline" disabled={review.isPending} onClick={() => act(false)}><Undo2 /> Devolver con observaciones</Button>
          <Button disabled={review.isPending} onClick={() => act(true)}>{review.isPending ? <Loader2 className="animate-spin" /> : <CheckCircle2 />} Aprobar</Button>
        </div>
      </CardContent>
    </Card>
  )
}
