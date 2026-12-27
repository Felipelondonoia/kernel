import { Link } from 'react-router'
import { ClipboardCheck, FileInput } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { formatScore, formatWeight } from '@/features/grades/grade-logic'
import { useMyActivities } from './api'
import { STUDENT_STATUS, formatDate } from './logic'
import type { StudentActivity } from './types'

/** Lista de entregas y pruebas en línea del estudiante: primero lo pendiente. */
export function MyActivitiesPage() {
  const query = useMyActivities()
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  const { activities, counts } = query.data
  const todo = activities.filter((a) => ['available', 'in_progress', 'pending', 'overdue'].includes(a.status))
  const rest = activities.filter((a) => !todo.includes(a))
  return (
    <div className="space-y-5">
      <PageHeader title="Mis actividades" description={counts.todo ? `Tiene ${counts.todo} actividad(es) por hacer.` : 'Está al día con sus actividades en línea.'} />
      {activities.length === 0 && <Card><EmptyState title="No hay actividades en línea" description="Cuando sus docentes publiquen una prueba o pidan una entrega, aparecerá aquí." /></Card>}
      {todo.length > 0 && <Section title="Por hacer" items={todo} />}
      {rest.length > 0 && <Section title="Enviadas y cerradas" items={rest} />}
    </div>
  )
}

function Section({ title, items }: { title: string; items: StudentActivity[] }) {
  return (
    <section className="space-y-2" aria-label={title}>
      <h2 className="text-muted-foreground text-sm font-medium">{title}</h2>
      <div className="grid gap-3 md:grid-cols-2">
        {items.map((a) => (
          <Link key={a.id} to={`/mis-actividades/${a.id}`} className="group">
            <Card className="group-hover:border-primary/60 h-full transition-colors">
              <CardContent className="flex items-start gap-3">
                <div className="bg-muted flex size-10 shrink-0 items-center justify-center rounded-lg">
                  {a.kind === 'quiz' ? <ClipboardCheck className="size-5" aria-hidden /> : <FileInput className="size-5" aria-hidden />}
                </div>
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-medium">{a.title}</span>
                    <Badge className={cn('border-transparent', STUDENT_STATUS[a.status].className)}>{STUDENT_STATUS[a.status].label}</Badge>
                    {a.late && <Badge variant="outline">Tarde</Badge>}
                  </div>
                  <p className="text-muted-foreground text-sm">{a.subject} · {a.assessment_period} · {formatWeight(a.weight)}</p>
                  <p className="text-muted-foreground text-xs">
                    {a.kind === 'quiz' ? `Prueba en línea · ${a.questions} preguntas${a.time_limit_minutes ? ` · ${a.time_limit_minutes} min` : ''}${a.due ? ` · cierra ${formatDate(a.due, true)}` : ''}` : `Entrega${a.due ? ` hasta el ${formatDate(a.due)}` : ''}`}
                  </p>
                </div>
                {a.score !== null && <div className="text-right"><div className="text-lg font-semibold tabular-nums">{formatScore(a.score, 1)}</div><div className="text-muted-foreground text-xs">nota</div></div>}
              </CardContent>
            </Card>
          </Link>
        ))}
      </div>
    </section>
  )
}
