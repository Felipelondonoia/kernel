import type { CSSProperties } from 'react'
import { ShieldAlert } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { AvailabilityBlock, ScheduleBlock, ScheduleView } from '@/types/api'
import { WEEKDAYS, WEEKDAYS_SHORT, toMinutes, toTime } from './time'

const PX_PER_MIN = 1.15
/** Paleta por asignatura (clases estáticas para que Tailwind las genere). */
const TONES = [
  'bg-chart-1/12 border-chart-1 [--tone:var(--chart-1)]',
  'bg-chart-2/14 border-chart-2 [--tone:var(--chart-2)]',
  'bg-chart-3/16 border-chart-3 [--tone:var(--chart-3)]',
  'bg-chart-4/12 border-chart-4 [--tone:var(--chart-4)]',
  'bg-chart-5/14 border-chart-5 [--tone:var(--chart-5)]',
]

/**
 * Reparte en carriles los bloques que se superponen (p. ej. una excepción de aula autorizada)
 * para que queden lado a lado en vez de encimados.
 */
function layoutLanes(blocks: ScheduleBlock[]): Map<number, { lane: number; lanes: number }> {
  const sorted = [...blocks].sort((a, b) => toMinutes(a.start_time) - toMinutes(b.start_time) || toMinutes(b.end_time) - toMinutes(a.end_time))
  const out = new Map<number, { lane: number; lanes: number }>()
  let cluster: ScheduleBlock[] = []
  let laneEnds: number[] = []
  let clusterEnd = -1
  const flush = () => {
    for (const b of cluster) out.set(b.id, { lane: out.get(b.id)!.lane, lanes: laneEnds.length })
    cluster = []
    laneEnds = []
  }
  for (const b of sorted) {
    const start = toMinutes(b.start_time)
    if (start >= clusterEnd) flush()
    let lane = laneEnds.findIndex((end) => end <= start)
    if (lane === -1) lane = laneEnds.push(0) - 1
    laneEnds[lane] = toMinutes(b.end_time)
    out.set(b.id, { lane, lanes: 1 })
    cluster.push(b)
    clusterEnd = Math.max(clusterEnd, toMinutes(b.end_time))
  }
  flush()
  return out
}

interface Props {
  blocks: ScheduleBlock[]
  view: ScheduleView
  window: { start: string; end: string }
  availability?: AvailabilityBlock[] | null
  onBlockClick?: (block: ScheduleBlock) => void
  onEmptyClick?: (weekday: number, time: string) => void
}

