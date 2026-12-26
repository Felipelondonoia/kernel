import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { Megaphone, Plus, Search } from 'lucide-react'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { cn, formatDateTime } from '@/lib/utils'
import { useAnnouncements, useCommunicationOptions } from './api'
import type { AnnouncementItem } from './types'

export function AnnouncementsPage() {
  const options = useCommunicationOptions()
  const perms = options.data?.permissions
  const [params, setParams] = useSearchParams()
  const boxes: [string, string, boolean][] = [
    ['received', 'Recibidas', true], ['sent', 'Enviadas', !!perms?.publish], ['all', 'Todas', !!perms?.manage_all],
  ]
  const box = boxes.find((b) => b[0] === params.get('box') && b[2])?.[0] ?? 'received'
  const [page, setPage] = useState(1)
  const [term, setTerm] = useState('')
  const [search, setSearch] = useState('')
  const query = useAnnouncements({ box, page, search })

  return (
    <div className="space-y-6">
      <PageHeader title="Circulares" description="Comunicados de la institución con confirmación de lectura."
        actions={perms?.publish && <Button asChild><Link to="/circulares/nueva"><Plus /> Nueva circular</Link></Button>} />
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        {boxes.filter((b) => b[2]).length > 1 && (
          <div role="tablist" aria-label="Bandeja" className="bg-muted inline-flex w-fit gap-1 rounded-lg p-1">
            {boxes.filter((b) => b[2]).map(([key, label]) => (
              <button key={key} role="tab" aria-selected={box === key} onClick={() => { setParams(key === 'received' ? {} : { box: key }, { replace: true }); setPage(1) }}
                className={cn('rounded-md px-3 py-1.5 text-sm', box === key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>{label}</button>
            ))}
          </div>
        )}
        <form className="relative sm:ml-auto sm:w-72" onSubmit={(e) => { e.preventDefault(); setSearch(term.trim()); setPage(1) }}>
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar circulares" placeholder="Buscar por título" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} />
        </form>
      </div>
      <Card className="gap-0 py-0">
        {query.isError ? <ErrorState error={query.error} onRetry={() => query.refetch()} />
          : !query.data ? <div className="space-y-2 p-4">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-16" />)}</div>
          : query.data.data.length === 0 ? <EmptyState title={box === 'sent' ? 'No ha publicado circulares' : 'No hay circulares'} />
          : <ul className="divide-y">{query.data.data.map((a) => <Row key={a.id} a={a} box={box} />)}</ul>}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>
    </div>
  )
}

function Row({ a, box }: { a: AnnouncementItem; box: string }) {
  const unread = box === 'received' && a.receipt && !a.receipt.read_at
  const pendingAck = box === 'received' && a.requires_ack && a.receipt && !a.receipt.acknowledged_at && a.status === 'published'
  return (
    <li>
      <Link to={`/circulares/${a.id}`} className={cn('hover:bg-muted/60 flex gap-3 px-4 py-3', unread && 'bg-primary/5')}>
        <span className="bg-muted text-muted-foreground mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full"><Megaphone className="size-4" /></span>
        <span className="min-w-0 flex-1">
          <span className="flex flex-wrap items-center gap-2">
            <span className={cn('text-sm', unread ? 'font-semibold' : 'font-medium')}>{a.title}</span>
            {unread && <Badge>Nueva</Badge>}
            {pendingAck && <Badge variant="outline" className="border-amber-500/50 text-amber-700 dark:text-amber-400">Confirmar lectura</Badge>}
            {a.status === 'withdrawn' && <Badge variant="destructive">Retirada</Badge>}
          </span>
          <span className="text-muted-foreground line-clamp-1 block text-sm">{a.excerpt}</span>
          <span className="text-muted-foreground mt-0.5 block text-xs">{a.author} · {formatDateTime(a.published_at)} · {a.audience}</span>
        </span>
        {a.stats && (
          <span className="hidden shrink-0 text-right text-xs sm:block">
            <span className="block font-medium">{Math.round((a.stats.read / Math.max(1, a.stats.recipients)) * 100)} % leída</span>
            <span className="text-muted-foreground block">{a.stats.read} de {a.stats.recipients}</span>
            {a.requires_ack && <span className="text-muted-foreground block">{a.stats.acknowledged} confirmaron</span>}
          </span>
        )}
      </Link>
    </li>
  )
}
