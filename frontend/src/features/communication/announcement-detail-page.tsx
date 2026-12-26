import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, Ban, CheckCircle2, Loader2, Search } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { cn, formatDateTime } from '@/lib/utils'
import { useAnnouncement, useAnnouncementAction, useRecipients } from './api'
import type { AnnouncementItem } from './types'

export function AnnouncementDetailPage() {
  const id = Number(useParams().id)
  const query = useAnnouncement(id)
  const action = useAnnouncementAction(id)
  const [withdrawing, setWithdrawing] = useState(false)
  const a = query.data
  useBreadcrumbLabel(`/circulares/${id}`, a?.title)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!a) return <Skeleton className="h-96" />
  const needsAck = a.requires_ack && a.receipt && !a.receipt.acknowledged_at && a.status === 'published'

  return (
    <div className="space-y-6">
      <Button asChild variant="ghost" size="sm" className="-ml-2"><Link to="/circulares"><ArrowLeft /> Circulares</Link></Button>
      <Card>
        <CardHeader>
          <CardTitle className="text-xl" role="heading" aria-level={1}>{a.title}</CardTitle>
          <CardDescription>{a.author} · {formatDateTime(a.published_at)} · {a.audience}</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {a.status === 'withdrawn' && (
            <p role="status" className="bg-destructive/10 text-destructive rounded-md px-3 py-2 text-sm">Circular retirada el {formatDateTime(a.withdrawn_at)}: {a.withdraw_reason}</p>
          )}
          <div className="max-w-3xl text-sm leading-relaxed whitespace-pre-wrap">{a.body}</div>
          {a.receipt && a.requires_ack && (
            needsAck ? (
              <Button disabled={action.isPending} onClick={async () => {
                try { toast.success((await action.mutateAsync({ action: 'acknowledge' })).message); void query.refetch() } catch (err) { toast.error(errorText(err)) }
              }}>{action.isPending ? <Loader2 className="animate-spin" /> : <CheckCircle2 />} Confirmo que la leí</Button>
            ) : a.receipt.acknowledged_at && (
              <p className="text-success flex items-center gap-2 text-sm"><CheckCircle2 className="size-4" /> Confirmó la lectura el {formatDateTime(a.receipt.acknowledged_at)}</p>
            )
          )}
          {a.can_manage && a.status === 'published' && (
            <div className="border-t pt-4"><Button variant="outline" onClick={() => setWithdrawing(true)}><Ban /> Retirar circular</Button></div>
          )}
        </CardContent>
      </Card>
      {a.stats && <ReadingReport a={a} />}
      {withdrawing && <WithdrawDialog a={a} onClose={() => setWithdrawing(false)} />}
    </div>
  )
}

function ReadingReport({ a }: { a: AnnouncementItem }) {
  const [filter, setFilter] = useState(a.requires_ack ? 'unacknowledged' : 'unread')
  const [page, setPage] = useState(1)
  const [term, setTerm] = useState('')
  const [search, setSearch] = useState('')
  const rows = useRecipients(a.id, { filter, page, search }, true)
  const s = a.stats!
  const pct = (n: number) => Math.round((n / Math.max(1, s.recipients)) * 100)
  const filters: [string, string][] = [['unread', 'Sin leer'], ...(a.requires_ack ? [['unacknowledged', 'Sin confirmar'] as [string, string]] : []), ['all', 'Todos']]

  return (
    <Card className="gap-0 py-0">
      <CardHeader className="border-b py-4">
        <CardTitle className="text-base">Lectura</CardTitle>
        <div className="mt-2 grid gap-3 sm:grid-cols-3">
          <Stat label="Destinatarios" value={String(s.recipients)} />
          <Stat label="La leyeron" value={`${s.read} (${pct(s.read)} %)`} bar={pct(s.read)} />
          {a.requires_ack && <Stat label="Confirmaron" value={`${s.acknowledged} (${pct(s.acknowledged)} %)`} bar={pct(s.acknowledged)} />}
        </div>
      </CardHeader>
      <div className="flex flex-col gap-3 border-b px-4 py-3 sm:flex-row sm:items-center">
        <div role="tablist" aria-label="Filtro de lectura" className="bg-muted inline-flex w-fit gap-1 rounded-lg p-1">
          {filters.map(([key, label]) => (
            <button key={key} role="tab" aria-selected={filter === key} onClick={() => { setFilter(key); setPage(1) }}
              className={cn('rounded-md px-3 py-1 text-sm', filter === key ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>{label}</button>
          ))}
        </div>
        <form className="relative sm:ml-auto sm:w-72" onSubmit={(e) => { e.preventDefault(); setSearch(term.trim()); setPage(1) }}>
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar destinatario" placeholder="Acudiente o estudiante" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} />
        </form>
      </div>
      {rows.isError ? <ErrorState error={rows.error} onRetry={() => rows.refetch()} />
        : rows.data?.data.length === 0 ? <EmptyState title={filter === 'all' ? 'Sin destinatarios' : 'Todos al día'} />
        : (
          <Table>
            <TableHeader><TableRow><TableHead>Destinatario</TableHead><TableHead>Estudiante</TableHead><TableHead>Leída</TableHead>{a.requires_ack && <TableHead>Confirmó</TableHead>}</TableRow></TableHeader>
            <TableBody>
              {!rows.data ? <TableSkeletonRows columns={a.requires_ack ? 4 : 3} /> : rows.data.data.map((r, i) => (
                <TableRow key={i}>
                  <TableCell><div className="font-medium">{r.user}</div><div className="text-muted-foreground text-xs">{r.type}</div></TableCell>
                  <TableCell className="text-sm">{r.student ? <Link className="hover:underline" to={`/estudiantes/${r.student.id}`}>{r.student.name}</Link> : '—'}{r.student?.group && <span className="text-muted-foreground"> · {r.student.group}</span>}</TableCell>
                  <TableCell className="text-sm">{r.read_at ? formatDateTime(r.read_at) : <Badge variant="outline">Sin leer</Badge>}</TableCell>
                  {a.requires_ack && <TableCell className="text-sm">{r.acknowledged_at ? formatDateTime(r.acknowledged_at) : <Badge variant="outline">Pendiente</Badge>}</TableCell>}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      <Pagination meta={rows.data?.meta} onPageChange={setPage} />
    </Card>
  )
}

function Stat({ label, value, bar }: { label: string; value: string; bar?: number }) {
  return (
    <div>
      <p className="text-muted-foreground text-xs">{label}</p>
      <p className="text-lg font-semibold">{value}</p>
      {bar !== undefined && <div className="bg-muted mt-1 h-1.5 rounded-full"><div className="bg-primary h-1.5 rounded-full" style={{ width: `${bar}%` }} /></div>}
    </div>
  )
}

function WithdrawDialog({ a, onClose }: { a: AnnouncementItem; onClose: () => void }) {
  const action = useAnnouncementAction(a.id)
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string>()
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form className="grid gap-4" noValidate onSubmit={async (e) => {
          e.preventDefault()
          setError(undefined)
          try { toast.success((await action.mutateAsync({ action: 'withdraw', reason })).message); onClose() } catch (err) { setError(fieldErrors(err).reason ?? errorText(err)) }
        }}>
          <DialogHeader>
            <DialogTitle>Retirar circular</DialogTitle>
            <DialogDescription>Los destinatarios la seguirán viendo marcada como retirada, con el motivo.</DialogDescription>
          </DialogHeader>
          <FormField id="withdraw-reason" label="Motivo" error={error}>
            <Textarea id="withdraw-reason" rows={3} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} />
          </FormField>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" variant="destructive" disabled={action.isPending}>Retirar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
