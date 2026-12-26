import { Bell, CalendarClock, FileBadge, Mail, Megaphone, NotebookPen, UserX } from 'lucide-react'
import { cn } from '@/lib/utils'

const ICONS = { message: Mail, announcement: Megaphone, absence: UserX, citation: CalendarClock, grades_published: NotebookPen, report_card: FileBadge }
const TONES: Record<string, string> = {
  absence: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
  citation: 'bg-rose-500/15 text-rose-700 dark:text-rose-400',
  message: 'bg-primary/10 text-primary',
}

export function NotificationIcon({ type }: { type: string }) {
  const Icon = ICONS[type as keyof typeof ICONS] ?? Bell
  return (
    <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-full', TONES[type] ?? 'bg-muted text-muted-foreground')}>
      <Icon className="size-4" aria-hidden />
    </span>
  )
}
