import { useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { AlertTriangle, ArrowLeft, Loader2, Save } from 'lucide-react'
import { toast } from 'sonner'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { formatScore, parseScore, validationError } from '@/features/grades/grade-logic'
import { useSaveHomologations, useStudentHomologations } from './api'
import type { StudentHomologations } from './types'

/** Notas homologadas de un estudiante: asignaturas × cortes, con el colegio de origen y el soporte. */
export function HomologationPage() {
  const studentId = Number(useParams().studentId)
  const query = useStudentHomologations(studentId)
  const data = query.data
  useBreadcrumbLabel('/evaluacion/homologaciones', 'Homologaciones')
  useBreadcrumbLabel(`/evaluacion/homologaciones/${studentId}`, data?.student.name)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!data) return <Skeleton className="h-96 w-full" />
  // La clave reinicia el formulario cuando el servidor devuelve datos nuevos (tras guardar).
  return <HomologationForm key={query.dataUpdatedAt} data={data} studentId={studentId} />
}

function initialCells(data: StudentHomologations) {
  const init: Record<string, string> = {}
  for (const s of data.subjects) for (const [p, v] of Object.entries(s.scores)) init[`${s.sse_id}:${p}`] = formatScore(v, data.scale?.decimals ?? 1)
  return init
}

function HomologationForm({ data, studentId }: { data: StudentHomologations; studentId: number }) {
  const save = useSaveHomologations(studentId)
  const [cells, setCells] = useState<Record<string, string>>(() => initialCells(data))
  const [origin, setOrigin] = useState(data.origin_institution ?? '')
  const [support, setSupport] = useState(data.support ?? '')
  const [error, setError] = useState<string | null>(null)

  const changes = useMemo(() => {
    if (!data.scale) return { items: [], invalid: 0 }
    const items: { sse_id: number; assessment_period_id: number; score: number | null }[] = []
    let invalid = 0
    for (const s of data.subjects) {
      for (const p of data.assessment_periods) {
        const raw = cells[`${s.sse_id}:${p.id}`] ?? ''
        const v = parseScore(raw)
        if (v === undefined || (v !== null && validationError(v, data.scale))) {
          invalid++
          continue
        }
        const saved = s.scores[p.id] ?? null
        if (v !== saved) items.push({ sse_id: s.sse_id, assessment_period_id: p.id, score: v })
      }
    }
    return { items, invalid }
  }, [cells, data])

  const editable = !!data.can_edit
  const metaChanged = origin.trim() !== (data.origin_institution ?? '') || support.trim() !== (data.support ?? '')
  const hasAny = data.subjects.some((s) => Object.keys(s.scores).length > 0) || changes.items.some((i) => i.score !== null)

  const submit = async () => {
    setError(null)
    if (origin.trim().length < 3 || support.trim().length < 3) return setError('Indique el colegio de origen y el soporte (certificado o acta).')
    const items = changes.items.length ? changes.items : data.subjects.flatMap((s) => Object.entries(s.scores).slice(0, 1).map(([p, v]) => ({ sse_id: s.sse_id, assessment_period_id: Number(p), score: v }))).slice(0, 1)
    try {
      const res = await save.mutateAsync({ origin_institution: origin.trim(), support: support.trim(), items })
      toast.success(res.changed ? `${res.changed} nota(s) homologada(s) guardada(s).` : 'Datos de la homologación actualizados.')
    } catch (e) {
      setError(errorText(e))
    }
  }

  return (
    <div className="space-y-4">
      <Link to="/evaluacion?vista=homologaciones" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-sm"><ArrowLeft className="size-4" /> Homologaciones</Link>
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">{data.student.name}</h1>
        <p className="text-muted-foreground text-sm">{data.enrollment ? `Grupo ${data.enrollment.group} · notas de los cortes cursados en el colegio de origen` : 'Sin matrícula vigente'}</p>
      </div>
      {!data.enrollment ? <Card><EmptyState title="El estudiante no tiene matrícula vigente" /></Card> : (
        <>
          <Card>
            <CardHeader><CardTitle>Soporte</CardTitle></CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-2">
              <div>
                <Label htmlFor="origin">Colegio de origen</Label>
                <Input id="origin" value={origin} disabled={!editable} onChange={(e) => setOrigin(e.target.value)} className="mt-1.5" />
              </div>
              <div>
                <Label htmlFor="support">Soporte (certificado o acta)</Label>
                <Input id="support" value={support} disabled={!editable} onChange={(e) => setSupport(e.target.value)} className="mt-1.5" placeholder="Certificado de calificaciones No. …" />
              </div>
            </CardContent>
          </Card>
          <Card className="py-0">
            <CardContent className="overflow-x-auto p-0">
              <table className="w-full text-sm" aria-label="Notas homologadas">
                <thead className="bg-muted/60 text-left">
                  <tr>
                    <th scope="col" className="px-4 py-2 font-medium">Asignatura</th>
                    {data.assessment_periods.map((p) => <th key={p.id} scope="col" className="px-3 py-2 font-medium">{p.name}</th>)}
                  </tr>
                </thead>
                <tbody>
                  {data.subjects.map((s) => (
                    <tr key={s.sse_id} className="border-t">
                      <td className="px-4 py-1.5">{s.subject}</td>
                      {data.assessment_periods.map((p) => {
                        const k = `${s.sse_id}:${p.id}`
                        const raw = cells[k] ?? ''
                        const v = parseScore(raw)
                        const err = v === undefined ? 'Ingrese un número.' : v !== null && data.scale ? validationError(v, data.scale) : null
                        const graded = s.graded[p.id] ?? 0
                        return (
                          <td key={p.id} className="px-3 py-1.5">
                            <div className="flex items-center gap-1.5">
                              <Input aria-label={`${s.subject} · ${p.name}`} inputMode="decimal" value={raw} disabled={!editable} title={err ?? undefined} aria-invalid={!!err}
                                onChange={(e) => setCells({ ...cells, [k]: e.target.value })} className={cn('h-8 w-20 tabular-nums', err && 'border-destructive')} />
                              {graded > 0 && raw.trim() && <AlertTriangle className="size-4 text-amber-600" aria-label={`Tiene ${graded} notas de actividades en este corte; cuenta la homologada`} />}
                            </div>
                          </td>
                        )
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </CardContent>
          </Card>
          <p className="text-muted-foreground text-xs">La nota homologada reemplaza la del corte en la planilla, el boletín y la definitiva. Deje la celda vacía para no homologar.</p>
          {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
          {editable && (
            <div className="flex justify-end">
              <Button onClick={submit} disabled={save.isPending || changes.invalid > 0 || (!changes.items.length && !(metaChanged && hasAny))}>
                {save.isPending ? <Loader2 className="animate-spin" /> : <Save />} Guardar homologación{changes.items.length > 0 && ` (${changes.items.length})`}
              </Button>
            </div>
          )}
        </>
      )}
    </div>
  )
}
