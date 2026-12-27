import { useState } from 'react'
import { ClipboardCheck, Info } from 'lucide-react'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { formatDate } from '@/features/evaluation/logic'
import { useStudentAlert } from './api'
import { FollowupDialog } from './followup-dialog'
import { num, pct } from './logic'
import { RiskBadge, RiskIcon } from './risk'

/** Ficha del estudiante: semáforo del corte, sus causas y el historial de seguimiento. */
export function StudentAlertsTab({ studentId }: { studentId: number }) {
  const [corte, setCorte] = useState<number | undefined>()
  const query = useStudentAlert(studentId, corte)
  const [open, setOpen] = useState(false)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-64 w-full" />
  const d = query.data
  const a = d.alert

  return (
    <div className="space-y-4">
      <Card className="gap-3 py-5">
        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3 px-5">
          <div className="space-y-1">
            <CardTitle className="flex items-center gap-2 text-base">Semáforo {a && <RiskBadge risk={a.risk} />}</CardTitle>
            <CardDescription>{d.partial ? `${d.assessment_period?.name} sigue abierto: usa las notas registradas hasta hoy.` : d.assessment_period?.name}</CardDescription>
          </div>
          <div className="flex items-center gap-2">
            <Choice ariaLabel="Corte" value={String(d.assessment_period?.id ?? '')} onChange={(v) => setCorte(Number(v))} options={d.assessment_periods.map((c) => ({ value: String(c.id), label: c.name }))} className="w-44" />
            {d.can_followup && a && <Button size="sm" onClick={() => setOpen(true)}>Registrar seguimiento</Button>}
          </div>
        </CardHeader>
        <CardContent className="space-y-3 px-5">
          {!a ? (
            <p className="text-muted-foreground text-sm">El estudiante no tiene notas en este corte.</p>
          ) : (
            <>
              {a.reasons.length === 0 ? (
                <p className="flex items-center gap-2 text-sm"><RiskIcon risk="green" className="size-4" /> Sin alertas: aprueba todas las asignaturas y no hay fallas ni situaciones que superen los umbrales.</p>
              ) : (
                <ul className="space-y-1 text-sm">
                  {a.reasons.map((r) => <li key={r.code} className="flex gap-2"><RiskIcon risk={r.severity} className="mt-0.5 size-4 shrink-0" /> {r.text}</li>)}
                </ul>
              )}
              {a.actions.length > 0 && <p className="text-muted-foreground text-xs">Sugerido: {a.actions.map((x) => x.label).join(' · ')}</p>}
              <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                <Metric label="Promedio" value={num(a.metrics.average)} detail={a.metrics.previous_average !== null ? `corte anterior ${num(a.metrics.previous_average)}` : undefined} />
                <Metric label="Asignaturas en Bajo" value={`${a.metrics.failing} de ${a.metrics.subjects}`} />
                <Metric label="Fallas sin excusa" value={pct(a.metrics.absence_pct)} detail={a.metrics.classes ? `${a.metrics.absent} de ${a.metrics.classes} clases` : 'sin registros'} />
                <Metric label="Trabajos sin entregar" value={String(a.metrics.missing)} />
              </dl>
            </>
          )}
        </CardContent>
      </Card>

      <Card className="gap-3 py-5">
        <CardHeader className="px-5"><CardTitle className="text-base">Seguimiento</CardTitle></CardHeader>
        <CardContent className="px-5">
          {d.followups.length === 0 ? (
            <EmptyState title="Sin seguimientos registrados" />
          ) : (
            <ol className="space-y-3">
              {d.followups.map((f) => (
                <li key={f.id} className="rounded-lg border p-3 text-sm">
                  <div className="flex flex-wrap items-center gap-2">
                    <ClipboardCheck className="text-success size-4" aria-hidden />
                    <span className="font-medium">{f.action_label}</span>
                    <RiskBadge risk={f.level} />
                    <span className="text-muted-foreground text-xs">{formatDate(f.at, true)} · {f.by}{f.assessment_period && ` · ${f.assessment_period}`}</span>
                  </div>
                  {f.notes && <p className="mt-1.5 whitespace-pre-line">{f.notes}</p>}
                  {f.due_on && <p className="text-muted-foreground mt-1 text-xs">Revisar el {formatDate(f.due_on)}</p>}
                  {f.reasons.length > 0 && (
                    <details className="text-muted-foreground mt-1 text-xs">
                      <summary className="cursor-pointer"><Info className="mr-1 inline size-3" aria-hidden />Causas al momento del registro</summary>
                      <ul className="mt-1 list-disc pl-5">{f.reasons.map((r) => <li key={r}>{r}</li>)}</ul>
                    </details>
                  )}
                </li>
              ))}
            </ol>
          )}
        </CardContent>
      </Card>
      <FollowupDialog alert={open ? a : null} actions={d.actions} corteId={d.assessment_period?.id} onClose={() => setOpen(false)} />
    </div>
  )
}

function Metric({ label, value, detail }: { label: string; value: string; detail?: string }) {
  return (
    <div className="rounded-lg border p-2.5">
      <dt className="text-muted-foreground text-xs">{label}</dt>
      <dd className="font-semibold tabular-nums">{value}</dd>
      {detail && <dd className="text-muted-foreground text-xs">{detail}</dd>}
    </div>
  )
}
