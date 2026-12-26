import { useSearchParams } from 'react-router'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useDocumentOptions } from './api'
import { CertificatesTab } from './certificates-tab'
import { RegistryTab } from './registry-tab'
import { ReportCardsTab } from './report-cards-tab'

type Tab = 'boletines' | 'certificados' | 'registro'

export function DocumentsPage() {
  const [params, setParams] = useSearchParams()
  const options = useDocumentOptions()
  const o = options.data
  if (options.isError) return <ErrorState error={options.error} onRetry={() => options.refetch()} />
  if (!o) return <Skeleton className="h-64" />

  const tabs: [Tab, string, boolean][] = [
    ['boletines', 'Boletines', true],
    ['certificados', 'Certificados', o.permissions.issue],
    ['registro', 'Registro', o.permissions.view],
  ]
  const visible = tabs.filter((t) => t[2])
  const tab = (visible.find((t) => t[0] === params.get('tab'))?.[0] ?? 'boletines') as Tab
  const set = (patch: Record<string, string | undefined>) => {
    const next = new URLSearchParams(params)
    for (const [k, v] of Object.entries(patch)) {
      if (v) next.set(k, v)
      else next.delete(k)
    }
    setParams(next, { replace: true })
  }
  // Por defecto: el único grupo del director y el último corte cerrado.
  const groupId = Number(params.get('grupo')) || (o.groups.length === 1 ? o.groups[0].id : undefined)
  const lastClosed = [...o.assessment_periods].reverse().find((p) => p.closed)
  const periodId = Number(params.get('corte')) || lastClosed?.id || o.assessment_periods[0]?.id

  return (
    <div className="space-y-6">
      <PageHeader title="Documentos y certificados" description="Boletines por periodo, constancias y certificados con código QR verificable." />
      {visible.length > 1 && (
        <div role="tablist" aria-label="Secciones" className="bg-muted inline-flex gap-1 rounded-lg p-1">
          {visible.map(([key, label]) => (
            <button key={key} role="tab" aria-selected={tab === key} onClick={() => set({ tab: key === 'boletines' ? undefined : key })}
              className={cn('rounded-md px-3 py-1.5 text-sm', tab === key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>{label}</button>
          ))}
        </div>
      )}
      {tab === 'boletines' && <ReportCardsTab options={o} groupId={groupId} periodId={periodId} onChange={set} />}
      {tab === 'certificados' && <CertificatesTab options={o} />}
      {tab === 'registro' && <RegistryTab options={o} />}
    </div>
  )
}
