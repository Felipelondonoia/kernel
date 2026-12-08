import { cn, formatHours as fmt } from '@/lib/utils'

/** Carga semanal del docente frente a su máximo. Ámbar desde 90 %, rojo si lo supera. */
export function LoadBar({ hours, max, className }: { hours: number; max: number | null; className?: string }) {
  const pct = max ? Math.min(100, (hours / max) * 100) : 0
  const tone = !max ? 'bg-muted-foreground/40' : hours > max ? 'bg-destructive' : pct >= 90 ? 'bg-warning' : 'bg-success'
  return (
    <div className={cn('grid gap-1', className)}>
      <div className="flex justify-between text-xs tabular-nums">
        <span className="font-medium">{fmt(hours)} h</span>
        <span className="text-muted-foreground">{max ? `de ${fmt(max)} h` : 'sin máximo'}</span>
      </div>
      <div className="bg-muted h-1.5 overflow-hidden rounded-full" role="meter" aria-valuemin={0} aria-valuemax={max ?? undefined} aria-valuenow={hours} aria-label="Carga semanal">
        <div className={cn('h-full rounded-full transition-all', tone)} style={{ width: `${max ? pct : 100}%` }} />
      </div>
    </div>
  )
}
