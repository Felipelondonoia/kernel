import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { BarChart3, ClipboardList, FileBarChart, Settings2, Siren } from 'lucide-react'
import { Choice } from '@/components/common/choice'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { AlertsTab } from './alerts-tab'
import { useAnalyticsOptions } from './api'
import { CommissionTab } from './commission-tab'
import { DaneTab } from './dane-tab'
import { DashboardTab } from './dashboard-tab'
import { withParam } from './logic'
import { RulesDialog } from './rules-dialog'
import type { Filters } from './types'

type View = 'tablero' | 'alertas' | 'comision' | 'dane'

const ALL = '__all'

/** Analítica y alerta temprana: tablero, semáforo de riesgo, consolidado de comisión y reporte DANE. */
export function AnalyticsPage() {
  const [params, setParams] = useSearchParams()
  const year = params.get('anio') ? Number(params.get('anio')) : undefined
  const options = useAnalyticsOptions(year)
  const [rulesOpen, setRulesOpen] = useState(false)

  if (options.isError) return <ErrorState error={options.error} onRetry={() => options.refetch()} />
  if (!options.data) return <Skeleton className="h-96 w-full" />
  const o = options.data
  const tabs: { key: View; label: string; icon: typeof BarChart3; show: boolean }[] = [
    { key: 'tablero', label: 'Tablero', icon: BarChart3, show: o.can.dashboard },
    { key: 'alertas', label: 'Alertas', icon: Siren, show: o.can.alerts },
    { key: 'comision', label: 'Comisión de evaluación', icon: ClipboardList, show: o.can.commission },
    { key: 'dane', label: 'Reporte DANE', icon: FileBarChart, show: o.can.dane },
  ]
  const visible = tabs.filter((t) => t.show)
  const view = visible.find((t) => t.key === params.get('vista'))?.key ?? visible[0]?.key

  const corte = params.get('corte') ? Number(params.get('corte')) : o.assessment_period_id ?? undefined
  const level = params.get('nivel') ? Number(params.get('nivel')) : undefined
  const groups = o.groups.filter((g) => !level || g.level_id === level)
  const groupParam = params.get('grupo') ? Number(params.get('grupo')) : undefined
  const group = groups.some((g) => g.id === groupParam) ? groupParam : undefined
  const shownGroup = view === 'comision' ? group ?? groups[0]?.id : group
  const filters: Filters = { academic_period_id: o.academic_period_id, assessment_period_id: corte, level_id: level, group_id: group }
  const set = (k: string, v: string | number | undefined) => setParams((p) => withParam(p, k, v), { replace: true })
  const alertsHref = (risk: string) => `?${withParam(withParam(params, 'vista', 'alertas'), 'riesgo', risk).toString()}`

  return (
    <div className="space-y-4">
      <PageHeader title="Analítica" description={o.scope.all ? 'Rendimiento, asistencia y convivencia del colegio, con alerta temprana por estudiante.' : 'Sus asignaturas y los grupos que dirige, con alerta temprana por estudiante.'}
        actions={(o.can.configure || o.can.alerts) && <Button variant="outline" size="sm" onClick={() => setRulesOpen(true)}><Settings2 /> Reglas del semáforo</Button>} />

      <div className="flex flex-wrap items-end gap-3" role="group" aria-label="Filtros">
        {o.academic_periods.length > 1 && (
          <Field label="Año lectivo" id="f-year">
            <Choice id="f-year" value={String(o.academic_period_id)} onChange={(v) => setParams(new URLSearchParams({ ...(params.get('vista') ? { vista: params.get('vista')! } : {}), anio: v }), { replace: true })}
              options={o.academic_periods.map((p) => ({ value: String(p.id), label: p.name }))} className="w-44" />
          </Field>
        )}
        {view !== 'comision' && view !== 'dane' && (
          <Field label="Corte" id="f-corte">
            <Choice id="f-corte" value={String(corte ?? '')} onChange={(v) => set('corte', v)}
              options={o.assessment_periods.map((c) => ({ value: String(c.id), label: `${c.name}${c.status !== 'closed' ? ' (abierto)' : ''}` }))} className="w-52" />
          </Field>
        )}
        {view !== 'dane' && o.levels.length > 1 && (
          <Field label="Grado" id="f-level">
            <Choice id="f-level" value={level ? String(level) : ALL} onChange={(v) => setParams((p) => withParam(withParam(p, 'nivel', v === ALL ? '' : v), 'grupo', ''), { replace: true })}
              options={[{ value: ALL, label: 'Todos' }, ...o.levels.map((l) => ({ value: String(l.id), label: l.name }))]} className="w-40" />
          </Field>
        )}
        {view !== 'dane' && (
          <Field label="Grupo" id="f-group">
            <Choice id="f-group" value={shownGroup ? String(shownGroup) : ALL} onChange={(v) => set('grupo', v === ALL ? '' : v)}
              options={[...(view === 'comision' ? [] : [{ value: ALL, label: 'Todos' }]), ...groups.map((g) => ({ value: String(g.id), label: `${g.code}${g.homeroom ? ' · director' : ''}` }))]}
              placeholder="Elija un grupo" className="w-40" />
          </Field>
        )}
      </div>

      {visible.length > 1 && (
        <div role="tablist" aria-label="Secciones de analítica" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
          {visible.map((t) => (
            <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams((p) => withParam(withParam(p, 'vista', t.key), 'riesgo', ''), { replace: true })}
              className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
              <t.icon className="size-4" /> {t.label}
            </button>
          ))}
        </div>
      )}

      {view === 'tablero' && <DashboardTab filters={filters} alertsHref={alertsHref} />}
      {view === 'alertas' && <AlertsTab filters={filters} actions={o.followup_actions} />}
      {view === 'comision' && <CommissionTab options={{ ...o, groups }} groupId={shownGroup} />}
      {view === 'dane' && <DaneTab academicPeriodId={o.academic_period_id} />}
      <RulesDialog open={rulesOpen} onClose={() => setRulesOpen(false)} canEdit={o.can.configure} />
    </div>
  )
}

function Field({ label, id, children }: { label: string; id: string; children: React.ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id} className="text-muted-foreground text-xs">{label}</Label>
      {children}
    </div>
  )
}
