import { Link } from 'react-router'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { useStudentCases } from './api'
import { CaseStatusBadge, TypeBadge } from './badges'
import { formatDate } from './labels'

/** Pestaña «Convivencia» de la ficha: casos en que participa el estudiante, según lo que el usuario puede ver. */
export function StudentCoexistenceTab({ studentId }: { studentId: number }) {
  const query = useStudentCases(studentId)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-32" />
  if (query.data.length === 0) return <Card><EmptyState title="Sin casos de convivencia" description="Aquí aparecen las situaciones en las que el estudiante ha estado involucrado." /></Card>

  return (
    <Card className="gap-0 py-0">
      <ul className="divide-y">
        {query.data.map((c) => {
          const role = c.students.find((s) => s.id === studentId)?.role
          return (
            <li key={c.id} className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
              <TypeBadge type={c.situation_type} />
              <div className="min-w-48 flex-1">
                <Link to={`/convivencia/${c.id}`} className="font-medium hover:underline">{c.title}</Link>
                <div className="text-muted-foreground text-xs">{c.code} · {formatDate(c.occurred_on)}{role && c.access !== 'family' ? ` · ${role.replace('_', ' ')}` : ''}</div>
              </div>
              <span className="text-muted-foreground text-xs">Ruta {c.steps_done}/{c.steps_total}</span>
              {c.overdue_steps > 0 && <Badge variant="destructive">{c.overdue_steps} vencido{c.overdue_steps > 1 ? 's' : ''}</Badge>}
              <CaseStatusBadge status={c.status} label={c.status_label} />
            </li>
          )
        })}
      </ul>
    </Card>
  )
}
