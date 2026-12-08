import { useMemo, useRef } from 'react'
import { MoreVertical, Pencil, Send, Trash2 } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { cn } from '@/lib/utils'
import { CATEGORY_LABELS, cellKey, effectiveScore, formatScore, formatWeight, levelOf, levelTone, parseScore, passes, periodScore, roundScore, validationError } from './grade-logic'
import type { Assessment, Gradebook } from './types'

interface Props {
  book: Gradebook
  drafts: Record<string, string>
  onDraft: (key: string, value: string) => void
  onEditAssessment: (a: Assessment) => void
  onDeleteAssessment: (a: Assessment) => void
  onRequestChange: (sseId: number, a: Assessment) => void
}

/**
 * Planilla tipo hoja de cálculo: estudiantes × actividades. Enter/↓/↑ se mueven en la columna y
 * ←/→ entre actividades cuando el cursor está en el borde del texto. La nota del corte se recalcula
 * mientras se digita con la misma fórmula del servidor.
 */
export function GradebookGrid({ book, drafts, onDraft, onEditAssessment, onDeleteAssessment, onRequestChange }: Props) {
  const tableRef = useRef<HTMLTableElement>(null)
  const { assessments, scale, students } = book
  const editable = book.can_edit
  const weights = useMemo(() => Object.fromEntries(assessments.map((a) => [a.id, a.weight])), [assessments])

  const rows = useMemo(
    () =>
      students.map((s) => {
        const scores: Record<number, number | null | undefined> = {}
        for (const a of assessments) {
          const v = effectiveScore(book, drafts, s.sse_id, a.id)
          scores[a.id] = v === undefined ? null : v
        }
        const result = periodScore(weights, scores, scale)
        return { ...s, live: { ...result, level: levelOf(result.score, scale), passes: passes(result.score, scale) } }
      }),
    [students, assessments, book, drafts, weights, scale],
  )

  const averages = useMemo(
    () =>
      assessments.map((a) => {
        const vals = rows.map((r) => effectiveScore(book, drafts, r.sse_id, a.id)).filter((v): v is number => typeof v === 'number')
        return vals.length ? roundScore(vals.reduce((x, y) => x + y, 0) / vals.length, scale) : null
      }),
    [rows, assessments, book, drafts, scale],
  )

  const focusCell = (r: number, c: number) => {
    const el = tableRef.current?.querySelector<HTMLInputElement>(`[data-cell="${r}-${c}"]`)
    if (el) {
      el.focus()
      el.select()
    }
  }

  const onKeyDown = (e: React.KeyboardEvent<HTMLInputElement>, r: number, c: number) => {
    const input = e.currentTarget
    const atStart = input.selectionStart === 0 && input.selectionEnd === 0
    const atEnd = input.selectionStart === input.value.length
    const allSelected = input.selectionStart === 0 && input.selectionEnd === input.value.length
    if (e.key === 'Enter' || e.key === 'ArrowDown') {
      e.preventDefault()
      focusCell(e.shiftKey && e.key === 'Enter' ? r - 1 : r + 1, c)
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      focusCell(r - 1, c)
    } else if (e.key === 'ArrowLeft' && (atStart || allSelected)) {
      e.preventDefault()
      focusCell(r, c - 1)
    } else if (e.key === 'ArrowRight' && (atEnd || allSelected)) {
      e.preventDefault()
      focusCell(r, c + 1)
    } else if (e.key === 'Escape') {
      const k = cellKey(rows[r].sse_id, assessments[c].id)
      if (k in drafts) onDraft(k, formatScore(rows[r].grades[assessments[c].id]?.score ?? null, scale.decimals))
    }
  }

  return (
    <div className="overflow-auto rounded-lg border" style={{ maxHeight: 'calc(100vh - 16rem)' }}>
      <table ref={tableRef} className="w-full border-separate border-spacing-0 text-sm" aria-label="Planilla de calificaciones">
        <thead className="bg-muted sticky top-0 z-20">
          <tr>
            <th scope="col" className="bg-muted sticky left-0 z-30 min-w-64 border-r border-b px-3 py-2 text-left font-medium">
              Estudiante
            </th>
            {assessments.map((a) => (
              <th key={a.id} scope="col" className="min-w-28 border-r border-b px-2 py-1.5 text-left align-top font-medium" data-assessment={a.id}>
                <div className="flex items-start justify-between gap-1">
                  <div className="min-w-0">
                    <div className="line-clamp-2 leading-tight" title={a.title}>
                      {a.title}
                    </div>
                    <div className="text-muted-foreground mt-0.5 flex items-center gap-1 text-xs font-normal">
                      <span className="tabular-nums">{formatWeight(a.weight)}</span>
                      {a.category && <span>· {CATEGORY_LABELS[a.category]}</span>}
                    </div>
                  </div>
                  {editable && (
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" className="-mr-1 size-6" aria-label={`Opciones de ${a.title}`}>
                          <MoreVertical className="size-3.5" />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuItem onSelect={() => onEditAssessment(a)}>
                          <Pencil /> Editar
                        </DropdownMenuItem>
                        <DropdownMenuItem onSelect={() => onDeleteAssessment(a)} className="text-destructive">
                          <Trash2 /> Eliminar
                        </DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>
                  )}
                </div>
              </th>
            ))}
            <th scope="col" className="bg-muted sticky right-0 z-30 min-w-36 border-b border-l px-3 py-2 text-left font-medium">
              Nota del corte
            </th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row, r) => (
            <tr key={row.sse_id} className="group" data-student={row.student.code}>
              <th scope="row" className="bg-background group-hover:bg-muted/40 sticky left-0 z-10 border-r border-b px-3 py-1.5 text-left font-normal">
                <div className="flex items-baseline gap-2">
                  <span className="text-muted-foreground w-5 shrink-0 text-right text-xs tabular-nums">{r + 1}</span>
                  <span className="truncate">{row.student.name}</span>
                </div>
              </th>
              {assessments.map((a, c) => {
                const k = cellKey(row.sse_id, a.id)
                const saved = row.grades[a.id]?.score ?? null
                const isDraft = k in drafts
                const raw = isDraft ? drafts[k] : formatScore(saved, scale.decimals)
                const parsed = isDraft ? parseScore(raw) : saved
                const error = parsed === undefined ? 'Ingrese un número.' : parsed !== null ? validationError(parsed, scale) : null
                const changed = isDraft && !error && parsed !== saved
                const low = typeof parsed === 'number' && !error && parsed < scale.passing_score
                return (
                  <td key={a.id} className={cn('border-r border-b p-0', changed && 'bg-primary/5')}>
                    {editable ? (
                      <input
                        data-cell={`${r}-${c}`}
                        aria-label={`${a.title} · ${row.student.name}`}
                        aria-invalid={!!error}
                        title={error ?? undefined}
                        inputMode="decimal"
                        autoComplete="off"
                        value={raw}
                        onChange={(e) => onDraft(k, e.target.value)}
                        onKeyDown={(e) => onKeyDown(e, r, c)}
                        onFocus={(e) => e.currentTarget.select()}
                        onBlur={() => {
                          if (isDraft && typeof parsed === 'number' && !error) onDraft(k, formatScore(parsed, scale.decimals))
                        }}
                        className={cn(
                          'h-9 w-full bg-transparent px-2 text-center tabular-nums outline-none focus:ring-primary focus:ring-2 focus:ring-inset',
                          low && 'text-destructive',
                          error && 'bg-destructive/10 ring-destructive ring-2 ring-inset',
                        )}
                      />
                    ) : (
                      <div className="flex h-9 items-center justify-center gap-1 px-2 tabular-nums">
                        <span className={cn(low && 'text-destructive')}>{formatScore(saved, scale.decimals) || <span className="text-muted-foreground">—</span>}</span>
                        {book.can_request_change && (
                          <Button
                            variant="ghost"
                            size="icon"
                            className="size-6 opacity-0 group-hover:opacity-100 focus-visible:opacity-100"
                            aria-label={`Solicitar cambio: ${a.title} · ${row.student.name}`}
                            onClick={() => onRequestChange(row.sse_id, a)}
                          >
                            <Send className="size-3" />
                          </Button>
                        )}
                      </div>
                    )}
                  </td>
                )
              })}
              <td className="bg-background group-hover:bg-muted/40 sticky right-0 z-10 border-b border-l px-3 py-1.5" data-testid="period-score">
                <div className="flex items-center gap-2">
                  <span className={cn('w-8 text-right font-semibold tabular-nums', row.live.passes === false && 'text-destructive')}>{formatScore(row.live.score, scale.decimals) || '—'}</span>
                  {row.live.level && <Badge className={cn('border-transparent', levelTone(row.live.level))}>{row.live.level}</Badge>}
                  {row.live.score !== null && !row.live.complete && (
                    <span className="text-muted-foreground text-xs" title={`Calculada con ${row.live.graded_weight} % de las actividades`}>
                      parcial
                    </span>
                  )}
                </div>
              </td>
            </tr>
          ))}
        </tbody>
        <tfoot className="bg-muted sticky bottom-0 z-20">
          <tr>
            <th scope="row" className="bg-muted sticky left-0 z-30 border-r px-3 py-2 text-left font-medium">
              Promedio del grupo
            </th>
            {averages.map((v, i) => (
              <td key={assessments[i].id} className="border-r px-2 py-2 text-center font-medium tabular-nums">
                {formatScore(v, scale.decimals) || '—'}
              </td>
            ))}
            <td className="bg-muted sticky right-0 z-30 border-l px-3 py-2 font-medium tabular-nums">
              {(() => {
                const vals = rows.map((r) => r.live.score).filter((v): v is number => v !== null)
                return vals.length ? formatScore(roundScore(vals.reduce((a, b) => a + b, 0) / vals.length, scale), scale.decimals) : '—'
              })()}
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  )
}
