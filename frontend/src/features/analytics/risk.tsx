import { CircleCheck, OctagonAlert, TriangleAlert } from 'lucide-react'
import { cn } from '@/lib/utils'
import { RISK_LABEL } from './logic'
import type { Risk } from './types'

const ICON = { red: OctagonAlert, yellow: TriangleAlert, green: CircleCheck }
const TONE = {
  red: 'border-destructive/40 bg-destructive/10 text-destructive',
  yellow: 'border-warning/50 bg-warning/15 text-foreground',
  green: 'border-success/40 bg-success/10 text-foreground',
}
const ICON_TONE = { red: 'text-destructive', yellow: 'text-warning', green: 'text-success' }

/** Estado del semáforo: siempre ícono + texto, nunca solo color. */
export function RiskBadge({ risk, className }: { risk: Risk; className?: string }) {
  const Icon = ICON[risk]
  return (
    <span className={cn('inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap', TONE[risk], className)}>
      <Icon className={cn('size-3.5', ICON_TONE[risk])} aria-hidden /> {RISK_LABEL[risk]}
    </span>
  )
}

export function RiskIcon({ risk, className }: { risk: Risk; className?: string }) {
  const Icon = ICON[risk]
  return <Icon className={cn(ICON_TONE[risk], className)} aria-hidden />
}

/** Barra horizontal fina para un porcentaje dentro de una tabla (el número va al lado, en texto). */
export function Meter({ value, max = 100, label }: { value: number | null; max?: number; label: string }) {
  const w = value === null ? 0 : Math.max(0, Math.min(100, (value / max) * 100))
  return (
    <div className="bg-muted h-1.5 w-full min-w-16 overflow-hidden rounded-full" role="meter" aria-label={label} aria-valuenow={value ?? 0} aria-valuemin={0} aria-valuemax={max}>
      <div className="h-full rounded-full bg-[var(--chart-1)]" style={{ width: `${w}%` }} />
    </div>
  )
}
