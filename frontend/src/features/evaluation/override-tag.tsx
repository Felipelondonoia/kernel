import { cn } from '@/lib/utils'
import { formatScore } from '@/features/grades/grade-logic'
import type { PeriodOverride } from '@/features/grades/types'

/** Marca de una nota de corte que viene de una recuperación o de una homologación. */
export function OverrideTag({ override, decimals, className }: { override: PeriodOverride | null | undefined; decimals: number; className?: string }) {
  if (!override) return null
  const recovery = override.kind === 'recovery'
  const title = recovery
    ? `Recuperada: la nota original del corte era ${formatScore(override.original, decimals)}`
    : `Homologada${override.detail ? ` desde ${override.detail}` : ''}`
  return (
    <span title={title} aria-label={title}
      className={cn('rounded px-1 py-px text-[10px] font-semibold tracking-wide uppercase', recovery ? 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200' : 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200', className)}>
      {recovery ? 'Rec' : 'Hom'}
    </span>
  )
}
