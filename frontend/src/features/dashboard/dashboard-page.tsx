import { useState } from 'react'
import { RefreshCw } from 'lucide-react'
import { useAuth } from '@/features/auth/use-auth'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { formatDateTime } from '@/lib/utils'
import { useDashboardSummary } from './api'
import { WidgetRenderer } from './widgets'

const iso = (d: Date) => d.toISOString().slice(0, 10)

/** Últimos 14 días, igual que el valor por defecto del backend. */
function defaultRange() {
  const today = new Date()
  return { from: iso(new Date(today.getTime() - 13 * 86_400_000)), to: iso(today) }
}

export function DashboardPage() {
  const { user } = useAuth()
  const [range, setRange] = useState(defaultRange)
  const query = useDashboardSummary(range)
  const widgets = query.data?.widgets ?? []
  // Fila superior: tarjetas compactas (KPI y resúmenes). Debajo: gráficos, la serie temporal primero y más ancha.
  const compact = widgets.filter((w) => w.type === 'kpi' || w.type === 'list')
  const charts = widgets.filter((w) => w.type === 'series' || w.type === 'distribution').sort((a) => (a.type === 'series' ? -1 : 1))

  return (
    <div className="space-y-6">
      <PageHeader
        title={`Hola, ${user?.name.split(' ')[0] ?? ''}`}
        description={query.data ? `Indicadores actualizados ${formatDateTime(query.data.generated_at)}` : 'Resumen según su rol'}
        actions={
          <div className="flex flex-wrap items-end gap-2">
            <div className="grid gap-1">
              <Label htmlFor="from" className="text-xs">
                Desde
              </Label>
              <Input id="from" type="date" value={range.from} max={range.to} onChange={(e) => e.target.value && setRange((r) => ({ ...r, from: e.target.value }))} className="w-40" />
            </div>
            <div className="grid gap-1">
              <Label htmlFor="to" className="text-xs">
                Hasta
              </Label>
              <Input id="to" type="date" value={range.to} min={range.from} onChange={(e) => e.target.value && setRange((r) => ({ ...r, to: e.target.value }))} className="w-40" />
            </div>
            <Button variant="outline" size="icon" onClick={() => query.refetch()} aria-label="Actualizar indicadores" disabled={query.isFetching}>
              <RefreshCw className={query.isFetching ? 'animate-spin' : ''} />
            </Button>
          </div>
        }
      />

      {query.isLoading ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {Array.from({ length: 4 }).map((_, i) => (
            <Skeleton key={i} className="h-28 rounded-xl" />
          ))}
          <Skeleton className="h-72 rounded-xl sm:col-span-2 lg:col-span-4" />
        </div>
      ) : query.isError ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : widgets.length === 0 ? (
        <EmptyState title="No hay indicadores disponibles para su rol" description="Los indicadores se habilitan a medida que se implementan los módulos." />
      ) : (
        <>
          {compact.length > 0 && (
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              {compact.map((w) => (
                <WidgetRenderer key={w.key} widget={w} />
              ))}
            </div>
          )}
          <div className="grid gap-4 lg:grid-cols-3">
            {charts.map((w) => (
              <WidgetRenderer key={w.key} widget={w} />
            ))}
          </div>
        </>
      )}
    </div>
  )
}
