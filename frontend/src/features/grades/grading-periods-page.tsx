import { useState } from 'react'
import { AlertTriangle, CheckCircle2, Loader2, Lock, Plus, Save, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ApiError } from '@/lib/api'
import { cn, formatDateTime } from '@/lib/utils'
import { useClosePeriod, useClosingIssues, useConfigurePeriods, useGradingConfig } from './api'
import { formatScore, formatWeight, levelTone } from './grade-logic'
import type { AssessmentPeriod, ClosingIssue } from './types'

type Row = { id?: number; name: string; weight: string; starts_on: string; ends_on: string; status?: AssessmentPeriod['status'] }

function PeriodsEditor({ periods, academicPeriodId, editable }: { periods: AssessmentPeriod[]; academicPeriodId: number; editable: boolean }) {
  const configure = useConfigurePeriods()
  const [rows, setRows] = useState<Row[]>(() => periods.map((p) => ({ ...p, weight: String(p.weight) })))
  const [error, setError] = useState<string | null>(null)
  const total = rows.reduce((s, r) => s + (Number(r.weight.replace(',', '.')) || 0), 0)
  const set = (i: number, patch: Partial<Row>) => setRows((rs) => rs.map((r, j) => (j === i ? { ...r, ...patch } : r)))

  const onSave = async () => {
    setError(null)
    try {
      await configure.mutateAsync({
        academic_period_id: academicPeriodId,
        periods: rows.map((r) => ({ id: r.id, name: r.name, weight: Number(r.weight.replace(',', '.')), starts_on: r.starts_on, ends_on: r.ends_on })),
      })
      toast.success('Cortes actualizados')
    } catch (e) {
      setError(e instanceof ApiError && Object.keys(e.errors).length ? Object.values(e.errors)[0][0] : e instanceof Error ? e.message : 'Error al guardar.')
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Cortes del año</CardTitle>
        <CardDescription>Cada corte pesa un porcentaje de la nota definitiva; deben sumar 100 %. Un corte cerrado ya no se puede modificar.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Nombre</TableHead>
              <TableHead className="w-28">Porcentaje</TableHead>
              <TableHead>Inicia</TableHead>
              <TableHead>Termina</TableHead>
              <TableHead className="w-0" />
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r, i) => {
              const locked = !editable || r.status === 'closed'
              return (
                <TableRow key={r.id ?? `new-${i}`}>
                  <TableCell>
                    <Input aria-label={`Nombre del corte ${i + 1}`} value={r.name} disabled={locked} onChange={(e) => set(i, { name: e.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input aria-label={`Porcentaje del corte ${i + 1}`} inputMode="decimal" value={r.weight} disabled={locked} onChange={(e) => set(i, { weight: e.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input type="date" aria-label={`Inicio del corte ${i + 1}`} value={r.starts_on} disabled={locked} onChange={(e) => set(i, { starts_on: e.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input type="date" aria-label={`Fin del corte ${i + 1}`} value={r.ends_on} disabled={locked} onChange={(e) => set(i, { ends_on: e.target.value })} />
                  </TableCell>
                  <TableCell>
                    {r.status === 'closed' ? (
                      <Lock className="text-muted-foreground size-4" aria-label="Cerrado" />
                    ) : (
                      editable && (
                        <Button variant="ghost" size="icon" aria-label={`Quitar corte ${i + 1}`} onClick={() => setRows((rs) => rs.filter((_, j) => j !== i))}>
                          <Trash2 />
                        </Button>
                      )
                    )}
                  </TableCell>
                </TableRow>
              )
            })}
          </TableBody>
        </Table>
        {error && (
          <p role="alert" className="text-destructive text-sm">
            {error}
          </p>
        )}
        {editable && (
          <div className="flex flex-wrap items-center justify-between gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setRows((rs) => [...rs, { name: `Corte ${rs.length + 1}`, weight: '0', starts_on: rs.at(-1)?.ends_on ?? '', ends_on: rs.at(-1)?.ends_on ?? '' }])}
              disabled={rows.length >= 8}
            >
              <Plus /> Agregar corte
            </Button>
            <div className="flex items-center gap-3">
              <span className={cn('text-sm tabular-nums', Math.abs(total - 100) > 0.001 ? 'text-destructive' : 'text-muted-foreground')}>Total: {formatWeight(Math.round(total * 100) / 100)}</span>
              <Button onClick={onSave} disabled={configure.isPending || Math.abs(total - 100) > 0.001}>
                {configure.isPending ? <Loader2 className="animate-spin" /> : <Save />} Guardar cortes
              </Button>
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function ClosingCard({ periods, canClose }: { periods: AssessmentPeriod[]; canClose: boolean }) {
  const next = periods.find((p) => p.status === 'open') ?? null
  const issues = useClosingIssues(next?.id ?? null)
  const close = useClosePeriod()
  const [confirm, setConfirm] = useState(false)
  const [serverIssues, setServerIssues] = useState<ClosingIssue[] | null>(null)
  const list = serverIssues ?? issues.data ?? []

  const onClose = async () => {
    if (!next) return
    setConfirm(false)
    try {
      await close.mutateAsync(next.id)
      setServerIssues(null)
      toast.success(`${next.name} cerrado. Las notas quedan publicadas y solo cambian por solicitud aprobada.`)
    } catch (e) {
      if (e instanceof ApiError && Array.isArray(e.body.details)) setServerIssues(e.body.details as ClosingIssue[])
      toast.error(e instanceof Error ? e.message : 'No fue posible cerrar el corte.')
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>Cierre de cortes</CardTitle>
        <CardDescription>Se cierran en orden. Para cerrar, todas las asignaturas deben tener actividades al 100 % y todas las notas registradas.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <ol className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
          {periods.map((p) => (
            <li key={p.id} className={cn('rounded-lg border p-3', p.id === next?.id && 'border-primary')}>
              <div className="flex items-center justify-between gap-2">
                <span className="font-medium">{p.name}</span>
                {p.status === 'closed' ? <Badge variant="secondary"><Lock /> Cerrado</Badge> : <Badge variant="success">Abierto</Badge>}
              </div>
              <p className="text-muted-foreground mt-1 text-xs">
                {p.status === 'closed' && p.closed_at ? `Cerrado el ${formatDateTime(p.closed_at)}` : `${p.starts_on} → ${p.ends_on}`}
              </p>
            </li>
          ))}
        </ol>
        {next ? (
          <>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="text-sm">
                Siguiente por cerrar: <strong>{next.name}</strong>
              </p>
              {canClose && (
                <Button onClick={() => setConfirm(true)} disabled={close.isPending || issues.isPending}>
                  {close.isPending ? <Loader2 className="animate-spin" /> : <Lock />} Cerrar {next.name.toLowerCase()}
                </Button>
              )}
            </div>
            {issues.isPending ? (
              <Skeleton className="h-24" />
            ) : list.length === 0 ? (
              <p className="text-success flex items-center gap-2 text-sm">
                <CheckCircle2 className="size-4" /> Todas las asignaturas están completas; el corte se puede cerrar.
              </p>
            ) : (
              <div className="space-y-2">
                <p className="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-300">
                  <AlertTriangle className="size-4" /> {list.length} asignatura(s) pendientes
                </p>
                <div className="max-h-80 overflow-auto rounded-md border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Grupo</TableHead>
                        <TableHead>Asignatura</TableHead>
                        <TableHead>Docente</TableHead>
                        <TableHead>Pendiente</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {list.map((i) => (
                        <TableRow key={i.offering_id}>
                          <TableCell className="font-medium">{i.group}</TableCell>
                          <TableCell>{i.subject}</TableCell>
                          <TableCell>{i.teacher ?? '—'}</TableCell>
                          <TableCell className="text-destructive">{i.problem}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>
              </div>
            )}
          </>
        ) : (
          <p className="text-muted-foreground text-sm">Todos los cortes están cerrados.</p>
        )}
      </CardContent>
      <AlertDialog open={confirm} onOpenChange={setConfirm}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Cerrar {next?.name.toLowerCase()}?</AlertDialogTitle>
            <AlertDialogDescription>
              Las notas quedan publicadas y los docentes ya no podrán modificarlas; cualquier corrección deberá pasar por una solicitud de cambio aprobada por coordinación.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={onClose}>Cerrar corte</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </Card>
  )
}

export function GradingPeriodsPage() {
  const config = useGradingConfig()
  if (config.isError) return <ErrorState error={config.error} onRetry={() => config.refetch()} />
  const c = config.data
  return (
    <div className="space-y-6">
      <PageHeader title="Cortes y cierre" description={c ? `${c.academic_period.name} · configuración de cortes evaluativos y escala de valoración.` : undefined} />
      {!c ? (
        <Skeleton className="h-96" />
      ) : (
        <>
          <ClosingCard periods={c.assessment_periods} canClose={c.can_close} />
          <div className="grid gap-6 xl:grid-cols-[2fr_1fr]">
            <PeriodsEditor key={c.assessment_periods.map((p) => `${p.id}:${p.weight}:${p.status}:${p.name}`).join('|')} periods={c.assessment_periods} academicPeriodId={c.academic_period.id} editable={c.can_configure && !c.academic_period.is_closed} />
            <Card>
              <CardHeader>
                <CardTitle>Escala de valoración</CardTitle>
                <CardDescription>
                  {c.scale.name}. Aprueba con {formatScore(c.scale.passing_score, c.scale.decimals)}; {c.scale.decimals} decimal(es).
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-2">
                {c.scale.levels.map((l) => (
                  <div key={l.name} className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
                    <Badge className={cn('border-transparent', levelTone(l.name))}>Desempeño {l.name}</Badge>
                    <span className="tabular-nums">
                      {formatScore(l.min_score, c.scale.decimals)} – {formatScore(l.max_score, c.scale.decimals)}
                    </span>
                  </div>
                ))}
              </CardContent>
            </Card>
          </div>
        </>
      )}
    </div>
  )
}
