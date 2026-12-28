import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { FileSpreadsheet, FileText, Info, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { AiButton } from '@/features/ai/ai-parts'
import { MinutesAiDialog } from './minutes-ai-dialog'
import { downloadCommission, useCommission } from './api'
import { num, withParam } from './logic'
import type { AnalyticsOptions, Commission } from './types'

const STATUS_TONE = { promoted: 'success', pending: 'outline', not_promoted: 'destructive' } as const

/** Consolidado para la comisión de evaluación y promoción: notas por asignatura, puesto y estado de promoción. */
export function CommissionTab({ options, groupId }: { options: AnalyticsOptions; groupId?: number }) {
  const [params, setParams] = useSearchParams()
  const corte = params.get('consolidado') ?? 'final'
  const group = groupId
  const query = useCommission({ group_id: group, assessment_period_id: corte, academic_period_id: options.academic_period_id })
  const [busy, setBusy] = useState<'xlsx' | 'pdf' | null>(null)
  const [minutes, setMinutes] = useState(false)

  if (!group) return <Card><EmptyState title="No tiene grupos para consultar" /></Card>
  const cortes = [...options.assessment_periods.map((c) => ({ value: String(c.id), label: c.name })), { value: 'final', label: 'Definitiva del año' }]

  const download = async (format: 'xlsx' | 'pdf', d: Commission) => {
    setBusy(format)
    try {
      await downloadCommission({ group_id: d.group.id, assessment_period_id: corte, academic_period_id: options.academic_period_id, format }, `consolidado-${d.group.code}-${d.final ? 'definitiva' : d.assessment_period?.name.toLowerCase().replace(/\s+/g, '-')}.${format}`)
    } catch (e) {
      toast.error(errorText(e, 'No fue posible generar el archivo.'))
    } finally {
      setBusy(null)
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1.5">
          <Label htmlFor="cm-corte">Consolidado de</Label>
          <Choice id="cm-corte" value={corte} onChange={(v) => setParams((p) => withParam(p, 'consolidado', v === 'final' ? '' : v), { replace: true })} options={cortes} className="w-52" />
        </div>
        {query.data && (
          <div className="ml-auto flex flex-wrap items-start gap-2">
            <AiButton feature="commission_minutes" onClick={() => setMinutes(true)}>Redactar acta con IA</AiButton>
            <Button variant="outline" size="sm" disabled={!!busy} onClick={() => download('xlsx', query.data)}>{busy === 'xlsx' ? <Loader2 className="animate-spin" /> : <FileSpreadsheet />} Excel</Button>
            <Button variant="outline" size="sm" disabled={!!busy} onClick={() => download('pdf', query.data)}>{busy === 'pdf' ? <Loader2 className="animate-spin" /> : <FileText />} PDF</Button>
          </div>
        )}
      </div>
      {minutes && query.data && (
        <MinutesAiDialog groupId={query.data.group.id} corte={corte} onClose={() => setMinutes(false)}
          header={`Acta de la comisión de evaluación y promoción · Grupo ${query.data.group.code} · ${query.data.final ? 'Definitiva del año' : query.data.assessment_period?.name ?? ''}`} />
      )}
      {query.isError ? <ErrorState error={query.error} onRetry={() => query.refetch()} /> : !query.data ? <Skeleton className="h-96 w-full" /> : <Consolidated d={query.data} />}
    </div>
  )
}

function Consolidated({ d }: { d: Commission }) {
  const dec = d.scale.decimals
  const low = (v: number | null | undefined) => v !== null && v !== undefined && v < d.rule.passing_score
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        <span className="font-medium">Grupo {d.group.code} · {d.group.level}</span>
        <span className="text-muted-foreground">Director de grupo: {d.group.homeroom_teacher ?? 'sin asignar'}</span>
        <span className="text-muted-foreground">{d.summary.students} estudiantes · {d.summary.with_failing} con alguna asignatura en Bajo</span>
      </div>
      {d.final && (
        <div className="grid gap-2 sm:grid-cols-3">
          <Tile label="Promovidos" value={d.summary.promoted} />
          <Tile label="Pendientes de nivelación" value={d.summary.pending} detail={`Pierden entre 1 y ${d.rule.fail_year_subjects - 1} asignaturas`} />
          <Tile label="No promovidos" value={d.summary.not_promoted} detail={`Pierden ${d.rule.fail_year_subjects} o más asignaturas`} />
        </div>
      )}
      {(d.projection || d.partial_view) && (
        <p className="text-muted-foreground flex items-start gap-2 text-sm">
          <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
          {d.projection && 'Proyección: hay cortes abiertos y las notas pueden cambiar. '}
          {d.partial_view && 'Solo se muestran sus asignaturas en este grupo.'}
        </p>
      )}
      <Card className="py-0">
        <CardContent className="p-0">
          <div className="max-h-[70vh] overflow-auto">
            <Table className="text-xs">
              <TableHeader className="bg-card sticky top-0 z-10">
                <TableRow>
                  <TableHead className="bg-card sticky left-0 w-8">#</TableHead>
                  <TableHead className="bg-card sticky left-8 min-w-48">Estudiante</TableHead>
                  {d.subjects.map((s) => <TableHead key={s.offering_id} className="max-w-24 text-center whitespace-normal" title={s.teacher ?? undefined}>{s.name}</TableHead>)}
                  <TableHead className="text-center">Promedio</TableHead>
                  <TableHead className="text-center">En Bajo</TableHead>
                  {d.final && <TableHead>Estado</TableHead>}
                </TableRow>
              </TableHeader>
              <TableBody>
                {d.students.map((st) => (
                  <TableRow key={st.student_id}>
                    <TableCell className="bg-card sticky left-0 tabular-nums">{st.rank ?? '—'}</TableCell>
                    <TableCell className="bg-card sticky left-8">{st.student}</TableCell>
                    {d.subjects.map((s) => {
                      const v = st.scores[s.offering_id]
                      return <TableCell key={s.offering_id} className={cn('text-center tabular-nums', low(v) && 'text-destructive font-semibold')}>{num(v, dec)}</TableCell>
                    })}
                    <TableCell className="text-center font-medium tabular-nums">{num(st.average, dec)}</TableCell>
                    <TableCell className={cn('text-center tabular-nums', st.failing > 0 && 'text-destructive font-semibold')}>{st.failing}</TableCell>
                    {d.final && <TableCell>{st.status && <Badge variant={STATUS_TONE[st.status]}>{st.status_label}</Badge>}</TableCell>}
                  </TableRow>
                ))}
              </TableBody>
              <tfoot className="bg-muted/50 font-medium">
                <TableRow>
                  <TableCell className="bg-muted sticky left-0" />
                  <TableCell className="bg-muted sticky left-8">Promedio del grupo</TableCell>
                  {d.by_subject.map((b) => <TableCell key={b.offering_id} className="text-center tabular-nums">{num(b.average, dec)}</TableCell>)}
                  <TableCell colSpan={d.final ? 3 : 2} />
                </TableRow>
                <TableRow>
                  <TableCell className="bg-muted sticky left-0" />
                  <TableCell className="bg-muted sticky left-8">Estudiantes en Bajo</TableCell>
                  {d.by_subject.map((b) => <TableCell key={b.offering_id} className="text-center tabular-nums">{b.failing}</TableCell>)}
                  <TableCell colSpan={d.final ? 3 : 2} />
                </TableRow>
              </tfoot>
            </Table>
          </div>
        </CardContent>
      </Card>
      <p className="text-muted-foreground text-xs">Las notas en rojo están por debajo de {num(d.rule.passing_score, dec)}. Las recuperaciones y homologaciones ya están incluidas.</p>
    </div>
  )
}

function Tile({ label, value, detail }: { label: string; value: number; detail?: string }) {
  return (
    <div className="rounded-lg border p-3">
      <div className="text-2xl font-semibold tabular-nums">{value}</div>
      <div className="text-muted-foreground text-xs">{label}{detail && ` · ${detail}`}</div>
    </div>
  )
}
