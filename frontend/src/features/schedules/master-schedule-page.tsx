import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { DndContext, DragOverlay, KeyboardSensor, PointerSensor, useDraggable, useSensor, useSensors, type DragEndEvent, type DragStartEvent } from '@dnd-kit/core'
import { AlertTriangle, CalendarDays, CheckCircle2, Loader2, ShieldAlert } from 'lucide-react'
import { toast } from 'sonner'
import { useAcademicCatalog } from '@/features/academic/api'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { ScheduleBlock, ScheduleConflict } from '@/types/api'
import { cellColor } from './colors'
import { DragPreview, MasterGrid } from './master-grid'
import { buildIndex, cellKey, cellStatus, type CellData, type DragItem, type PendingItem } from './master-logic'
import { masterKey, useMasterMutations, useMasterSchedule, type Slot } from './master-api'
import { WEEKDAYS } from './time'

type Override = { override?: boolean; override_reason?: string }
type Show = 'both' | 'teachers' | 'groups'

function PendingChip({ item, groupCode, canEdit }: { item: PendingItem; groupCode: string; canEdit: boolean }) {
  const { attributes, listeners, setNodeRef, isDragging } = useDraggable({ id: `pending:${item.offering_id}`, data: { kind: 'pending', pending: item } satisfies DragItem, disabled: !canEdit })
  return (
    <button
      ref={setNodeRef}
      type="button"
      data-slot="pending-chip"
      data-offering-id={item.offering_id}
      {...listeners}
      {...attributes}
      title={`${item.subject.name} · ${groupCode}: faltan ${item.remaining} horas clase`}
      className={cn('text-foreground flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-semibold select-none', canEdit && 'cursor-grab active:cursor-grabbing', isDragging && 'opacity-35')}
      style={{ background: cellColor(item.subject.id), touchAction: 'none' }}
    >
      {groupCode} · {item.subject.code}
      <span className="bg-background/70 rounded px-1 tabular-nums">×{item.remaining}</span>
    </button>
  )
}

