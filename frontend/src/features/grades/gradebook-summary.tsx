import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import { useGradebookSummary } from './api'
import { OverrideTag } from '@/features/evaluation/override-tag'
import { formatScore, formatWeight, levelTone } from './grade-logic'

/** Notas por corte y definitiva (proyectada mientras falten cortes o notas). */
export function GradebookSummaryTable({ offeringId }: { offeringId: number }) {
  const query = useGradebookSummary(offeringId)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  const { assessment_periods: cortes, students, scale } = query.data
  const failing = students.filter((s) => s.final.passes === false).length

  return (
    <div className="space-y-2">
      <p className="text-muted-foreground text-sm">
        La definitiva pondera cada corte por su porcentaje. Mientras haya cortes sin completar se muestra como <em>proyección</em> con las notas disponibles.
        {failing > 0 && <span className="text-destructive"> {failing} estudiante(s) por debajo de {formatScore(scale.passing_score, scale.decimals)}.</span>}
      </p>
      <div className="overflow-auto rounded-lg border" style={{ maxHeight: 'calc(100vh - 16rem)' }}>
        <table className="w-full border-separate border-spacing-0 text-sm" aria-label="Notas definitivas">
          <thead className="bg-muted sticky top-0 z-10">
            <tr>
              <th className="bg-muted sticky left-0 min-w-64 border-r border-b px-3 py-2 text-left font-medium">Estudiante</th>
              {cortes.map((c) => (
                <th key={c.id} className="border-r border-b px-3 py-2 text-center font-medium">
                  {c.name}
                  <div className="text-muted-foreground text-xs font-normal">{formatWeight(c.weight)}</div>
                </th>
              ))}
              <th className="border-b px-3 py-2 text-left font-medium">Definitiva</th>
            </tr>
          </thead>
          <tbody>
            {students.map((s, i) => (
              <tr key={s.sse_id} data-student={s.student.code}>
                <th scope="row" className="bg-background sticky left-0 border-r border-b px-3 py-1.5 text-left font-normal">
                  <span className="text-muted-foreground mr-2 inline-block w-5 text-right text-xs tabular-nums">{i + 1}</span>
                  {s.student.name}
                </th>
                {s.periods.map((p) => (
                  <td key={p.assessment_period_id} className={cn('border-r border-b px-3 py-1.5 text-center tabular-nums', p.score !== null && p.score < scale.passing_score && 'text-destructive')}>
                    {formatScore(p.score, scale.decimals) || <span className="text-muted-foreground">—</span>}
                    {p.score !== null && !p.complete && <span className="text-muted-foreground ml-1 text-xs">*</span>}
                    <OverrideTag override={p.override} decimals={scale.decimals} className="ml-1" />
                  </td>
                ))}
                <td className="border-b px-3 py-1.5" data-testid="final-score">
                  <div className="flex items-center gap-2">
                    <span className={cn('w-8 text-right font-semibold tabular-nums', s.final.passes === false && 'text-destructive')}>{formatScore(s.final.score, scale.decimals) || '—'}</span>
                    {s.final.level && <Badge className={cn('border-transparent', levelTone(s.final.level))}>{s.final.level}</Badge>}
                    {s.final.score !== null && !s.final.complete && <span className="text-muted-foreground text-xs">proyección</span>}
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="text-muted-foreground text-xs">* Corte con notas pendientes.</p>
    </div>
  )
}