/** Horario semanal a escala: cada bloque ocupa la altura proporcional a su duración. */
export function WeeklyTimetable({ blocks, view, window, availability, onBlockClick, onEmptyClick }: Props) {
  const start = Math.floor(toMinutes(window.start) / 30) * 30
  const end = Math.ceil(toMinutes(window.end) / 30) * 30
  const height = (end - start) * PX_PER_MIN
  const days = blocks.some((b) => b.weekday === 6) ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5]
  const hours = Array.from({ length: Math.floor((end - start) / 60) + 1 }, (_, i) => Math.ceil(start / 60) * 60 + i * 60).filter((m) => m <= end)
  const y = (t: string) => (toMinutes(t) - start) * PX_PER_MIN

  /** Tramos del día fuera de la disponibilidad del docente (se sombrean). */
  const unavailable = (day: number): [number, number][] => {
    if (!availability || availability.length === 0) return []
    const free = availability.filter((a) => a.weekday === day).map((a) => [toMinutes(a.start_time), toMinutes(a.end_time)] as [number, number]).sort((a, b) => a[0] - b[0])
    const out: [number, number][] = []
    let cursor = start
    for (const [s, e] of free) {
      if (s > cursor) out.push([cursor, Math.min(s, end)])
      cursor = Math.max(cursor, e)
    }
    if (cursor < end) out.push([cursor, end])
    return out
  }

  const secondary = (b: ScheduleBlock) =>
    view === 'group' ? (b.teacher?.name ?? null) : view === 'teacher' ? [b.group?.code, b.classroom?.name].filter(Boolean).join(' · ') : [b.group?.code, b.teacher?.name].filter(Boolean).join(' · ')

  return (
    <div className="overflow-x-auto rounded-lg border">
      <div className="grid min-w-[44rem]" style={{ gridTemplateColumns: `3.5rem repeat(${days.length}, minmax(0, 1fr))` }}>
        <div className="bg-muted/40 border-b" />
        {days.map((d) => (
          <div key={d} className="bg-muted/40 border-b border-l px-2 py-2 text-center text-xs font-semibold tracking-wide uppercase">
            <span className="hidden sm:inline">{WEEKDAYS[d]}</span>
            <span className="sm:hidden">{WEEKDAYS_SHORT[d]}</span>
          </div>
        ))}

        <div className="relative" style={{ height }}>
          {hours.map((m) => (
            <span key={m} className="text-muted-foreground absolute right-1.5 -translate-y-1/2 text-[11px] tabular-nums" style={{ top: (m - start) * PX_PER_MIN }}>
              {toTime(m)}
            </span>
          ))}
        </div>

        {days.map((day) => (
          <div
            key={day}
            className={cn('relative border-l', onEmptyClick && 'cursor-copy')}
            style={{ height }}
            onClick={(e) => {
              if (!onEmptyClick || e.target !== e.currentTarget) return
              const rect = e.currentTarget.getBoundingClientRect()
              const minute = start + Math.round((e.clientY - rect.top) / PX_PER_MIN / 5) * 5
              onEmptyClick(day, toTime(Math.max(start, Math.min(minute, end - 55))))
            }}
            aria-label={`${WEEKDAYS[day]}`}
          >
            {hours.map((m) => (
              <div key={m} className="border-border/70 pointer-events-none absolute inset-x-0 border-t" style={{ top: (m - start) * PX_PER_MIN }} />
            ))}
            {unavailable(day).map(([s, e]) => (
              <div
                key={s}
                title="Fuera de la disponibilidad del docente"
                className="pointer-events-none absolute inset-x-0"
                style={{ top: (s - start) * PX_PER_MIN, height: (e - s) * PX_PER_MIN, background: 'repeating-linear-gradient(135deg, transparent 0 6px, color-mix(in oklch, var(--muted-foreground) 14%, transparent) 6px 7px)' }}
              />
            ))}
            {(() => {
              const dayBlocks = blocks.filter((b) => b.weekday === day)
              const lanes = layoutLanes(dayBlocks)
              return dayBlocks.map((b) => {
                const { lane, lanes: n } = lanes.get(b.id) ?? { lane: 0, lanes: 1 }
                const top = y(b.start_time)
                const h = Math.max(y(b.end_time) - top, 22)
                const sub = secondary(b)
                const Comp = onBlockClick ? 'button' : 'div'
                return (
                  <Comp
                    key={b.id}
                    data-slot="schedule-block"
                    data-override={b.is_override || undefined}
                    type={onBlockClick ? 'button' : undefined}
                    onClick={onBlockClick ? () => onBlockClick(b) : undefined}
                    className={cn(
                      'absolute flex flex-col overflow-hidden rounded-md border-l-[3px] px-1.5 py-1 text-left text-[11px] leading-tight shadow-xs',
                      TONES[b.subject.id % TONES.length],
                      onBlockClick && 'focus-visible:ring-ring cursor-pointer transition hover:brightness-95 focus-visible:ring-2 focus-visible:outline-none',
                    )}
                    style={{ top: top + 1, height: h - 2, left: `calc(${(lane / n) * 100}% + 4px)`, width: `calc(${100 / n}% - 8px)` } as CSSProperties}
                    aria-label={`${b.subject.name}, ${WEEKDAYS[b.weekday]} de ${b.start_time} a ${b.end_time}${sub ? `, ${sub}` : ''}`}
                  >
                    <span className="flex items-center gap-1 font-semibold">
                      <span className="truncate">{b.subject.name}</span>
                      {b.is_override && (
                        <>
                          <ShieldAlert className="text-warning size-3 shrink-0" aria-hidden />
                          <span className="sr-only">Excepción autorizada: {b.override_reason}</span>
                        </>
                      )}
                    </span>
                    {h > 34 && (
                      <span className={cn('truncate', view === 'group' && !b.teacher ? 'text-warning font-medium' : 'text-muted-foreground')}>
                        {view === 'group' && !b.teacher ? 'Sin docente' : sub}
                      </span>
                    )}
                    {h > 50 && <span className="text-muted-foreground tabular-nums">{b.start_time}–{b.end_time}</span>}
                  </Comp>
                )
              })
            })()}
          </div>
        ))}
      </div>
    </div>
  )
}
