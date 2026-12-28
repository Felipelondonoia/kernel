import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { CheckCheck, FileDown, Loader2, RefreshCcw, Search, UserCheck, UserX } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useDebounce } from '@/hooks/use-debounce'
import { errorText } from '@/lib/api-errors'
import { api, downloadSheet, useAdmissionAction, useRenewals } from './api'
import { RENEWAL_CLASS, RENEWAL_STATUS } from './logic'
import type { Overview, RenewalRow } from './types'

const STATUS_OPTIONS = [{ value: 'all', label: 'Todos los estados' }, ...Object.entries(RENEWAL_STATUS).map(([value, label]) => ({ value, label }))]
const PROMO_OPTIONS = [
  { value: 'all', label: 'Toda promoción' }, { value: 'promoted', label: 'Promovidos' }, { value: 'pending', label: 'Pendientes de nivelación' },
  { value: 'not_promoted', label: 'No promovidos' }, { value: 'graduated', label: 'Bachilleres' },
]

/** Renovación de antiguos: la propuesta sale de la comisión; la familia confirma; secretaría matricula por lotes. */
export function RenewalsTab({ o }: { o: Overview }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const [promotion, setPromotion] = useState('all')
  const [level, setLevel] = useState('all')
  const [selected, setSelected] = useState<number[]>([])
  const [decline, setDecline] = useState<RenewalRow | null>(null)
  const [enrollOpen, setEnrollOpen] = useState(false)
  const q = useDebounce(search.trim(), 300)
  const query = useRenewals({ search: q || undefined, status: status === 'all' ? undefined : status, promotion: promotion === 'all' ? undefined : promotion, level_id: level === 'all' ? undefined : level })
  const generate = useAdmissionAction(api.generateRenewals)
  const update = useAdmissionAction(api.updateRenewal)
  const d = query.data
  const rows = useMemo(() => d?.rows ?? [], [d])
  const enrollable = rows.filter((r) => r.status === 'confirmed' && r.promotion !== 'pending')
  const chosen = rows.filter((r) => selected.includes(r.id))

  const run = async <T,>(p: Promise<T>, ok: string) => {
    try {
      await p
      toast.success(ok)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-52 flex-1">
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar estudiante" placeholder="Buscar por nombre o código" className="pl-8" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
        <Choice ariaLabel="Estado" className="w-48" value={status} onChange={setStatus} options={STATUS_OPTIONS} />
        <Choice ariaLabel="Promoción" className="w-52" value={promotion} onChange={setPromotion} options={PROMO_OPTIONS} />
        <Choice ariaLabel="Grado actual" className="w-40" value={level} onChange={setLevel} options={[{ value: 'all', label: 'Todo grado' }, ...o.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
        {o.can.manage && (
          <Button variant="outline" disabled={generate.isPending} onClick={() => run(generate.mutateAsync().then((r) => r), 'Renovación actualizada con la comisión de evaluación.')}>
            {generate.isPending ? <Loader2 className="animate-spin" /> : <RefreshCcw />} {d && d.counts.total ? 'Actualizar desde la comisión' : 'Generar renovación'}
          </Button>
        )}
      </div>
      {d && d.counts.total > 0 && (
        <div className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-sm">
          <span>{d.counts.total} estudiantes</span>
          <span>{d.counts.pending ?? 0} esperan a la familia</span>
          <span>{d.counts.confirmed ?? 0} confirmados</span>
          <span>{d.counts.enrolled ?? 0} matriculados</span>
          {(d.counts.unresolved ?? 0) > 0 && <span className="font-medium text-amber-700 dark:text-amber-300">{d.counts.unresolved} con promoción por resolver</span>}
        </div>
      )}
      {o.can.manage && selected.length > 0 && (
        <Card className="py-3"><CardContent className="flex flex-wrap items-center gap-3 text-sm">
          <span className="flex-1"><strong>{selected.length}</strong> seleccionados</span>
          <Button size="sm" variant="ghost" onClick={() => setSelected([])}>Quitar selección</Button>
          <Button size="sm" onClick={() => setEnrollOpen(true)}><CheckCheck /> Matricular en {d?.target?.name}</Button>
        </CardContent></Card>
      )}
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!d && !query.isError && <Skeleton className="h-72 w-full" />}
      {d && rows.length === 0 && <EmptyState title={d.counts.total ? 'Ningún estudiante coincide con el filtro' : 'Aún no hay renovación'} description={d.counts.total ? undefined : 'Genérela después de la comisión de evaluación: propone el grado de cada estudiante según su resultado.'} />}
      {d && rows.length > 0 && (
        <Card className="py-0"><CardContent className="overflow-x-auto px-0">
          <Table>
            <TableHeader>
              <TableRow>
                {o.can.manage && (
                  <TableHead className="w-10">
                    <Checkbox aria-label="Seleccionar todos los que se pueden matricular" checked={enrollable.length > 0 && enrollable.every((r) => selected.includes(r.id))}
                      onCheckedChange={(v) => setSelected(v === true ? enrollable.map((r) => r.id) : [])} />
                  </TableHead>
                )}
                <TableHead>Estudiante</TableHead>
                <TableHead>Grupo actual</TableHead>
                <TableHead>Resultado</TableHead>
                <TableHead>Pasa a</TableHead>
                <TableHead>Estado</TableHead>
                <TableHead className="text-right">Acciones</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((r) => (
                <TableRow key={r.id} data-student={r.student}>
                  {o.can.manage && (
                    <TableCell>
                      <Checkbox aria-label={`Seleccionar a ${r.student}`} disabled={!enrollable.includes(r)} checked={selected.includes(r.id)}
                        onCheckedChange={(v) => setSelected((s) => (v === true ? [...s, r.id] : s.filter((x) => x !== r.id)))} />
                    </TableCell>
                  )}
                  <TableCell>
                    <Link to={`/estudiantes/${r.student_id}`} className="font-medium hover:underline">{r.student}</Link>
                    <div className="text-muted-foreground text-xs">{r.code}</div>
                  </TableCell>
                  <TableCell>{r.from_group}</TableCell>
                  <TableCell>
                    {r.promotion === 'pending' && o.can.decide ? (
                      <Choice ariaLabel={`Resolver la promoción de ${r.student}`} className="w-48" value="" onChange={(v) => run(update.mutateAsync({ id: r.id, promotion: v }), 'Promoción resuelta.')}
                        placeholder="Pendiente: resolver" options={[{ value: 'promoted', label: 'Promovido (aprobó nivelación)' }, { value: 'not_promoted', label: 'No promovido' }]} />
                    ) : (
                      <span className={r.promotion === 'pending' ? 'text-amber-700 dark:text-amber-300' : r.promotion === 'not_promoted' ? 'text-destructive' : ''}>
                        {r.promotion_label}{r.failing_subjects > 0 && <span className="text-muted-foreground text-xs"> · pierde {r.failing_subjects}</span>}
                      </span>
                    )}
                  </TableCell>
                  <TableCell>{r.proposed_level ?? '—'}{r.group && <span className="text-muted-foreground"> · {r.group}</span>}</TableCell>
                  <TableCell>
                    <Badge className={RENEWAL_CLASS[r.status]}>{r.status_label}</Badge>
                    {r.decline_reason && <div className="text-muted-foreground mt-0.5 text-xs">{r.decline_reason}</div>}
                    {r.status === 'confirmed' && r.confirmed_by && <div className="text-muted-foreground mt-0.5 text-xs">Por {r.confirmed_by}</div>}
                  </TableCell>
                  <TableCell className="text-right whitespace-nowrap">
                    {o.can.manage && r.status === 'pending' && (
                      <>
                        <Button size="sm" variant="ghost" title="La familia confirmó por otro medio" onClick={() => run(update.mutateAsync({ id: r.id, status: 'confirmed' }), 'Renovación confirmada.')}><UserCheck /> Confirmar</Button>
                        <Button size="sm" variant="ghost" onClick={() => setDecline(r)}><UserX /> No continúa</Button>
                      </>
                    )}
                    {o.can.manage && r.status === 'declined' && <Button size="sm" variant="ghost" onClick={() => run(update.mutateAsync({ id: r.id, status: 'pending' }), 'Renovación reabierta.')}>Reabrir</Button>}
                    {r.enrollment_id && <Button size="sm" variant="ghost" onClick={() => run(downloadSheet(r.enrollment_id!, r.student), 'Hoja de matrícula descargada.')}><FileDown /> Hoja</Button>}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent></Card>
      )}
      <DeclineDialog row={decline} onClose={() => setDecline(null)} onSave={(reason) => run(update.mutateAsync({ id: decline!.id, status: 'declined', reason }).then(() => setDecline(null)), 'Registrado: no continúa.')} />
      <EnrollDialog open={enrollOpen} onClose={() => setEnrollOpen(false)} rows={chosen} o={o} onDone={() => { setSelected([]); setEnrollOpen(false) }} />
    </div>
  )
}

function DeclineDialog({ row, onClose, onSave }: { row: RenewalRow | null; onClose: () => void; onSave: (reason: string) => void }) {
  const [reason, setReason] = useState('')
  return (
    <Dialog open={!!row} onOpenChange={(v) => { if (!v) { setReason(''); onClose() } }}>
      <DialogContent>
        <DialogHeader><DialogTitle>{row?.student} no continúa</DialogTitle><DialogDescription>Registre el motivo que informó la familia. Libera el cupo.</DialogDescription></DialogHeader>
        <div className="space-y-1.5"><Label htmlFor="decline-reason">Motivo</Label><Input id="decline-reason" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Ej.: traslado de ciudad" /></div>
        <DialogFooter><Button variant="outline" onClick={onClose}>Cancelar</Button><Button disabled={reason.trim().length < 3} onClick={() => onSave(reason.trim())}>Guardar</Button></DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function EnrollDialog({ open, onClose, rows, o, onDone }: { open: boolean; onClose: () => void; rows: RenewalRow[]; o: Overview; onDone: () => void }) {
  const [group, setGroup] = useState('auto')
  const [result, setResult] = useState<Awaited<ReturnType<typeof api.enrollRenewals>> | null>(null)
  const enroll = useAdmissionAction(api.enrollRenewals)
  const levels = [...new Set(rows.map((r) => r.proposed_level_id))]
  const groups = levels.length === 1 ? o.groups.filter((g) => g.level_id === levels[0]) : []
  const close = () => { setResult(null); setGroup('auto'); if (result) onDone(); else onClose() }
  const submit = async () => {
    try {
      setResult(await enroll.mutateAsync({ renewal_ids: rows.map((r) => r.id), group_id: group === 'auto' ? undefined : Number(group) }))
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Dialog open={open} onOpenChange={(v) => { if (!v) close() }}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>Matricular {rows.length} estudiantes</DialogTitle>
          <DialogDescription>Quedan matriculados en el grado que les corresponde. La matrícula de este año no cambia.</DialogDescription>
        </DialogHeader>
        {!result ? (
          <div className="space-y-1.5">
            <Label htmlFor="enroll-group">Grupo</Label>
            <Choice id="enroll-group" value={group} onChange={setGroup} options={[
              { value: 'auto', label: 'Asignar automáticamente (mismo grupo del año, si hay cupo)' },
              ...groups.map((g) => ({ value: String(g.id), label: `${g.code} · ${g.free} cupos libres` })),
            ]} />
            {levels.length > 1 && <p className="text-muted-foreground text-xs">Seleccionó estudiantes de varios grados: el grupo se asigna automáticamente.</p>}
          </div>
        ) : (
          <div className="space-y-2 text-sm" role="status">
            <p className="font-medium text-emerald-700 dark:text-emerald-300">{result.enrolled.length} matriculados.</p>
            {result.errors.length > 0 && (
              <div className="space-y-1">
                <p className="text-destructive font-medium">{result.errors.length} no se pudieron matricular:</p>
                <ul className="max-h-48 space-y-0.5 overflow-auto">{result.errors.map((e) => <li key={e.renewal_id}>• {e.student}: {e.message}</li>)}</ul>
              </div>
            )}
          </div>
        )}
        <DialogFooter>
          {!result ? (
            <><Button variant="outline" onClick={close}>Cancelar</Button><Button onClick={submit} disabled={enroll.isPending}>{enroll.isPending && <Loader2 className="animate-spin" />} Matricular</Button></>
          ) : <Button onClick={close}>Listo</Button>}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
