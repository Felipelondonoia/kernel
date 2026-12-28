import { useSearchParams } from 'react-router'
import { FileSpreadsheet, Landmark, LayoutDashboard, ReceiptText, Settings2 } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useFinanceOverview } from './api'
import { PaymentsTab } from './payments-tab'
import { PortfolioTab } from './portfolio-tab'
import { ReconciliationTab } from './reconciliation-tab'
import { SettingsTab } from './settings-tab'
import { StudentFinder } from './shared'
import { SummaryTab } from './summary-tab'

const TABS = [
  { key: 'resumen', label: 'Resumen', icon: LayoutDashboard },
  { key: 'cartera', label: 'Cartera', icon: FileSpreadsheet },
  { key: 'pagos', label: 'Pagos', icon: ReceiptText },
  { key: 'conciliacion', label: 'Conciliación', icon: Landmark, collect: true },
  { key: 'configuracion', label: 'Configuración', icon: Settings2 },
] as const

/** Tesorería: recaudo, cartera por edades, pagos, conciliación bancaria y tarifas. */
export function FinancePage() {
  const [params, setParams] = useSearchParams()
  const query = useFinanceOverview()
  const o = query.data
  const tabs = TABS.filter((t) => !('collect' in t) || o?.can.collect)
  const view = tabs.find((t) => t.key === params.get('vista'))?.key ?? 'resumen'

  return (
    <div className="space-y-4">
      <PageHeader title="Finanzas y cartera" description="Cuotas, pagos, cartera y paz y salvo. Valores en pesos colombianos." />
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div role="tablist" aria-label="Secciones de finanzas" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
          {tabs.map((t) => (
            <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams({ vista: t.key })}
              className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
              <t.icon className="size-4" /> {t.label}
            </button>
          ))}
        </div>
        <StudentFinder />
      </div>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!o && !query.isError && <Skeleton className="h-64 w-full" />}
      {o && view === 'resumen' && <SummaryTab o={o} onGo={(v) => setParams({ vista: v })} />}
      {o && view === 'cartera' && <PortfolioTab o={o} />}
      {o && view === 'pagos' && <PaymentsTab o={o} />}
      {o && view === 'conciliacion' && <ReconciliationTab />}
      {o && view === 'configuracion' && <SettingsTab />}
    </div>
  )
}
