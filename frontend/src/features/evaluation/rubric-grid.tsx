import { cn } from '@/lib/utils'
import { formatScore } from '@/features/grades/grade-logic'
import type { Rubric } from './types'

/**
 * Rúbrica como tabla criterios × niveles. Con onPick, cada celda es un botón: un toque elige el nivel del criterio.
 */
export function RubricGrid({ rubric, selected, onPick, decimals = 1 }: {
  rubric: Pick<Rubric, 'levels' | 'criteria'>
  selected?: Record<string, number | undefined>
  onPick?: (criterionId: number, level: number) => void
  decimals?: number
}) {
  return (
    <div className="overflow-x-auto rounded-lg border">
      <table className="w-full min-w-[40rem] border-collapse text-sm">
        <thead className="bg-muted/60">
          <tr>
            <th scope="col" className="w-48 border-b px-3 py-2 text-left font-medium">Criterio</th>
            {rubric.levels.map((l) => (
              <th key={l.name} scope="col" className="border-b border-l px-3 py-2 text-left font-medium">
                {l.name} <span className="text-muted-foreground font-normal tabular-nums">· {formatScore(l.score, decimals)}</span>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rubric.criteria.map((c) => (
            <tr key={c.id} className="align-top">
              <th scope="row" className="border-b px-3 py-2 text-left font-medium">
                {c.title}
                <div className="text-muted-foreground text-xs font-normal">Peso {formatScore(c.weight, 0)}</div>
              </th>
              {rubric.levels.map((l, i) => {
                const active = selected?.[c.id] === i
                const text = c.descriptors[i] || '—'
                return (
                  <td key={l.name} className="border-b border-l p-0">
                    {onPick ? (
                      <button
                        type="button"
                        aria-pressed={active}
                        aria-label={`${c.title}: ${l.name}`}
                        onClick={() => onPick(c.id, i)}
                        className={cn('h-full min-h-16 w-full px-3 py-2 text-left text-xs leading-snug transition-colors', active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted')}
                      >
                        {text}
                      </button>
                    ) : (
                      <div className={cn('px-3 py-2 text-xs leading-snug', active && 'bg-primary/10 font-medium')}>{text}</div>
                    )}
                  </td>
                )
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
