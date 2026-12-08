import { memo, type CSSProperties, type ReactNode } from 'react'
import { useDraggable, useDroppable } from '@dnd-kit/core'
import { ShieldAlert } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { MasterSchedule, ScheduleBlock } from '@/types/api'
import { cellColor } from './colors'
import { cellKey, cellStatus, type CellData, type CellStatus, type DragItem, type GridIndex, type RowKind } from './master-logic'
import { WEEKDAYS, WEEKDAYS_SHORT } from './time'

const CELL_W = '3.4rem'

const STATUS_CLASS: Record<CellStatus, string> = {
  self: 'ring-2 ring-inset ring-primary/60',
  free: 'bg-success/15 ring-1 ring-inset ring-success/40',
  swap: 'ring-2 ring-inset ring-primary',
  warn: 'bg-warning/20 ring-1 ring-inset ring-warning/60',
  blocked: 'bg-destructive/10 cursor-not-allowed',
}

const HATCH: CSSProperties = {
  backgroundImage: 'repeating-linear-gradient(135deg, transparent 0 5px, color-mix(in oklch, var(--destructive) 22%, transparent) 5px 7px)',
}

const Cell = memo(function Cell({ id, data, status, hatched, firstOfDay, disabled, children }: {
  id: string
  data: CellData
  status: CellStatus | null
  hatched: boolean
  firstOfDay: boolean
  disabled: boolean
  children?: ReactNode
}) {
  const { setNodeRef, isOver } = useDroppable({ id, data, disabled })
  return (
    <div
      ref={setNodeRef}
      data-cell={id}
      data-status={status ?? undefined}
      className={cn(
        'relative border-b border-border/60 p-0.5 transition-colors',
        firstOfDay ? 'border-l-2 border-l-border' : 'border-l border-l-border/50',
        status && STATUS_CLASS[status],
        isOver && status && status !== 'blocked' && 'bg-primary/15',
      )}
      style={hatched ? HATCH : undefined}
    >
      {children}
    </div>
  )
})

function BlockChip({ block, row, canEdit, dimmed }: { block: ScheduleBlock; row: RowKind; canEdit: boolean; dimmed: boolean }) {
  const { attributes, listeners, setNodeRef, isDragging } = useDraggable({
    id: `block:${block.id}:${row}`,
    data: { kind: 'block', block, row } satisfies DragItem,
    disabled: !canEdit,
  })
  const label = row === 'teacher' ? (block.group?.code ?? '—') : block.subject.code
  const seed = row === 'teacher' ? (block.group?.id ?? 0) : block.subject.id
  const title = `${block.subject.name} · ${block.group?.code ?? ''} · ${block.teacher?.name ?? 'Sin docente'}${block.classroom ? ` · ${block.classroom.name}` : ''} · ${WEEKDAYS[block.weekday]} ${block.start_time}–${block.end_time}`
  return (
    <button
      ref={setNodeRef}
      type="button"
      data-slot="master-block"
      data-block-id={block.id}
      title={title}
      aria-label={title}
      {...listeners}
      {...attributes}
      className={cn(
        'text-foreground flex h-full w-full items-center justify-center rounded-[5px] text-[11px] leading-none font-semibold tabular-nums select-none',
        canEdit ? 'cursor-grab active:cursor-grabbing' : 'cursor-default',
        (isDragging || dimmed) && 'opacity-35',
        row === 'group' && !block.teacher && 'outline-warning outline-2 -outline-offset-2 outline-dashed',
      )}
      style={{ background: cellColor(seed), touchAction: 'none' }}
    >
      {label}
      {block.is_override && <ShieldAlert className="text-warning absolute top-0.5 right-0.5 size-2.5" aria-hidden />}
    </button>
  )
}

export function DragPreview({ item }: { item: DragItem }) {
  const label = item.kind === 'pending' ? item.pending.subject.code : item.row === 'teacher' ? item.block.group?.code : item.block.subject.code
  const seed = item.kind === 'pending' ? item.pending.subject.id : item.row === 'teacher' ? (item.block.group?.id ?? 0) : item.block.subject.id
  return (
    <div className="text-foreground flex h-10 w-14 items-center justify-center rounded-md text-xs font-bold shadow-lg ring-2 ring-primary" style={{ background: cellColor(seed) }}>
      {label}
    </div>
  )
}

