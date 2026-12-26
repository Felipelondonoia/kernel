import { Badge } from '@/components/ui/badge'
import { cn } from '@/lib/utils'
import { TYPE_SHORT } from './labels'
import type { CaseStatus } from './types'

export function TypeBadge({ type }: { type: number }) {
  return (
    <Badge variant="outline" className={cn(type === 3 ? 'border-destructive/50 text-destructive' : type === 2 ? 'border-amber-500/50 text-amber-700 dark:text-amber-300' : '')}>
      {TYPE_SHORT[type]}
    </Badge>
  )
}

export function CaseStatusBadge({ status, label }: { status: CaseStatus; label: string }) {
  return <Badge variant={status === 'closed' ? 'secondary' : status === 'open' ? 'default' : 'outline'}>{label}</Badge>
}
