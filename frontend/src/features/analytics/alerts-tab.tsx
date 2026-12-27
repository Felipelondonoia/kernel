import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { ClipboardCheck, Info, Search } from 'lucide-react'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { formatDate } from '@/features/evaluation/logic'
import { useAlerts } from './api'
import { FollowupDialog } from './followup-dialog'
import { num, withParam } from './logic'
import { RiskBadge, RiskIcon } from './risk'
import type { Filters, StudentAlert } from './types'

const FILTERS = [
  { key: '', label: 'Con alerta' },
  { key: 'red', label: 'Riesgo alto' },
  { key: 'yellow', label: 'En observación' },
  { key: 'pending', label: 'Sin seguimiento' },
] as const

/** Alertas tempranas: estudiantes en rojo o amarillo, con sus causas, la acción sugerida y el seguimiento. */
export function AlertsTab({ filters, actions }: { filters: Filters; actions: { value: string; label: string }[] }) {
  const [params, setParams] = useSearchParams()
  const risk = params.get('riesgo') ?? ''
  const [search, setSearch] = useState('')
  const query = useAlerts({ ...filters, risk: risk || undefined, search: search.trim() || undefined })
  const [target, setTarget] = useState<StudentAlert | null>(null)

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  const d = query.data
  const counts: Record<string, number> = { '': d.counts.red + d.counts.yellow, red: d.counts.red, yellow: d.counts.yellow, pending: d.counts.red + d.counts.yellow - d.counts.attended }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <div role="tablist" aria-label="Filtrar alertas" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
          {FILTERS.map((f) => (
            <button key={f.key} role="tab" aria-selected={risk === f.key} onClick={() => setParams((p) => withParam(p, 'riesgo', f.key), { replace: true })}
              className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', risk === f.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
              {(f.key === 'red' || f.key === 'yellow') && <RiskIcon risk={f.key} className="size-4" />}
              {f.label} <span className="tabular-nums">({counts[f.key]})</span>
            </button>
          ))}
        </div>
        <div className="relative w-full max-w-xs">
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar estudiante" placeholder="Buscar estudiante, código o grupo" value={search} onChange={(e) => setSearch(e.target.value)} className="pl-8" />
        </div>
      </div>
      {d.partial && (
        <p className="text-muted-foreground flex items-center gap-2 text-sm"><Info className="size-4" aria-hidden /> {d.assessment_period.name} sigue abierto: el semáforo usa las notas registradas hasta hoy.</p>
      )}

      {d.students.length === 0 ? (
        <Card><EmptyState title={risk === 'pending' ? 'Todas las alertas tienen seguimiento' : 'No hay estudiantes con alerta en este filtro'} /></Card>
      ) : (
        <ul className="space-y-2" aria-label="Estudiantes con alerta">
          {d.students.map((s) => (
            <li key={s.student_id}>
              <Card className="gap-0 py-0">
                <CardContent className="flex flex-col gap-3 p-4 md:flex-row md:items-start">
                  <div className="min-w-0 flex-1 space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                      <Link to={`/estudiantes/${s.student_id}?tab=alertas`} className="font-medium hover:underline">{s.student}</Link>
                      <span className="text-muted-foreground text-sm">{s.group} · {s.student_code}</span>
                      <RiskBadge risk={s.risk} />
                    </div>
                    <ul className="space-y-1 text-sm">
                      {s.reasons.map((r) => (
                        <li key={r.code} className="flex gap-2"><RiskIcon risk={r.severity} className="mt-0.5 size-4 shrink-0" /> <span>{r.text}</span></li>
                      ))}
                    </ul>
                    {s.actions.length > 0 && (
                      <p className="text-muted-foreground text-xs">Sugerido: {s.actions.map((a) => a.label).join(' · ')}</p>
                    )}
                  </div>
                  <div className="flex shrink-0 flex-col items-start gap-2 md:w-60 md:items-end md:text-right">
                    <div className="text-muted-foreground text-xs tabular-nums">Promedio {num(s.metrics.average)} · {s.metrics.failing} de {s.metrics.subjects} en Bajo</div>
                    {s.followups.last ? (
                      <div className="text-xs"><ClipboardCheck className="text-success mr-1 inline size-3.5" aria-hidden />{s.followups.last.action} · {formatDate(s.followups.last.date)}{s.followups.count > 1 && ` (+${s.followups.count - 1})`}</div>
                    ) : (
                      <div className="text-muted-foreground text-xs">Sin seguimiento</div>
                    )}
                    {d.can_followup && <Button size="sm" variant="outline" onClick={() => setTarget(s)}>Registrar seguimiento</Button>}
                  </div>
                </CardContent>
              </Card>
            </li>
          ))}
        </ul>
      )}
      <FollowupDialog alert={target} actions={actions} corteId={d.assessment_period.id} onClose={() => setTarget(null)} />
    </div>
  )
}
