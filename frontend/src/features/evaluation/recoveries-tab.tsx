import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { Loader2, Pencil, Search, Settings2, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { formatScore, parseScore, validationError } from '@/features/grades/grade-logic'
import { useRecoveries, useRecoveryActions } from './api'
import { formatDate } from './logic'
import { ScoreBadge } from './rubric-tab'
import type { RecoveriesOverview, RecoveryRow } from './types'

type Dlg = { kind: 'assign' | 'edit' | 'grade'; row: RecoveryRow } | null

/** Recuperaciones de los cortes cerrados: quién tiene desempeño bajo, su actividad de apoyo y la nota resultante. */
export function RecoveriesTab() {
  const [params, setParams] = useSearchParams()
  const corte = params.get('corte') ? Number(params.get('corte')) : undefined
  const status = params.get('estado') ?? ''
  const [search, setSearch] = useState('')
  const query = useRecoveries({ assessment_period_id: corte, status, search })
  const actions = useRecoveryActions()
  const [dlg, setDlg] = useState<Dlg>(null)
  const [ruleOpen, setRuleOpen] = useState(false)
  const set = (k: string, v: string) => setParams((p) => { const n = new URLSearchParams(p); if (v) n.set(k, v); else n.delete(k); return n }, { replace: true })

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-64 w-full" />
  const d = query.data
  const closed = d.assessment_periods.filter((p) => p.status === 'closed')
  const cap = d.rule.recovery_cap
  const cards = [
    { key: 'eligible', label: 'Sin recuperación asignada', value: d.counts.eligible },
    { key: 'pending', label: 'Pendientes de calificar', value: d.counts.pending },
    { key: 'graded', label: 'Calificadas', value: d.counts.graded, extra: `${d.counts.passed} aprobaron` },
  ]

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div role="tablist" aria-label="Cortes cerrados" className="bg-muted inline-flex flex-wrap gap-1 rounded-lg p-1">
          {closed.map((p) => (
            <button key={p.id} role="tab" aria-selected={p.id === d.assessment_period_id} onClick={() => set('corte', String(p.id))}
              className={cn('rounded-md px-3 py-1.5 text-sm', p.id === d.assessment_period_id ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
              {p.name}
            </button>
          ))}
        </div>
        <div className="text-muted-foreground flex items-center gap-2 text-sm">
          Regla: la nota del corte queda en la mayor entre la original y la recuperación{cap !== null ? `, con tope de ${formatScore(cap, d.scale.decimals)}` : ', sin tope'}.
          {d.can_configure && <Button variant="ghost" size="sm" onClick={() => setRuleOpen(true)} aria-label="Cambiar la regla de recuperación"><Settings2 /> Cambiar</Button>}
        </div>
      </div>

      {closed.length === 0 ? (
        <Card><EmptyState title="Aún no hay cortes cerrados" description="Las recuperaciones se asignan cuando coordinación cierra un corte y se publican las notas." /></Card>
      ) : (
        <>
          <div className="grid gap-2 sm:grid-cols-3">
            {cards.map((c) => (
              <button key={c.key} type="button" aria-pressed={status === c.key} onClick={() => set('estado', status === c.key ? '' : c.key)}
                className={cn('rounded-lg border p-3 text-left transition-colors', status === c.key ? 'border-primary bg-primary/5' : 'hover:bg-muted/50')}>
                <div className="text-2xl font-semibold tabular-nums">{c.value}</div>
                <div className="text-muted-foreground text-xs">{c.label}{c.extra && ` · ${c.extra}`}</div>
              </button>
            ))}
          </div>
          <div className="relative max-w-sm">
            <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
            <Input aria-label="Buscar estudiante o asignatura" placeholder="Buscar estudiante, asignatura o grupo" value={search} onChange={(e) => setSearch(e.target.value)} className="pl-8" />
          </div>
          <Card className="py-0">
            <CardContent className="p-0">
              <table className="w-full text-sm" aria-label="Recuperaciones">
                <thead className="bg-muted/60 text-left">
                  <tr>
                    <th scope="col" className="px-4 py-2 font-medium">Estudiante</th>
                    <th scope="col" className="px-3 py-2 font-medium">Asignatura</th>
                    <th scope="col" className="px-3 py-2 font-medium">Nota del corte</th>
                    <th scope="col" className="px-3 py-2 font-medium">Recuperación</th>
                    <th scope="col" className="px-3 py-2"><span className="sr-only">Acciones</span></th>
                  </tr>
                </thead>
                <tbody>
                  {d.rows.map((r) => (
                    <tr key={r.sse_id} className="border-t align-top">
                      <td className="px-4 py-2"><Link to={`/estudiantes/${r.student_id}?tab=notas`} className="hover:underline">{r.student}</Link></td>
                      <td className="px-3 py-2">{r.subject} · {r.group}{d.all && <div className="text-muted-foreground text-xs">{r.teacher ?? 'Sin docente'}</div>}</td>
                      <td className="px-3 py-2"><ScoreBadge score={r.original_score} scale={d.scale} /></td>
                      <td className="px-3 py-2">
                        {!r.recovery ? <span className="text-muted-foreground">Sin asignar</span> : r.recovery.status === 'pending' ? (
                          <div><Badge variant="secondary">Pendiente</Badge><div className="text-muted-foreground mt-1 line-clamp-2 max-w-xs text-xs">{r.recovery.activity}{r.recovery.due_date && ` · entrega ${formatDate(r.recovery.due_date)}`}</div></div>
                        ) : (
                          <div className="flex flex-wrap items-center gap-1.5">
                            <span className="text-muted-foreground text-xs">Recuperación {formatScore(r.recovery.score, d.scale.decimals)} →</span>
                            <ScoreBadge score={r.recovery.result_score} scale={d.scale} />
                          </div>
                        )}
                      </td>
                      <td className="px-3 py-2 text-right whitespace-nowrap">
                        {r.can_edit && !r.recovery && <Button size="sm" variant="outline" onClick={() => setDlg({ kind: 'assign', row: r })} aria-label={`Asignar recuperación a ${r.student}`}>Asignar</Button>}
                        {r.can_edit && r.recovery?.status === 'pending' && (
                          <>
                            <Button size="icon" variant="ghost" onClick={() => setDlg({ kind: 'edit', row: r })} aria-label={`Editar recuperación de ${r.student}`}><Pencil /></Button>
                            <Button size="sm" onClick={() => setDlg({ kind: 'grade', row: r })} aria-label={`Calificar recuperación de ${r.student}`}>Calificar</Button>
                          </>
                        )}
                      </td>
                    </tr>
                  ))}
                  {d.rows.length === 0 && <tr><td colSpan={5} className="text-muted-foreground px-4 py-8 text-center">No hay estudiantes en este filtro.</td></tr>}
                </tbody>
              </table>
            </CardContent>
          </Card>
        </>
      )}
      {dlg && <RecoveryDialog key={`${dlg.kind}-${dlg.row.sse_id}`} dlg={dlg} data={d} onClose={() => setDlg(null)} actions={actions} />}
      {ruleOpen && <RuleDialog data={d} onClose={() => setRuleOpen(false)} save={actions.rule} />}
    </div>
  )
}

function RecoveryDialog({ dlg, data, onClose, actions }: { dlg: NonNullable<Dlg>; data: RecoveriesOverview; onClose: () => void; actions: ReturnType<typeof useRecoveryActions> }) {
  const { row, kind } = dlg
  const [activity, setActivity] = useState(row.recovery?.activity ?? '')
  const [due, setDue] = useState(row.recovery?.due_date ?? '')
  const [raw, setRaw] = useState('')
  const [error, setError] = useState<string | null>(null)
  const scale = data.scale
  const parsed = parseScore(raw)
  const scoreError = raw.trim() ? (parsed === undefined || parsed === null ? 'Ingrese un número.' : validationError(parsed, scale)) : null
  const cap = data.rule.recovery_cap
  const result = typeof parsed === 'number' && !scoreError ? Math.max(row.original_score, cap !== null ? Math.min(parsed, cap) : parsed) : null
  const busy = actions.assign.isPending || actions.update.isPending || actions.grade.isPending || actions.remove.isPending

  const submit = async () => {
    setError(null)
    try {
      if (kind === 'grade') {
        await actions.grade.mutateAsync({ id: row.recovery!.id, score: parsed as number })
        toast.success(`Recuperación calificada: la nota del corte queda en ${formatScore(result, scale.decimals)}.`)
      } else {
        if (activity.trim().length < 10) return setError('Describa la actividad de recuperación (mínimo 10 caracteres).')
        if (kind === 'assign') await actions.assign.mutateAsync({ student_subject_enrollment_id: row.sse_id, assessment_period_id: data.assessment_period_id!, activity: activity.trim(), due_date: due || null })
        else await actions.update.mutateAsync({ id: row.recovery!.id, activity: activity.trim(), due_date: due || null })
        toast.success(kind === 'assign' ? 'Recuperación asignada; el estudiante y su familia reciben un aviso.' : 'Recuperación actualizada.')
      }
      onClose()
    } catch (e) {
      setError(errorText(e))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{kind === 'grade' ? 'Calificar recuperación' : kind === 'assign' ? 'Asignar recuperación' : 'Editar recuperación'}</DialogTitle>
          <DialogDescription>{row.student} · {row.subject} {row.group} · nota del corte {formatScore(row.original_score, scale.decimals)}</DialogDescription>
        </DialogHeader>
        {kind === 'grade' ? (
          <div className="space-y-3">
            <p className="bg-muted/50 rounded-lg p-3 text-sm">{row.recovery!.activity}</p>
            <div>
              <Label htmlFor="recovery-score">Nota de la recuperación</Label>
              <Input id="recovery-score" inputMode="decimal" autoFocus value={raw} onChange={(e) => setRaw(e.target.value)} aria-invalid={!!scoreError} className="mt-1.5 w-32 tabular-nums" />
              {scoreError && <p className="text-destructive mt-1 text-xs">{scoreError}</p>}
            </div>
            {result !== null && <p className="text-sm" aria-live="polite">La nota del corte quedará en <ScoreBadge score={result} scale={scale} />{cap !== null && typeof parsed === 'number' && parsed > cap && ` (tope institucional ${formatScore(cap, scale.decimals)})`}.</p>}
          </div>
        ) : (
          <div className="space-y-3">
            <div>
              <Label htmlFor="recovery-activity">Actividad de apoyo</Label>
              <Textarea id="recovery-activity" rows={3} value={activity} onChange={(e) => setActivity(e.target.value)} className="mt-1.5" placeholder="Taller, sustentación o prueba sobre los temas no alcanzados." />
            </div>
            <div>
              <Label htmlFor="recovery-due">Fecha de entrega (opcional)</Label>
              <Input id="recovery-due" type="date" value={due} onChange={(e) => setDue(e.target.value)} className="mt-1.5 w-44" />
            </div>
          </div>
        )}
        {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
        <DialogFooter className="gap-2 sm:justify-between">
          {kind === 'edit' ? (
            <Button variant="ghost" onClick={async () => {
              try {
                await actions.remove.mutateAsync(row.recovery!.id)
                toast.success('Recuperación eliminada.')
                onClose()
              } catch (e) {
                setError(errorText(e))
              }
            }}><Trash2 /> Eliminar</Button>
          ) : <span />}
          <div className="flex gap-2">
            <Button variant="outline" onClick={onClose}>Cancelar</Button>
            <Button onClick={submit} disabled={busy || (kind === 'grade' && (result === null || !raw.trim()))}>{busy && <Loader2 className="animate-spin" />} {kind === 'grade' ? 'Guardar nota' : 'Guardar'}</Button>
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function RuleDialog({ data, onClose, save }: { data: RecoveriesOverview; onClose: () => void; save: ReturnType<typeof useRecoveryActions>['rule'] }) {
  const [capped, setCapped] = useState(data.rule.recovery_cap !== null)
  const [raw, setRaw] = useState(formatScore(data.rule.recovery_cap ?? data.rule.passing_score, data.scale.decimals))
  const parsed = parseScore(raw)
  const err = capped ? (parsed === undefined || parsed === null ? 'Ingrese un número.' : validationError(parsed, data.scale)) : null
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Regla de recuperación</DialogTitle>
          <DialogDescription>Según el sistema institucional de evaluación. Aplica a las recuperaciones que se califiquen desde ahora.</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <label className="flex items-center gap-2"><input type="radio" className="accent-primary" checked={capped} onChange={() => setCapped(true)} /> La nota del corte tras recuperar no supera un tope</label>
          {capped && (
            <div className="ml-6">
              <Label htmlFor="rule-cap">Tope</Label>
              <Input id="rule-cap" inputMode="decimal" value={raw} onChange={(e) => setRaw(e.target.value)} className="mt-1.5 w-28" aria-invalid={!!err} />
              {err && <p className="text-destructive mt-1 text-xs">{err}</p>}
            </div>
          )}
          <label className="flex items-center gap-2"><input type="radio" className="accent-primary" checked={!capped} onChange={() => setCapped(false)} /> Sin tope: vale la nota de la recuperación si es mayor</label>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button disabled={!!err || save.isPending} onClick={async () => {
            try {
              await save.mutateAsync(capped ? (parsed as number) : null)
              toast.success('Regla de recuperación actualizada.')
              onClose()
            } catch (e) {
              toast.error(errorText(e))
            }
          }}>Guardar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
