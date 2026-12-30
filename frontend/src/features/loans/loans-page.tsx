import { useSearchParams } from 'react-router'
import { CalendarDays, CalendarPlus, ClipboardCheck, Package } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { AgendaTab } from './agenda-tab'
import { useLoanOptions } from './api'
import { BookTab } from './book-tab'
import { DeskTab } from './desk-tab'
import { InventoryTab } from './inventory-tab'

type View = 'reservar' | 'agenda' | 'prestamos' | 'inventario'

export function LoansPage() {
  const [params, setParams] = useSearchParams()
  const options = useLoanOptions()
  if (options.isError) return <ErrorState error={options.error} onRetry={() => options.refetch()} />
  const manage = options.data?.can.manage ?? false
  const tabs = [
    { key: 'reservar' as const, label: 'Reservar', icon: CalendarPlus },
    { key: 'agenda' as const, label: 'Agenda', icon: CalendarDays },
    ...(manage ? [{ key: 'prestamos' as const, label: 'Entregas y devoluciones', icon: ClipboardCheck }, { key: 'inventario' as const, label: 'Inventario', icon: Package }] : []),
  ]
  const asked = params.get('vista') as View | null
  const view: View = tabs.some((t) => t.key === asked) ? asked! : 'reservar'
  return (
    <div className="space-y-4">
      <PageHeader title="Reservas y préstamos" description="Salas de sistemas, laboratorios y auditorio; video beam, portátiles y demás equipos. Sin cruces con las clases ni con otras reservas." />
      <div role="tablist" aria-label="Secciones de reservas" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
        {tabs.map((t) => (
          <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams({ vista: t.key })}
            className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
            <t.icon className="size-4" /> {t.label}
          </button>
        ))}
      </div>
      {!options.data ? <Skeleton className="h-80 w-full" /> : (
        <div role="tabpanel">
          {view === 'reservar' && <BookTab options={options.data} />}
          {view === 'agenda' && <AgendaTab options={options.data} />}
          {view === 'prestamos' && <DeskTab options={options.data} />}
          {view === 'inventario' && <InventoryTab options={options.data} />}
        </div>
      )}
    </div>
  )
}
