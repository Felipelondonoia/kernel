import { useState } from 'react'
import { Link } from 'react-router'
import { BellRing, Download } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useDebounce } from '@/hooks/use-debounce'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { downloadPortfolio, financeApi, useFinanceAction, usePortfolio } from './api'
import { BUCKET_LABEL, BUCKET_TONE, money } from './logic'
import type { Bucket, Overview } from './types'

const BUCKETS: Bucket[] = ['current', 'd30', 'd60', 'd90', 'd90plus']

export function PortfolioTab({ o }: { o: Overview }) {
  const [bucket, setBucket] = useState('overdue')
  const [level, setLevel] = useState('all')
  const [search, setSearch] = useState('')
  const q = useDebounce(search, 300)
  const query = usePortfolio({ bucket: bucket === 'all' ? undefined : bucket, level_id: level === 'all' ? undefined : level, search: q || undefined })
  const remind = useFinanceAction((ids: number[]) => financeApi.remind(ids))
  const [downloading, setDownloading] = useState(false)
  const d = query.data

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <Choice ariaLabel="Edad de la deuda" className="w-48" value={bucket} onChange={setBucket}
          options={[{ value: 'overdue', label: 'Solo vencidos' }, { value: 'all', label: 'Todos con saldo' }, ...BUCKETS.map((b) => ({ value: b, label: BUCKET_LABEL[b] }))]} />
        <Choice ariaLabel="Grado" className="w-40" value={level} onChange={setLevel} options={[{ value: 'all', label: 'Todos los grados' }, ...(d?.levels ?? []).map((l) => ({ value: String(l.id), label: l.name }))]} />
        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Buscar por nombre o código" aria-label="Buscar en la cartera" className="w-60" />
        <div className="flex-1" />
        {o.can.reports && (
          <Button variant="outline" size="sm" disabled={downloading} onClick={async () => {
            setDownloading(true)
            try { await downloadPortfolio() } catch (e) { toast.error(errorText(e)) } finally { setDownloading(false) }
          }}><Download className="size-4" /> Excel</Button>
        )}
        {o.can.collect && d && d.rows.some((r) => r.overdue > 0) && (
          <Button size="sm" variant="outline" disabled={remind.isPending}
            onClick={() => remind.mutate(d.rows.filter((r) => r.overdue > 0).map((r) => r.student_id), { onSuccess: (r) => toast.success(r.message), onError: (e) => toast.error(errorText(e)) })}>
            <BellRing className="size-4" /> Recordar a estos
          </Button>
        )}
      </div>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!d && !query.isError && <Skeleton className="h-64 w-full" />}
      {d && (
        <Card className="py-0">
          <CardContent className="px-0">
            {d.rows.length === 0 ? (
              <div className="p-6"><EmptyState title="Sin estudiantes en esta vista" description="Nadie tiene saldo con estos filtros." /></div>
            ) : (
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Estudiante</TableHead><TableHead>Grupo</TableHead>
                    {BUCKETS.map((b) => <TableHead key={b} className="text-right">{BUCKET_LABEL[b]}</TableHead>)}
                    <TableHead className="text-right">Saldo</TableHead><TableHead className="text-right">Mora</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {d.rows.map((r) => (
                    <TableRow key={r.student_id}>
                      <TableCell>
                        <Link to={`/finanzas/estudiantes/${r.student_id}`} className="font-medium hover:underline">{r.name}</Link>
                        <div className="text-muted-foreground text-xs">{r.code}{r.in_plan && <Badge variant="outline" className="ml-2">Acuerdo de pago</Badge>}</div>
                      </TableCell>
                      <TableCell>{r.group ?? '—'}</TableCell>
                      {BUCKETS.map((b) => <TableCell key={b} className={cn('text-right tabular-nums', r.buckets[b] > 0 ? BUCKET_TONE[b] : 'text-muted-foreground/50')}>{r.buckets[b] > 0 ? money(r.buckets[b]) : '—'}</TableCell>)}
                      <TableCell className="text-right font-medium tabular-nums">{money(r.balance)}</TableCell>
                      <TableCell className={cn('text-right tabular-nums', BUCKET_TONE[r.bucket])}>{r.days > 0 ? `${r.days} d` : '—'}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            )}
          </CardContent>
        </Card>
      )}
      {d && <p className="text-muted-foreground text-xs">{d.rows.length} estudiante(s). Total de la cartera: {money(d.totals.balance)}, vencido {money(d.totals.overdue)}.</p>}
    </div>
  )
}
