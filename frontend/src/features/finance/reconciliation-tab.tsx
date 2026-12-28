import { useRef, useState } from 'react'
import { Link } from 'react-router'
import { CheckCheck, Undo2, Upload, X } from 'lucide-react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useDebounce } from '@/hooks/use-debounce'
import { errorText } from '@/lib/api-errors'
import { cn, formatDateTime } from '@/lib/utils'
import { financeApi, useBankStatement, useFinanceAction, useStatements, useStudentSearch } from './api'
import { money, shortDate } from './logic'
import type { BankLineRow } from './types'

/** Elegir a mano el estudiante de una consignación sin referencia. */
function AssignStudent({ line, onDone }: { line: BankLineRow; onDone: () => void }) {
  const [q, setQ] = useState('')
  const debounced = useDebounce(q, 250)
  const { data } = useStudentSearch(debounced)
  const match = useFinanceAction(financeApi.matchLine)
  return (
    <div className="relative">
      <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Asignar a…" aria-label={`Asignar estudiante a la línea de ${money(line.amount)}`} className="h-8 w-40" />
      {debounced.length >= 2 && data && (
        <div className="bg-popover absolute z-20 mt-1 w-64 rounded-md border shadow-md">
          {data.length === 0 && <div className="text-muted-foreground p-2 text-xs">Sin resultados.</div>}
          {data.map((s) => (
            <button key={s.id} type="button" disabled={match.isPending} className="hover:bg-accent block w-full px-3 py-1.5 text-left text-sm"
              onClick={() => match.mutate({ id: line.id, studentId: s.id }, { onSuccess: (r) => { toast.success(r.message); onDone() }, onError: (e) => toast.error(errorText(e)) })}>
              {s.name} <span className="text-muted-foreground text-xs">{s.code}</span>
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

export function ReconciliationTab() {
  const list = useStatements()
  const [selected, setSelected] = useState<number | null>(null)
  const current = selected ?? list.data?.[0]?.id ?? null
  const st = useBankStatement(current)
  const fileRef = useRef<HTMLInputElement>(null)
  const upload = useFinanceAction(financeApi.importStatement)
  const auto = useFinanceAction(financeApi.matchSuggested)
  const match = useFinanceAction(financeApi.matchLine)
  const ignore = useFinanceAction(financeApi.ignoreLine)
  const done = (r: { message: string }) => toast.success(r.message)
  const fail = (e: unknown) => toast.error(errorText(e))
  const suggested = st.data?.lines.filter((l) => l.status === 'unmatched' && l.student) ?? []

  return (
    <div className="grid gap-4 lg:grid-cols-[18rem_minmax(0,1fr)]">
      <Card className="h-fit">
        <CardHeader>
          <CardTitle>Extractos</CardTitle>
          <CardDescription>CSV o Excel del banco con columnas Fecha, Descripción, Referencia y Valor (o Crédito). Solo se toman los abonos.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          <input ref={fileRef} type="file" accept=".csv,.txt,.xlsx" className="hidden" aria-label="Archivo del extracto"
            onChange={(e) => {
              const f = e.target.files?.[0]
              e.target.value = ''
              if (f) upload.mutate(f, { onSuccess: (r) => { done(r); setSelected(r.data.id) }, onError: fail })
            }} />
          <Button className="w-full" disabled={upload.isPending} onClick={() => fileRef.current?.click()}><Upload className="size-4" /> {upload.isPending ? 'Cargando…' : 'Cargar extracto'}</Button>
          {list.isError && <ErrorState error={list.error} onRetry={() => list.refetch()} />}
          {list.data?.length === 0 && <p className="text-muted-foreground text-sm">Aún no hay extractos.</p>}
          <ul className="space-y-1">
            {list.data?.map((s) => (
              <li key={s.id}>
                <button type="button" onClick={() => setSelected(s.id)} className={cn('w-full rounded-md px-2 py-1.5 text-left text-sm', s.id === current ? 'bg-accent' : 'hover:bg-accent/60')}>
                  <div className="truncate font-medium">{s.file_name}</div>
                  <div className="text-muted-foreground text-xs">{formatDateTime(s.created_at)} · {s.pending > 0 ? `${s.pending} por conciliar` : 'conciliado'}</div>
                </button>
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>

      <div className="min-w-0 space-y-3">
        {!current && list.data && <EmptyState title="Cargue el extracto del banco" description="La plataforma reconoce el código del estudiante o el documento en la referencia y sugiere a quién aplicar cada consignación." />}
        {current && !st.data && !st.isError && <Skeleton className="h-64 w-full" />}
        {st.isError && <ErrorState error={st.error} onRetry={() => st.refetch()} />}
        {st.data && (
          <>
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="flex-1 font-medium">{st.data.file_name}</h2>
              {suggested.length > 0 && (
                <Button size="sm" disabled={auto.isPending} onClick={() => auto.mutate(st.data.id, { onSuccess: done, onError: fail })}>
                  <CheckCheck className="size-4" /> Conciliar las {suggested.length} sugeridas
                </Button>
              )}
            </div>
            <Card className="py-0">
              <CardContent className="overflow-x-auto px-0">
                <Table>
                  <TableHeader>
                    <TableRow><TableHead>Fecha</TableHead><TableHead>Descripción y referencia</TableHead><TableHead className="text-right">Valor</TableHead><TableHead>Estudiante</TableHead><TableHead className="text-right">Estado</TableHead></TableRow>
                  </TableHeader>
                  <TableBody>
                    {st.data.lines.map((l) => (
                      <TableRow key={l.id} className={l.status === 'ignored' ? 'opacity-60' : undefined}>
                        <TableCell className="w-24 whitespace-normal">{shortDate(l.posted_on)}</TableCell>
                        <TableCell className="whitespace-normal">{l.description ?? '—'}<div className="text-muted-foreground text-xs">{l.reference ? `Ref. ${l.reference}` : 'Sin referencia'}</div></TableCell>
                        <TableCell className="text-right tabular-nums">{money(l.amount)}</TableCell>
                        <TableCell className="whitespace-normal">
                          {l.student ? (
                            <><Link to={`/finanzas/estudiantes/${l.student.id}`} className="hover:underline">{l.student.name}</Link>
                              <div className="text-muted-foreground text-xs">{l.student.code}{l.status === 'unmatched' && ` · saldo ${money(l.student.balance)}`}</div></>
                          ) : l.status === 'unmatched' ? <AssignStudent line={l} onDone={() => undefined} /> : '—'}
                        </TableCell>
                        <TableCell className="whitespace-nowrap text-right">
                          {l.status !== 'unmatched' && <Badge variant={l.status === 'matched' ? 'secondary' : 'outline'}>{l.status_label}{l.payment && ` · ${l.payment}`}</Badge>}
                          {l.status === 'unmatched' && l.student && (
                            <Button size="sm" variant="outline" disabled={match.isPending} onClick={() => match.mutate({ id: l.id, studentId: l.student!.id }, { onSuccess: done, onError: fail })}>Conciliar</Button>
                          )}
                          {l.status === 'unmatched' && (
                            <Button size="icon" variant="ghost" aria-label="Marcar como no corresponde" onClick={() => ignore.mutate({ id: l.id, ignore: true }, { onSuccess: done, onError: fail })}><X className="size-4" /></Button>
                          )}
                          {l.status === 'ignored' && (
                            <Button size="icon" variant="ghost" aria-label="Volver a pendiente" onClick={() => ignore.mutate({ id: l.id, ignore: false }, { onSuccess: done, onError: fail })}><Undo2 className="size-4" /></Button>
                          )}
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </CardContent>
            </Card>
            <p className="text-muted-foreground text-xs">Al conciliar se registra un pago por consignación con el valor del banco y se aplica a las cuotas más antiguas. Si el valor supera la deuda, regístrelo a mano.</p>
          </>
        )}
      </div>
    </div>
  )
}
