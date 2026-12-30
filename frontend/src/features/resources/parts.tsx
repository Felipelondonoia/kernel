import { Star } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { cn } from '@/lib/utils'
import { FORMAT } from './logic'
import type { ResourceFormat, ResourceRow } from './types'

export function FormatIcon({ format, className }: { format: ResourceFormat; className?: string }) {
  const Icon = FORMAT[format].icon
  return <Icon className={cn('size-4', className)} aria-hidden />
}

/** Promedio en estrellas (solo lectura). */
export function Stars({ value, count, size = 'sm' }: { value: number; count?: number; size?: 'sm' | 'md' }) {
  const label = count === 0 ? 'Sin calificaciones' : `${value.toFixed(1).replace('.', ',')} de 5${count !== undefined ? ` · ${count} ${count === 1 ? 'calificación' : 'calificaciones'}` : ''}`
  return (
    <span role="img" className="inline-flex items-center gap-1" aria-label={label} title={label}>
      {[1, 2, 3, 4, 5].map((n) => (
        <Star key={n} aria-hidden className={cn(size === 'sm' ? 'size-3.5' : 'size-4', n <= Math.round(value) ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/40')} />
      ))}
      {count !== undefined && <span className="text-muted-foreground text-xs tabular-nums">{count ? value.toFixed(1).replace('.', ',') : '—'} ({count})</span>}
    </span>
  )
}

/** Selector de 1 a 5 estrellas accesible por teclado. */
export function StarInput({ value, onChange }: { value: number; onChange: (n: number) => void }) {
  return (
    <div role="radiogroup" aria-label="Calificación" className="flex gap-1">
      {[1, 2, 3, 4, 5].map((n) => (
        <button key={n} type="button" role="radio" aria-checked={value === n} aria-label={`${n} estrella${n === 1 ? '' : 's'}`} onClick={() => onChange(n)}
          className="focus-visible:ring-ring rounded p-0.5 focus-visible:ring-2 focus-visible:outline-none">
          <Star className={cn('size-6', n <= value ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/50')} />
        </button>
      ))}
    </div>
  )
}

export function ResourceBadges({ r }: { r: Pick<ResourceRow, 'featured' | 'removed' | 'visibility' | 'visibility_label' | 'is_mine'> }) {
  return (
    <>
      {r.featured && <Badge variant="success">Destacado</Badge>}
      {r.removed && <Badge variant="destructive">Retirado</Badge>}
      {r.is_mine && <Badge variant="outline">{r.visibility_label}</Badge>}
    </>
  )
}
