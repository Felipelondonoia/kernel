import { FileDown } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { downloadReceipt } from './api'
import { money, shortDate, statusVariant } from './logic'
import type { ChargeRow, PaymentRow } from './types'

/** Tabla de cuotas; con `selected` muestra casillas para elegir cuotas abiertas. */
export function ChargesTable({ charges, selected, onToggle, actions }: {
  charges: ChargeRow[]
  selected?: number[]
  onToggle?: (id: number) => void
  actions?: (c: ChargeRow) => React.ReactNode
}) {
  return (
    <Table>
      <TableHeader>
        <TableRow>
          {selected && <TableHead className="w-8" />}
          <TableHead>Concepto</TableHead><TableHead>Vence</TableHead><TableHead className="text-right">Valor</TableHead>
          <TableHead className="text-right">Descuento</TableHead><TableHead className="text-right">Recargo</TableHead><TableHead className="text-right">Pagado</TableHead>
          <TableHead className="text-right">Saldo</TableHead><TableHead>Estado</TableHead>{actions && <TableHead />}
        </TableRow>
      </TableHeader>
      <TableBody>
        {charges.map((c) => (
          <TableRow key={c.id} className={cn(c.status === 'agreement' && 'opacity-60')}>
            {selected && <TableCell>{c.balance > 0 && <Checkbox checked={selected.includes(c.id)} onCheckedChange={() => onToggle?.(c.id)} aria-label={`Elegir ${c.description}`} />}</TableCell>}
            <TableCell>{c.description}</TableCell>
            <TableCell className={cn('whitespace-nowrap', c.overdue && 'font-medium text-red-700 dark:text-red-400')}>{shortDate(c.due_on)}</TableCell>
            <TableCell className="text-right tabular-nums">{money(c.amount)}</TableCell>
            <TableCell className="text-right tabular-nums">{c.discount ? `− ${money(c.discount)}` : '—'}</TableCell>
            <TableCell className="text-right tabular-nums">{c.late_fee ? money(c.late_fee) : '—'}</TableCell>
            <TableCell className="text-right tabular-nums">{c.paid ? money(c.paid) : '—'}</TableCell>
            <TableCell className="text-right font-medium tabular-nums">{c.balance ? money(c.balance) : '—'}</TableCell>
            <TableCell><Badge variant={statusVariant(c)}>{c.overdue ? 'Vencida' : c.status_label}</Badge></TableCell>
            {actions && <TableCell className="text-right">{actions(c)}</TableCell>}
          </TableRow>
        ))}
        {charges.length === 0 && <TableRow><TableCell colSpan={10} className="text-muted-foreground text-center">No hay cuotas en este año.</TableCell></TableRow>}
      </TableBody>
    </Table>
  )
}

export function PaymentsTable({ payments, actions }: { payments: PaymentRow[]; actions?: (p: PaymentRow) => React.ReactNode }) {
  if (payments.length === 0) return <p className="text-muted-foreground p-4 text-sm">Sin pagos registrados.</p>
  return (
    <Table>
      <TableHeader><TableRow><TableHead>Recibo</TableHead><TableHead>Fecha</TableHead><TableHead>Medio</TableHead><TableHead>Aplicado a</TableHead><TableHead className="text-right">Valor</TableHead><TableHead /></TableRow></TableHeader>
      <TableBody>
        {payments.map((p) => (
          <TableRow key={p.id} className={p.status === 'void' ? 'opacity-60' : undefined}>
            <TableCell className="tabular-nums">{p.number}{p.status === 'void' && <Badge variant="destructive" className="ml-2">Anulado</Badge>}{p.void_reason && <div className="text-muted-foreground text-xs">{p.void_reason}</div>}</TableCell>
            <TableCell className="whitespace-nowrap">{shortDate(p.paid_on)}</TableCell>
            <TableCell>{p.method_label}{p.received_by && <div className="text-muted-foreground text-xs">Recibió {p.received_by}</div>}</TableCell>
            <TableCell className="text-xs">{p.applied_to.map((a) => `${a.description} (${money(a.amount)})`).join(' · ')}</TableCell>
            <TableCell className="text-right tabular-nums">{money(p.amount)}</TableCell>
            <TableCell className="whitespace-nowrap text-right">
              <Button variant="ghost" size="sm" onClick={() => downloadReceipt(p.id, p.number).catch((e) => toast.error(errorText(e)))} aria-label={`Descargar recibo ${p.number}`}>
                <FileDown className="size-4" /> Recibo
              </Button>
              {actions?.(p)}
            </TableCell>
          </TableRow>
        ))}
      </TableBody>
    </Table>
  )
}
