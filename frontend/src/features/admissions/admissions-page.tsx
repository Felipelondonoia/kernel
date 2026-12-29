import { useSearchParams } from 'react-router'
import { LayoutDashboard, RefreshCcw, Settings2, UserPlus, Mail } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useAdmissionsOverview } from './api'
import { ApplicantsTab } from './applicants-tab'
import { InvitationsTab } from './invitations-tab'
import { RenewalsTab } from './renewals-tab'
import { SettingsTab } from './settings-tab'
import { SummaryTab } from './summary-tab'

const TABS = [
  { key: 'resumen', label: 'Resumen', icon: LayoutDashboard },
  { key: 'renovaciones', label: 'Renovaciones', icon: RefreshCcw },
  { key: 'invitaciones', label: 'Invitaciones', icon: Mail },
  { key: 'aspirantes', label: 'Aspirantes', icon: UserPlus },
  { key: 'configuracion', label: 'Configuración', icon: Settings2 },
] as const

/** Admisiones y matrícula del año siguiente: cupos, renovación de antiguos, aspirantes nuevos y configuración. */
export function AdmissionsPage() {
  const [params, setParams] = useSearchParams()
  const view = TABS.find((t) => t.key === params.get('vista'))?.key ?? 'resumen'
  const query = useAdmissionsOverview()
  const o = query.data

  return (
    <div className="space-y-4">
      <PageHeader title="Admisiones y matrícula" description={o?.setup.target ? `Matrícula del ${o.setup.target.name.toLowerCase()}: renovación de antiguos y pre-inscripción de aspirantes nuevos.` : 'Renovación de antiguos y pre-inscripción de aspirantes nuevos.'} />
      <div role="tablist" aria-label="Secciones de matrícula" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
        {TABS.map((t) => (
          <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams({ vista: t.key })}
            className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
            <t.icon className="size-4" /> {t.label}
          </button>
        ))}
      </div>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!o && !query.isError && <Skeleton className="h-64 w-full" />}
      {o && view === 'resumen' && <SummaryTab o={o} onGo={(v) => setParams({ vista: v })} />}
      {o && view === 'renovaciones' && <RenewalsTab o={o} />}
      {o && view === 'invitaciones' && <InvitationsTab o={o} />}
      {o && view === 'aspirantes' && <ApplicantsTab o={o} />}
      {o && view === 'configuracion' && <SettingsTab o={o} />}
    </div>
  )
}
