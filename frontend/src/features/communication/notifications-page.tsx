import { useState } from 'react'
import { useNavigate } from 'react-router'
import { CheckCheck } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { cn, formatDateTime } from '@/lib/utils'
import { useNotifications, useReadAllNotifications, useReadNotification } from './api'
import { NotificationIcon } from './notification-icon'

export function NotificationsPage() {
  const [page, setPage] = useState(1)
  const [onlyUnread, setOnlyUnread] = useState(false)
  const query = useNotifications({ page, unread: onlyUnread })
  const read = useReadNotification()
  const readAll = useReadAllNotifications()
  const navigate = useNavigate()

  return (
    <div className="space-y-6">
      <PageHeader title="Avisos" description="Inasistencias, citaciones, notas publicadas, boletines, mensajes y circulares." />
      <div className="flex flex-wrap items-center gap-2">
        <div role="tablist" aria-label="Filtro" className="bg-muted inline-flex gap-1 rounded-lg p-1">
          {[[false, 'Todos'], [true, 'Sin leer']].map(([v, label]) => (
            <button key={String(v)} role="tab" aria-selected={onlyUnread === v} onClick={() => { setOnlyUnread(v as boolean); setPage(1) }}
              className={cn('rounded-md px-3 py-1.5 text-sm', onlyUnread === v ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>{label}</button>
          ))}
        </div>
        <Button variant="outline" className="ml-auto" disabled={readAll.isPending}
          onClick={async () => toast.success((await readAll.mutateAsync()).message)}><CheckCheck /> Marcar todo como leído</Button>
      </div>
      <Card className="gap-0 py-0">
        {query.isError ? <ErrorState error={query.error} onRetry={() => query.refetch()} />
          : !query.data ? <div className="space-y-2 p-4">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-12" />)}</div>
          : query.data.data.length === 0 ? <EmptyState title={onlyUnread ? 'No tiene avisos sin leer' : 'No tiene avisos'} />
          : (
            <ul className="divide-y">
              {query.data.data.map((n) => (
                <li key={n.id}>
                  <button type="button" className={cn('hover:bg-muted/60 flex w-full gap-3 px-4 py-3 text-left', !n.read && 'bg-primary/5')}
                    onClick={() => { if (!n.read) read.mutate(n.id); if (n.url) navigate(n.url) }}>
                    <NotificationIcon type={n.type} />
                    <span className="min-w-0 flex-1">
                      <span className={cn('block text-sm', !n.read && 'font-semibold')}>{n.title}</span>
                      {n.body && <span className="text-muted-foreground block text-sm">{n.body}</span>}
                      <span className="text-muted-foreground mt-0.5 block text-xs">{n.type_label} · {formatDateTime(n.at)}</span>
                    </span>
                    {!n.read && <span className="bg-primary mt-1.5 size-2 shrink-0 rounded-full" aria-label="Sin leer" />}
                  </button>
                </li>
              ))}
            </ul>
          )}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>
    </div>
  )
}