export function MasterSchedulePage() {
  const catalog = useAcademicCatalog()
  const [periodId, setPeriodId] = useState<number | undefined>()
  const [shiftId, setShiftId] = useState<number | undefined>()
  const [show, setShow] = useState<Show>('both')
  const [active, setActive] = useState<DragItem | null>(null)
  const [override, setOverride] = useState<{ conflicts: ScheduleConflict[]; retry: (reason: string) => Promise<void> } | null>(null)

  const effectivePeriod = periodId ?? catalog.data?.current_period_id ?? undefined
  const query = useMasterSchedule(effectivePeriod, shiftId)
  const data = query.data
  const key = masterKey(effectivePeriod, shiftId)
  const { move, swap, create, remove } = useMasterMutations(key)
  const index = useMemo(() => (data ? buildIndex(data) : null), [data])
  const canEdit = !!data?.can_edit && !query.isPlaceholderData
  const busy = move.isPending || swap.isPending || create.isPending || remove.isPending

  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 4 } }), useSensor(KeyboardSensor))

  const groupsById = useMemo(() => new Map(data?.groups.map((g) => [g.id, g]) ?? []), [data])
  const pendingByGroup = useMemo(() => {
    const m = new Map<number, PendingItem[]>()
    for (const p of data?.pending ?? []) m.set(p.group_id, [...(m.get(p.group_id) ?? []), p])
    return m
  }, [data])

  /** Ejecuta una acción; ante un 409 con conflictos excepcionables ofrece autorizarlos con motivo. */
  const attempt = async (run: (o: Override) => Promise<void>, o: Override = {}) => {
    try {
      await run(o)
    } catch (e) {
      if (e instanceof ApiError && e.status === 409 && Array.isArray(e.body.conflicts)) {
        const conflicts = e.body.conflicts as ScheduleConflict[]
        if (conflicts.every((c) => c.overridable) && data?.can_override) {
          setOverride({ conflicts, retry: (reason) => attempt(run, { override: true, override_reason: reason }) })
        } else {
          toast.error(conflicts.map((c) => c.message).join(' '), { duration: 8000 })
        }
      } else {
        toast.error(e instanceof Error ? e.message : 'No fue posible actualizar el horario.')
      }
    }
  }

  const describe = (s: Slot) => `${WEEKDAYS[s.weekday]} ${s.start_time}`
  const slotOf = (b: ScheduleBlock): Slot => ({ weekday: b.weekday, start_time: b.start_time, end_time: b.end_time })

  const onDragEnd = (event: DragEndEvent) => {
    const item = active
    setActive(null)
    const cell = event.over?.data.current as CellData | undefined
    if (!item || !cell || !index || !data) return
    const status = cellStatus(item, cell, index)
    if (status === null) {
      toast.info(item.kind === 'pending' ? 'Suelte la asignatura en la fila de su grupo.' : 'Mueva la clase dentro de su misma fila (para cambiar el docente use la asignación del grupo).')
      return
    }
    if (status === 'self') return
    if (status === 'blocked') {
      toast.error('En esa hora el docente o el grupo ya tienen otra clase.')
      return
    }
    const slot: Slot = { weekday: cell.weekday, start_time: cell.period.start_time, end_time: cell.period.end_time }

    if (item.kind === 'pending') {
      const p = item.pending
      void attempt(async (o) => {
        const created = await create.mutateAsync({ subject_offering_id: p.offering_id, classroom_id: groupsById.get(p.group_id)?.classroom?.id ?? null, ...slot, ...o })
        toast.success(`${p.subject.name} programada el ${describe(slot)}`, { action: { label: 'Deshacer', onClick: () => remove.mutate(created.id) } })
      })
      return
    }

    const b = item.block
    if (status === 'swap') {
      const own = item.row === 'group' ? b.group?.id : b.teacher?.id
      const map = item.row === 'group' ? index.byGroup : index.byTeacher
      const partner = (map.get(cellKey(own, cell.weekday, cell.period.sequence)) ?? []).find((x) => x.id !== b.id)
      if (!partner) return
      void attempt(async (o) => {
        await swap.mutateAsync({ firstId: b.id, secondId: partner.id, ...o })
        toast.success(`Intercambiadas ${b.subject.code} (${b.group?.code}) y ${partner.subject.code} (${partner.group?.code})`, {
          action: { label: 'Deshacer', onClick: () => void attempt(async () => void (await swap.mutateAsync({ firstId: b.id, secondId: partner.id }))) },
        })
      })
      return
    }

    const before = slotOf(b)
    void attempt(async (o) => {
      await move.mutateAsync({ id: b.id, slot, ...o })
      toast.success(`${b.subject.name} (${b.group?.code}) movida a ${describe(slot)}`, {
        action: { label: 'Deshacer', onClick: () => void attempt(async (u) => void (await move.mutateAsync({ id: b.id, slot: before, ...u }))) },
      })
    })
  }

  const totalPending = data?.pending.reduce((s, p) => s + p.remaining, 0) ?? 0

  return (
    <div className="space-y-4">
      <PageHeader
        title="Horario general"
        description={data ? `${data.period.name} · Jornada ${data.shift.name.toLowerCase()} · ${data.groups.length} grupos · ${data.teachers.length} docentes` : 'Horario de todo el colegio por jornada.'}
        actions={<Button asChild variant="outline"><Link to="/horarios"><CalendarDays /> Horario por grupo, docente o aula</Link></Button>}
      />

      <div className="flex flex-col gap-2 md:flex-row md:flex-wrap md:items-center">
        <Select value={effectivePeriod ? String(effectivePeriod) : ''} onValueChange={(v) => setPeriodId(Number(v))}>
          <SelectTrigger className="md:w-56" aria-label="Periodo académico"><SelectValue placeholder="Periodo" /></SelectTrigger>
          <SelectContent>{catalog.data?.academic_periods.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name} · {p.status_label}</SelectItem>)}</SelectContent>
        </Select>
        <Select value={data ? String(data.shift.id) : ''} onValueChange={(v) => setShiftId(Number(v))}>
          <SelectTrigger className="md:w-40" aria-label="Jornada"><SelectValue placeholder="Jornada" /></SelectTrigger>
          <SelectContent>{data?.shifts.map((s) => <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>)}</SelectContent>
        </Select>
        <div role="radiogroup" aria-label="Filas visibles" className="bg-muted inline-flex rounded-lg p-1">
          {([['both', 'Docentes y grupos'], ['teachers', 'Docentes'], ['groups', 'Grupos']] as const).map(([v, label]) => (
            <button key={v} role="radio" aria-checked={show === v} onClick={() => setShow(v)}
              className={cn('rounded-md px-3 py-1 text-sm font-medium transition', show === v ? 'bg-background shadow-xs' : 'text-muted-foreground hover:text-foreground')}>
              {label}
            </button>
          ))}
        </div>
        {busy && <span className="text-muted-foreground flex items-center gap-1.5 text-sm"><Loader2 className="size-4 animate-spin" /> Guardando…</span>}
        {data?.period.is_closed && <Badge variant="secondary">Periodo cerrado: solo consulta</Badge>}
      </div>

      {query.isError ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : !data || !index ? (
        <Skeleton className="h-[32rem] rounded-xl" />
      ) : data.groups.length === 0 ? (
        <EmptyState title={`No hay grupos en la jornada ${data.shift.name.toLowerCase()} de este periodo`} />
      ) : (
        <DndContext
          sensors={sensors}
          onDragStart={(e: DragStartEvent) => setActive(e.active.data.current as DragItem)}
          onDragEnd={onDragEnd}
          onDragCancel={() => setActive(null)}
          accessibility={{
            screenReaderInstructions: { draggable: 'Para mover una clase presione espacio, use las flechas para elegir la celda y presione espacio otra vez para soltarla. Escape cancela.' },
            announcements: {
              onDragStart: () => 'Clase tomada.',
              onDragOver: ({ over }) => (over ? `Sobre ${WEEKDAYS[(over.data.current as CellData).weekday]} a las ${(over.data.current as CellData).period.start_time}.` : 'Fuera del horario.'),
              onDragEnd: ({ over }) => (over ? 'Clase soltada.' : 'Movimiento cancelado.'),
              onDragCancel: () => 'Movimiento cancelado.',
            },
          }}
        >
          <section aria-label="Horas sin programar" className="bg-card rounded-lg border p-3">
            {totalPending === 0 ? (
              <p className="text-success flex items-center gap-2 text-sm font-medium"><CheckCircle2 className="size-4" /> Todas las asignaturas de esta jornada tienen su horario completo.</p>
            ) : (
              <div className="grid gap-2">
                <p className="flex items-center gap-2 text-sm font-medium">
                  <AlertTriangle className="text-warning size-4" /> {totalPending} horas clase sin programar
                  {canEdit && <span className="text-muted-foreground font-normal">· arrástrelas a la fila de su grupo</span>}
                </p>
                <div className="flex flex-wrap gap-1.5">
                  {[...pendingByGroup.entries()].flatMap(([gid, items]) => items.map((p) => <PendingChip key={p.offering_id} item={p} groupCode={groupsById.get(gid)?.code ?? ''} canEdit={canEdit} />))}
                </div>
              </div>
            )}
          </section>

          <MasterGrid
            data={data}
            index={index}
            active={active}
            canEdit={canEdit}
            show={{ teachers: show !== 'groups', groups: show !== 'teachers' }}
            highlightTeacherId={active?.kind === 'block' ? active.block.teacher?.id : active?.kind === 'pending' ? active.pending.teacher_id : null}
          />
          <DragOverlay dropAnimation={null}>{active ? <DragPreview item={active} /> : null}</DragOverlay>

          <p className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
            {canEdit && <span>Arrastre una clase a una celda libre para moverla, o sobre otra clase de la misma fila para intercambiarlas.</span>}
            <span className="inline-flex items-center gap-1"><span className="inline-block size-3 rounded-sm" style={{ backgroundImage: 'repeating-linear-gradient(135deg, transparent 0 2px, color-mix(in oklch, var(--destructive) 35%, transparent) 2px 3px)' }} /> Docente no disponible</span>
            <span className="inline-flex items-center gap-1"><span className="outline-warning inline-block size-3 rounded-sm outline-2 outline-dashed" /> Sin docente asignado</span>
            <span className="inline-flex items-center gap-1"><ShieldAlert className="text-warning size-3" /> Excepción autorizada</span>
          </p>
        </DndContext>
      )}

      <OverrideDialog request={override} onClose={() => setOverride(null)} />
    </div>
  )
}

