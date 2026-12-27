import { Link, useParams, useSearchParams } from 'react-router'
import { ArrowLeft, ClipboardCheck, FileInput, ListChecks, Lock } from 'lucide-react'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { CATEGORY_LABELS, formatWeight } from '@/features/grades/grade-logic'
import { useActivity } from './api'
import { formatDate } from './logic'
import { QuizTab } from './quiz-tab'
import { RubricTab } from './rubric-tab'
import { SubmissionsTab } from './submissions-tab'

type View = 'rubrica' | 'entregas' | 'prueba'

/** Una actividad de la planilla con sus herramientas: rúbrica, entregas de los estudiantes y prueba en línea. */
export function ActivityPage() {
  const offeringId = Number(useParams().id)
  const assessmentId = Number(useParams().assessmentId)
  const [params, setParams] = useSearchParams()
  const query = useActivity(assessmentId)
  const data = query.data
  useBreadcrumbLabel(`/calificaciones/${offeringId}`, data ? `${data.offering.subject.name} · ${data.offering.group?.code ?? ''}` : undefined)
  useBreadcrumbLabel(`/calificaciones/${offeringId}/actividad/${assessmentId}`, data?.assessment.title)

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!data) return <Skeleton className="h-96 w-full" />
  const a = data.assessment
  const tabs: { key: View; label: string; icon: typeof ListChecks; show: boolean }[] = [
    { key: 'entregas', label: 'Entregas', icon: FileInput, show: a.accepts_submissions },
    { key: 'prueba', label: 'Prueba en línea', icon: ClipboardCheck, show: !a.accepts_submissions },
    { key: 'rubrica', label: 'Rúbrica', icon: ListChecks, show: true },
  ]
  const fallback: View = a.accepts_submissions ? 'entregas' : a.quiz ? 'prueba' : 'rubrica'
  const requested = params.get('vista') as View | null
  const view: View = requested && tabs.find((t) => t.key === requested)?.show ? requested : fallback
  const corte = data.assessment_period

  return (
    <div className="space-y-4">
      <Link to={`/calificaciones/${offeringId}?corte=${corte.id}`} className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-sm">
        <ArrowLeft className="size-4" /> Planilla
      </Link>
      <div className="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">{a.title}</h1>
          <p className="text-muted-foreground text-sm">
            {data.offering.subject.name} · {data.offering.group?.code} · {corte.name} · {formatWeight(a.weight)}
            {a.category && ` · ${CATEGORY_LABELS[a.category]}`}{a.due_date && ` · entrega ${formatDate(a.due_date)}`}
          </p>
          {a.description && <p className="mt-1 max-w-3xl text-sm">{a.description}</p>}
        </div>
        {data.closed ? <Badge variant="secondary"><Lock /> Corte cerrado · solo lectura</Badge> : !data.can_manage && <Badge variant="outline">Solo lectura</Badge>}
      </div>

      <div role="tablist" aria-label="Herramientas de la actividad" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
        {tabs.filter((t) => t.show).map((t) => (
          <button key={t.key} role="tab" aria-selected={view === t.key} onClick={() => setParams({ vista: t.key }, { replace: true })}
            className={cn('flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm', view === t.key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
            <t.icon className="size-4" /> {t.label}
          </button>
        ))}
      </div>

      {view === 'rubrica' && <RubricTab assessmentId={assessmentId} scale={data.scale} canManage={data.can_manage && !data.closed} />}
      {view === 'entregas' && <SubmissionsTab assessmentId={assessmentId} scale={data.scale} canManage={data.can_manage} closed={data.closed} />}
      {view === 'prueba' && <QuizTab assessmentId={assessmentId} scale={data.scale} canManage={data.can_manage} closed={data.closed} />}
    </div>
  )
}
