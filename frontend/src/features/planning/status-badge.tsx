import { Badge } from '@/components/ui/badge'
import { cn } from '@/lib/utils'
import { STATUS_CLASSES, STATUS_LABELS } from './status'
import type { PlanStatusOrNone } from './types'

export function StatusBadge({ status }: { status: PlanStatusOrNone }) {
  return <Badge variant="outline" className={cn('font-medium', STATUS_CLASSES[status])}>{STATUS_LABELS[status]}</Badge>
}