function OverrideDialog({ request, onClose }: { request: { conflicts: ScheduleConflict[]; retry: (reason: string) => Promise<void> } | null; onClose: () => void }) {
  const [reason, setReason] = useState('')
  const [saving, setSaving] = useState(false)
  const confirm = async () => {
    if (!request) return
    setSaving(true)
    await request.retry(reason.trim())
    setSaving(false)
    setReason('')
    onClose()
  }
  return (
    <Dialog open={!!request} onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Autorizar excepción</DialogTitle>
          <DialogDescription>El cambio tiene conflictos que se pueden autorizar. El motivo queda en la auditoría.</DialogDescription>
        </DialogHeader>
        <ul className="grid gap-2">
          {request?.conflicts.map((c, i) => (
            <li key={i} className="border-warning/40 bg-warning/10 flex gap-2 rounded-md border px-3 py-2 text-sm"><AlertTriangle className="text-warning mt-0.5 size-4 shrink-0" />{c.message}</li>
          ))}
        </ul>
        <div className="grid gap-1.5">
          <Label htmlFor="master-override-reason">Motivo</Label>
          <Textarea id="master-override-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="p. ej. Actividad conjunta en el polideportivo" />
          {reason && reason.trim().length < 10 && <p className="text-destructive text-xs">Mínimo 10 caracteres.</p>}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={confirm} disabled={saving || reason.trim().length < 10}>{saving && <Loader2 className="animate-spin" />} Autorizar y guardar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
