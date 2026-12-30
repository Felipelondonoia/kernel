import { DoorOpen } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { CATEGORY_ICON, formatDay } from './logic'
import type { BookingRow } from './types'

export function StatusBadge({ b }: { b: BookingRow }) {
  if (b.overdue) return <Badge variant="destructive">Vencido</Badge>
  const v = b.status === 'delivered' ? 'default' : b.status === 'returned' ? 'success' : b.status === 'cancelled' ? 'outline' : 'secondary'
  return <Badge variant={v}>{b.room && !b.items.length && b.status === 'reserved' ? 'Reservada' : b.status_label}</Badge>
}

/** Qué se reservó: sala y equipos. */
export function BookingWhat({ b, showDate = true }: { b: BookingRow; showDate?: boolean }) {
  return (
    <div className="min-w-0 space-y-0.5 text-sm">
      <p className="font-medium">{showDate && `${formatDay(b.date)} · `}{b.start}–{b.end}</p>
      {b.room && <p className="flex items-center gap-1.5"><DoorOpen className="size-3.5" aria-hidden /> {b.room.name}</p>}
      {b.items.length > 0 && (
        <p className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
          {b.items.map((i) => {
            const Icon = CATEGORY_ICON[i.category] ?? CATEGORY_ICON.other
            return <span key={i.id} className="inline-flex items-center gap-1"><Icon className="size-3.5" aria-hidden /> {i.code}</span>
          })}
        </p>
      )}
      {(b.offering || b.purpose) && <p className="text-muted-foreground text-xs">{[b.offering, b.purpose].filter(Boolean).join(' · ')}</p>}
    </div>
  )
}
