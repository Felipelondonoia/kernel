import { useSearchParams } from 'react-router'
import { FileInput, Library, LifeBuoy, Repeat } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { cn } from '@/lib/utils'
import { useAuth } from '@/features/auth/use-auth'
import { HomologationsTab } from './homologations-tab'
import { InboxTab } from './inbox-tab'
import { LibraryTab } from './library-tab'
import { RecoveriesTab } from './recoveries-tab'

type View = 'entregas' | 'recuperaciones' | 'homologaciones' | 'rubricas'

/** Evaluación: bandeja de entregas y pruebas, recuperaciones, homologaciones y biblioteca de rúbricas. */
export function EvaluationPage() {
  const { can, canAny } = useAuth()
  const [params, setParams] = useSearchParams()
  const manage = can('evaluation.manage')
  const tabs: { key: View; label: string; icon: typeof FileInput; show: boolean }[] = [
    { key: 'entregas', label: 'Entregas y pruebas', icon: FileInput, show: manage },
    { key: 'recuperaciones', label: 'Recuperaciones', icon: LifeBuoy, show: canAny(['evaluation.manage', 'evaluation.view']) },
    { key: 'homologaciones', label: 'Homologaciones', icon: Repeat, show: canAny(['evaluation.homologate', 'evaluation.view']) },
    { key: 'rubricas', label: 'Mis rúbricas', icon: Library, show: manage },
  ]
  const visible = tabs.filter((t) => t.show)
  const requested = params.get('vista') as View | null
  const view = visible.find((t) => t.key === requested)?.key ?? visible[0]?.key

  return (
    <div className="space-y-4">
      <PageHeader title="Evaluación" description={manage ? 'Entregas, pruebas en línea, recuperaciones y rúbricas de sus asignaturas.' : 'Recuperaciones de cortes cerrados y notas homologadas de estudiantes trasladados.'} />
      {visible.length > 1 && (
        <div role="tablist" aria-label="Secciones de evaluación" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
          {visible.map((t) => (
            <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams({ vista: t.key })}
              className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
              <t.icon className="size-4" /> {t.label}
            </button>
          ))}
        </div>
      )}
      {view === 'entregas' && <InboxTab />}
      {view === 'recuperaciones' && <RecoveriesTab />}
      {view === 'homologaciones' && <HomologationsTab />}
      {view === 'rubricas' && <LibraryTab />}
    </div>
  )
}