interface GridProps {
  data: MasterSchedule
  index: GridIndex
  active: DragItem | null
  canEdit: boolean
  show: { teachers: boolean; groups: boolean }
  highlightTeacherId?: number | null
}

export function MasterGrid({ data, index, active, canEdit, show, highlightTeacherId }: GridProps) {
  const periods = data.class_periods
  const cols = data.days.length * periods.length
  const template = `minmax(8.5rem, 10rem) repeat(${cols}, ${CELL_W})`

  const row = (kind: RowKind, id: number, label: ReactNode, sub?: string) => (
    <div key={`${kind}-${id}`} className="contents" role="row">
      <div role="rowheader" className={cn('bg-card sticky left-0 z-10 flex flex-col justify-center border-r border-b px-2 py-1', highlightTeacherId === id && kind === 'teacher' && 'bg-primary/10')}>
        <span className="truncate text-xs leading-tight font-semibold uppercase" title={typeof label === 'string' ? label : undefined}>{label}</span>
        {sub && <span className="text-muted-foreground truncate text-[10px]">{sub}</span>}
      </div>
      {data.days.flatMap((day) =>
        periods.map((p) => {
          const cellId = `${kind}:${id}:${day}:${p.sequence}`
          const cell: CellData = { row: kind, rowId: id, weekday: day, period: p }
          const blocks = (kind === 'group' ? index.byGroup : index.byTeacher).get(cellKey(id, day, p.sequence)) ?? []
          const status = active ? cellStatus(active, cell, index) : null
          return (
            <Cell key={cellId} id={cellId} data={cell} status={status} firstOfDay={p.sequence === periods[0].sequence}
              hatched={kind === 'teacher' && index.unavailable(id, day, p)} disabled={!canEdit}>
              {blocks.length > 1 ? (
                <div className="grid h-full grid-cols-2 gap-px">{blocks.map((b) => <BlockChip key={b.id} block={b} row={kind} canEdit={canEdit} dimmed={status === 'blocked'} />)}</div>
              ) : blocks[0] ? (
                // Mientras se arrastra, las clases con las que no se puede intercambiar se atenúan.
                <BlockChip block={blocks[0]} row={kind} canEdit={canEdit} dimmed={status === 'blocked'} />
              ) : null}
            </Cell>
          )
        }),
      )}
    </div>
  )

  const section = (title: string, count: number) => (
    <div className="bg-muted/60 sticky left-0 z-10 col-span-full border-b px-2 py-1 text-[11px] font-semibold tracking-wider uppercase" role="row">
      <span className="sticky left-2">{title} · {count}</span>
    </div>
  )

  return (
    <div className="bg-card max-h-[calc(100dvh-15rem)] min-h-80 overflow-auto rounded-lg border" role="grid" aria-label={`Horario general · jornada ${data.shift.name}`}>
      <div className="grid w-max" style={{ gridTemplateColumns: template }}>
        {/* Encabezado: días y horas clase */}
        <div className="bg-card sticky top-0 left-0 z-30 row-span-2 border-r border-b" />
        {data.days.map((d) => (
          <div key={d} className="bg-card sticky top-0 z-20 border-b border-l-2 border-l-border py-1 text-center text-xs font-semibold" style={{ gridColumn: `span ${periods.length}` }}>
            <span className="hidden md:inline">{WEEKDAYS[d]}</span><span className="md:hidden">{WEEKDAYS_SHORT[d]}</span>
          </div>
        ))}
        {data.days.flatMap((d) =>
          periods.map((p) => (
            <div key={`${d}-${p.sequence}`} className={cn('bg-card text-muted-foreground sticky top-[1.6rem] z-20 border-b py-0.5 text-center text-[10px] tabular-nums', p.sequence === periods[0].sequence ? 'border-l-2 border-l-border' : 'border-l border-l-border/50')}>
              {p.start_time}
            </div>
          )),
        )}

        {show.teachers && section('Docentes', data.teachers.length)}
        {show.teachers && data.teachers.map((t) => row('teacher', t.id, t.short_name, undefined))}
        {show.groups && section('Grupos', data.groups.length)}
        {show.groups && data.groups.map((g) => row('group', g.id, g.code, g.level))}
      </div>
    </div>
  )
}
