import { useState } from 'react'
import { useForm, Controller } from 'react-hook-form'
import { ArrowRightLeft, BookOpen, CircleCheck, CircleMinus, Lock, MessageSquarePlus, Pencil, ShieldAlert, Siren, Star, TriangleAlert, UserMinus, UserPlus } from 'lucide-react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { FormField } from '@/components/common/form-field'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { formatScore, levelTone } from '@/features/grades/grade-logic'
import { useObservations, useSaveObservation, useStudentGrades, useTimeline } from './api'
import { applyNestedErrors, clean, errorAt, formatDate, today } from './form-utils'
import { ETHNIC_GROUPS, OBSERVATION_TYPES } from './labels'
import { OverrideTag } from '@/features/evaluation/override-tag'
import type { Observation, Student } from './types'

// ── Notas ──────────────────────────────────────────────────

export function GradesTab({ student }: { student: Student }) {
  const [periodId, setPeriodId] = useState<number | undefined>()
  const query = useStudentGrades(student.id, periodId, true)
  if (query.isLoading) return <Skeleton className="h-64 rounded-xl" />
  if (query.isError || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  const { enrollments, report } = query.data
  if (!report) return <Card><EmptyState title="Sin matrícula registrada" description="Las notas aparecen cuando el estudiante está matriculado en un grupo." /></Card>
  const dec = report.scale.decimals

  return (
    <Card className="gap-0 py-0">
      <CardHeader className="flex flex-col gap-2 py-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <CardTitle>Notas por asignatura</CardTitle>
          <CardDescription>
            Escala {report.scale.min_score}–{report.scale.max_score}, aprueba con {report.scale.passing_score}.
            {report.published_only ? ' Solo se muestran los periodos cerrados (publicados).' : ' Los periodos abiertos muestran el acumulado provisional.'}
          </CardDescription>
        </div>
        {enrollments.length > 1 && (
          <Select value={String(report.academic_period_id)} onValueChange={(v) => setPeriodId(Number(v))}>
            <SelectTrigger className="w-48" aria-label="Año lectivo"><SelectValue /></SelectTrigger>
            <SelectContent>{enrollments.map((e) => <SelectItem key={e.academic_period_id} value={String(e.academic_period_id)}>{e.period} · {e.group}</SelectItem>)}</SelectContent>
          </Select>
        )}
      </CardHeader>
      {report.subjects.length ? (
        <div className="overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Asignatura</TableHead>
                {report.assessment_periods.map((p) => (
                  <TableHead key={p.id} className="text-center">
                    <span className="block">{p.name.replace(' periodo', '')}</span>
                    <span className="text-muted-foreground text-xs font-normal">{p.weight} %{p.status === 'closed' ? ' · cerrado' : ''}</span>
                  </TableHead>
                ))}
                <TableHead className="text-center">Definitiva</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {report.subjects.map((s) => (
                <TableRow key={s.sse_id} className={cn(s.status === 'transferred' && 'opacity-60')}>
                  <TableCell>
                    <span className="font-medium">{s.subject.name}</span>
                    <p className="text-muted-foreground text-xs">{s.teacher ?? 'Sin docente'}{s.status === 'transferred' ? ` · grupo ${s.group} (antes del traslado)` : ''}</p>
                  </TableCell>
                  {s.periods.map((p) => (
                    <TableCell key={p.assessment_period_id} className="text-center">
                      {p.hidden ? <span className="text-muted-foreground text-xs">Sin publicar</span> : p.score == null ? <span className="text-muted-foreground">—</span> : (
                        <span className={cn('inline-block min-w-12 rounded px-1.5 py-0.5 text-sm font-medium tabular-nums', levelTone(p.level))} title={p.complete ? p.level ?? '' : 'Acumulado parcial'}>
                          {formatScore(p.score, dec)}{!p.complete && '*'}
                        </span>
                      )}
                      {!p.hidden && <OverrideTag override={p.override} decimals={dec} className="ml-1" />}
                    </TableCell>
                  ))}
                  <TableCell className="text-center">
                    {s.final.score == null ? <span className="text-muted-foreground">—</span> : (
                      <span className={cn('inline-block min-w-12 rounded px-1.5 py-0.5 text-sm font-semibold tabular-nums', levelTone(s.final.level))}>
                        {formatScore(s.final.score, dec)}{!s.final.complete && '*'}
                      </span>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
          <p className="text-muted-foreground border-t px-4 py-2 text-xs">* Nota parcial: faltan actividades o periodos por calificar.</p>
        </div>
      ) : (
        <EmptyState title="Sin asignaturas en este año" />
      )}
    </Card>
  )
}

// ── Observador ─────────────────────────────────────────────

const TYPE_ICON = { academica: BookOpen, convivencia: TriangleAlert, positiva: Star, general: MessageSquarePlus }
const TYPE_TONE: Record<string, string> = { academica: 'text-sky-600', convivencia: 'text-amber-600', positiva: 'text-success', general: 'text-muted-foreground' }

interface ObsValues { type: string; observed_on: string; description: string; actions_taken: string; is_confidential: boolean }

export function ObservationsTab({ student }: { student: Student }) {
  const query = useObservations(student.id, true)
  const [editing, setEditing] = useState<Observation | null | undefined>(undefined)
  const [type, setType] = useState('__all__')
  const rows = query.data?.filter((o) => type === '__all__' || o.type === type) ?? []

  return (
    <div className="space-y-4">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <Select value={type} onValueChange={setType}>
          <SelectTrigger className="w-48" aria-label="Tipo de observación"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="__all__">Todos los tipos</SelectItem>
            {Object.entries(OBSERVATION_TYPES).map(([k, l]) => <SelectItem key={k} value={k}>{l}</SelectItem>)}
          </SelectContent>
        </Select>
        {student.permissions?.create_observation && <Button onClick={() => setEditing(null)}><MessageSquarePlus /> Nueva observación</Button>}
      </div>
      {query.isLoading ? <Skeleton className="h-40 rounded-xl" /> : query.isError ? <ErrorState error={query.error} onRetry={() => query.refetch()} /> : rows.length ? (
        <div className="space-y-3">
          {rows.map((o) => {
            const Icon = TYPE_ICON[o.type]
            return (
              <Card key={o.id} className="gap-2 py-4">
                <CardContent className="space-y-2">
                  <div className="flex flex-wrap items-center gap-2 text-sm">
                    <Icon className={cn('size-4', TYPE_TONE[o.type])} aria-hidden />
                    <span className="font-medium">{o.type_label}</span>
                    <span className="text-muted-foreground">· {formatDate(o.observed_on)} · {o.author ?? 'Sistema'}</span>
                    {o.is_confidential && <Badge variant="secondary"><Lock className="size-3" /> Confidencial</Badge>}
                    {o.can_update && <Button size="sm" variant="ghost" className="ml-auto" onClick={() => setEditing(o)} aria-label="Editar observación"><Pencil /></Button>}
                  </div>
                  <p className="text-sm whitespace-pre-line">{o.description}</p>
                  {o.actions_taken && <p className="text-muted-foreground text-sm"><span className="font-medium">Acciones:</span> {o.actions_taken}</p>}
                </CardContent>
              </Card>
            )
          })}
        </div>
      ) : (
        <Card><EmptyState title="Sin observaciones" description="Registre aquí hechos académicos, de convivencia y también los logros positivos." /></Card>
      )}
      <ObservationDialog studentId={student.id} observation={editing} onClose={() => setEditing(undefined)} />
    </div>
  )
}

function ObservationDialog({ studentId, observation, onClose }: { studentId: number; observation: Observation | null | undefined; onClose: () => void }) {
  const open = observation !== undefined
  const save = useSaveObservation(studentId)
  const form = useForm<ObsValues>({
    values: open ? {
      type: observation?.type ?? 'academica', observed_on: observation?.observed_on ?? today(), description: observation?.description ?? '',
      actions_taken: observation?.actions_taken ?? '', is_confidential: observation?.is_confidential ?? false,
    } : undefined,
  })
  const errors = form.formState.errors

  async function onSubmit(v: ObsValues) {
    if (v.description.trim().length < 10) return form.setError('description', { message: 'Describa el hecho con al menos 10 caracteres.' })
    try {
      await save.mutateAsync({ id: observation?.id, payload: clean(v) as unknown as Record<string, unknown> })
      toast.success(observation ? 'Observación corregida' : 'Observación registrada')
      onClose()
    } catch (e) {
      applyNestedErrors(e, form.setError, (f) => ['type', 'observed_on', 'description', 'actions_taken'].includes(f))
    }
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <form onSubmit={form.handleSubmit(onSubmit)} noValidate className="grid gap-4">
          <DialogHeader>
            <DialogTitle>{observation ? 'Corregir observación' : 'Nueva observación'}</DialogTitle>
            <DialogDescription>{observation ? 'Las correcciones quedan en la auditoría.' : 'Quien la registra puede corregirla durante 48 horas. Describa hechos, no juicios.'}</DialogDescription>
          </DialogHeader>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="obs-type" label="Tipo" error={errorAt(errors, 'type')}>
              <Controller control={form.control} name="type" render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="obs-type"><SelectValue /></SelectTrigger>
                  <SelectContent>{Object.entries(OBSERVATION_TYPES).map(([k, l]) => <SelectItem key={k} value={k}>{l}</SelectItem>)}</SelectContent>
                </Select>
              )} />
            </FormField>
            <FormField id="obs-date" label="Fecha del hecho" error={errorAt(errors, 'observed_on')}>
              <Input id="obs-date" type="date" max={today()} {...form.register('observed_on')} />
            </FormField>
          </div>
          <FormField id="obs-description" label="Descripción" error={errorAt(errors, 'description')}>
            <Textarea id="obs-description" rows={4} {...form.register('description')} />
          </FormField>
          <FormField id="obs-actions" label="Acciones o compromisos (opcional)" error={errorAt(errors, 'actions_taken')}>
            <Textarea id="obs-actions" rows={2} {...form.register('actions_taken')} />
          </FormField>
          <div className="flex items-center gap-2">
            <Controller control={form.control} name="is_confidential" render={({ field }) => <Checkbox id="obs-confidential" checked={field.value} onCheckedChange={(v) => field.onChange(v === true)} />} />
            <Label htmlFor="obs-confidential" className="font-normal">Confidencial: solo la ven quien la registra, orientación y directivos</Label>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

// ── Línea de tiempo ────────────────────────────────────────

const KIND_ICON: Record<string, typeof CircleCheck> = { student: UserPlus, enrollment: CircleCheck, observation: MessageSquarePlus, guardian: UserPlus, followup: Siren }

export function TimelineTab({ student }: { student: Student }) {
  const query = useTimeline(student.id, true)
  if (query.isLoading) return <Skeleton className="h-64 rounded-xl" />
  if (query.isError || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data.length) return <Card><EmptyState title="Sin eventos registrados" /></Card>
  return (
    <Card>
      <CardContent>
        <ol className="relative space-y-5 border-l pl-6">
          {query.data.map((item, i) => {
            const Icon = item.event.includes('transferred') ? ArrowRightLeft : item.event.includes('withdrawn') ? UserMinus : item.event.includes('removed') ? CircleMinus : KIND_ICON[item.kind] ?? CircleCheck
            return (
              <li key={i} className="relative">
                <span className="bg-background absolute top-0.5 -left-[2.1rem] grid size-6 place-items-center rounded-full border"><Icon className="size-3.5" aria-hidden /></span>
                <p className="text-sm font-medium">{item.title}</p>
                {item.detail && <p className="text-muted-foreground text-sm">{item.detail}</p>}
                <p className="text-muted-foreground text-xs">{formatDate(item.date)}{item.actor ? ` · ${item.actor}` : ''}</p>
              </li>
            )
          })}
        </ol>
      </CardContent>
    </Card>
  )
}

// ── Salud y contexto ───────────────────────────────────────

export function ProfileTab({ student }: { student: Student }) {
  const p = student.profile
  if (!p) return <Card><EmptyState title="Sin datos de salud y contexto" description={student.permissions?.update_sensitive ? 'Complételos desde «Editar».' : undefined} /></Card>
  const rows: [string, string | null][] = [
    ['Grupo sanguíneo', p.blood_type], ['EPS', p.health_insurer], ['Alergias', p.allergies], ['Condiciones médicas', p.medical_conditions],
    ['Medicamentos', p.medications], ['Discapacidad / ajustes', p.has_disability ? p.support_needs || 'Sí' : 'No'],
    ['Estrato', p.socioeconomic_stratum ? String(p.socioeconomic_stratum) : null], ['Sisbén IV', p.sisben_group],
    ['Pertenencia étnica', p.ethnic_group ? ETHNIC_GROUPS[p.ethnic_group] : null], ['Víctima del conflicto', p.is_conflict_victim ? 'Sí' : 'No'], ['Vive con', p.lives_with],
  ]
  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2"><ShieldAlert className="size-5" /> Salud y contexto</CardTitle>
        <CardDescription>Datos sensibles. Cada consulta de esta ficha es de uso exclusivo institucional (Ley 1581 de 2012).</CardDescription>
      </CardHeader>
      <CardContent>
        <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
          {rows.map(([k, v]) => (
            <div key={k}>
              <dt className="text-muted-foreground text-xs">{k}</dt>
              <dd className="text-sm whitespace-pre-line">{v || '—'}</dd>
            </div>
          ))}
        </dl>
      </CardContent>
    </Card>
  )
}
