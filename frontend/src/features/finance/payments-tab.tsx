import { useState } from 'react'
import { Link } from 'react-router'
import { Download, FileDown } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useDebounce } from '@/hooks/use-debounce'
import { errorText } from '@/lib/api-errors'
import { downloadPayments, downloadReceipt, usePayments } from './api'
import { money, shortDate } from './logic'
import type { Overview } from './types'

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

export function PaymentsTab({ o }: { o: Overview }) {
  const [from, setFrom] = useState(() => {
    const t = new Date()
    return iso(new Date(t.getFullYear(), t.getMonth(), 1))
  })
  const [to, setTo] = useState(() => iso(new Date()))
  const [method, setMethod] = useState('all')
  const [status, setStatus] = useState('all')
  const [search, setSearch] = useState('')
  const q = useDebounce(search, 300)
  const query = usePayments({ from, to, method: method === 'all' ? undefined : method, status: status === 'all' ? undefined : status, search: q || undefined })
  const d = query.data

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-end gap-2">
        <div className="space-y-1"><Label htmlFor="from" className="text-xs">Desde</Label><Input id="from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="w-40" /></div>
        <div className="space-y-1"><Label htmlFor="to" className="text-xs">Hasta</Label><Input id="to" type="date" value={to} onChange={(e) => setTo(e.target.value)} className="w-40" /></div>
        <Choice ariaLabel="Medio de pago" className="w-44" value={method} onChange={setMethod}
          options={[{ value: 'all', label: 'Todos los medios' }, ...Object.entries(d?.meta.methods ?? {}).map(([value, label]) => ({ value, label }))]} />
        <Choice ariaLabel="Estado" className="w-36" value={status} onChange={setStatus} options={[{ value: 'all', label: 'Todos' }, { value: 'valid', label: 'Válidos' }, { value: 'void', label: 'Anulados' }]} />
        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Recibo, estudiante o código" aria-label="Buscar pagos" className="w-56" />
        <div className="flex-1" />
        {o.can.reports && (
          <Button variant="outline" size="sm" onClick={() => downloadPayments(from, to).catch((e) => toast.error(errorText(e)))}>
            <Download className="size-4" /> Exportar a contabilidad
          </Button>
        )}
      </div>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!d && !query.isError && <Skeleton className="h-64 w-full" />}
      {d && (
        <Card className="py-0">
          <CardContent className="px-0">
            {d.data.length === 0 ? <div className="p-6"><EmptyState title="Sin pagos en el rango" description="Cambie las fechas o los filtros." /></div> : (
              <Table>
                <TableHeader>
                  <TableRow><TableHead>Recibo</TableHead><TableHead>Fecha</TableHead><TableHead>Estudiante</TableHead><TableHead>Medio</TableHead><TableHead>Aplicado a</TableHead><TableHead className="text-right">Valor</TableHead><TableHead /></TableRow>
                </TableHeader>
                <TableBody>
                  {d.data.map((p) => (
                    <TableRow key={p.id} className={p.status === 'void' ? 'opacity-60' : undefined}>
                      <TableCell className="tabular-nums">{p.number}{p.status === 'void' && <Badge variant="destructive" className="ml-2">Anulado</Badge>}</TableCell>
                      <TableCell>{shortDate(p.paid_on)}</TableCell>
                      <TableCell><Link to={`/finanzas/estudiantes/${p.student_id}`} className="hover:underline">{p.student}</Link><div className="text-muted-foreground text-xs">{p.code}</div></TableCell>
                      <TableCell>{p.method_label}{p.bank_reference && <div className="text-muted-foreground text-xs">{p.bank_reference}</div>}</TableCell>
                      <TableCell className="text-xs">{p.applied_to.map((a) => a.description).join(', ')}</TableCell>
                      <TableCell className="text-right tabular-nums">{money(p.amount)}</TableCell>
                      <TableCell><Button variant="ghost" size="icon" aria-label={`Descargar recibo ${p.number}`} onClick={() => downloadReceipt(p.id, p.number).catch((e) => toast.error(errorText(e)))}><FileDown className="size-4" /></Button></TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            )}
          </CardContent>
        </Card>
      )}
      {d && <p className="text-muted-foreground text-xs">{d.meta.count} recibo(s) · total válido {money(d.meta.total)}{d.meta.count >= 500 && ' · se muestran los 500 más recientes'}.</p>}
    </div>
  )
}
