import { useEffect, useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2, Plus, Save, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { z } from 'zod'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { applyServerErrors } from '@/lib/form'
import { AiButton } from '@/features/ai/ai-parts'
import type { PlanDraft } from '@/features/ai/types'
import { usePlanActions } from './api'
import { PlanAiDialog, type ApplyMode } from './plan-ai-dialog'
import { CONTENT_FIELDS, weeksBetween } from './status'
import type { PlanDetail } from './types'

const text = (max: number) => z.string().max(max, `Máximo ${max} caracteres.`)

function makeSchema(start: string, end: string) {
  return z.object({
    competencies: text(5000),
    standards: text(5000),
    dba: text(5000),
    criteria: text(5000),
    evidences: text(5000),
    methodology: text(5000),
    resources: text(3000),
    performance_levels: z.record(z.string(), text(1000)),
    units: z
      .array(
        z
          .object({
            id: z.number().optional(),
            title: z.string().trim().min(2, 'Escriba el nombre de la unidad.').max(150),
            topics: text(3000),
            starts_on: z.string().min(1, 'Elija la fecha de inicio.'),
            ends_on: z.string().min(1, 'Elija la fecha de fin.'),
          })
          .refine((u) => !u.starts_on || !u.ends_on || u.ends_on >= u.starts_on, { message: 'La fecha de fin debe ser igual o posterior al inicio.', path: ['ends_on'] })
          .refine((u) => !u.starts_on || (u.starts_on >= start && u.starts_on <= end), { message: 'Debe quedar dentro del corte.', path: ['starts_on'] })
          .refine((u) => !u.ends_on || (u.ends_on >= start && u.ends_on <= end), { message: 'Debe quedar dentro del corte.', path: ['ends_on'] }),
      )
      .max(30),
  })
}
type Values = z.infer<ReturnType<typeof makeSchema>>

function defaults(d: PlanDetail): Values {
  const p = d.plan!
  return {
    competencies: p.competencies ?? '',
    standards: p.standards ?? '',
    dba: p.dba ?? '',
    criteria: p.criteria ?? '',
    evidences: p.evidences ?? '',
    methodology: p.methodology ?? '',
    resources: p.resources ?? '',
    performance_levels: Object.fromEntries(d.levels.map((l) => [l.name, p.performance_levels[l.name] ?? ''])),
    units: p.units.map((u) => ({ id: u.id, title: u.title, topics: u.topics ?? '', starts_on: u.starts_on, ends_on: u.ends_on })),
  }
}

/** Contenido, unidades y niveles de desempeño del plan. Se guarda todo junto. */
export function PlanForm({ detail, onDirtyChange }: { detail: PlanDetail; onDirtyChange: (dirty: boolean) => void }) {
  const corte = detail.assessment_period
  const { save } = usePlanActions(detail.offering.id, corte.id)
  const form = useForm<Values>({ resolver: zodResolver(makeSchema(corte.starts_on, corte.ends_on)), defaultValues: defaults(detail) })
  const units = useFieldArray({ control: form.control, name: 'units', keyName: 'key' })
  const { errors, isDirty, isSubmitting } = form.formState
  const plan = detail.plan!
  const [aiOpen, setAiOpen] = useState(false)

  /** Pasa el borrador de IA al formulario (queda «con cambios sin guardar» hasta que el docente guarde). */
  const applyDraft = (d: PlanDraft, mode: ApplyMode) => {
    const opts = { shouldDirty: true, shouldValidate: false }
    for (const f of CONTENT_FIELDS) {
      if (d[f.key] && (mode === 'all' || !form.getValues(f.key).trim())) form.setValue(f.key, d[f.key], opts)
    }
    for (const [level, text] of Object.entries(d.performance_levels)) {
      const key = `performance_levels.${level}` as const
      if (text && (mode === 'all' || !(form.getValues(key) ?? '').trim())) form.setValue(key, text, opts)
    }
    if (d.units.length && (mode === 'all' || form.getValues('units').length === 0)) {
      units.replace(d.units.map((u) => ({ title: u.title, topics: u.topics, starts_on: u.starts_on, ends_on: u.ends_on })))
    }
    toast.success('Borrador aplicado. Revíselo y guarde el plan.')
  }

  useEffect(() => onDirtyChange(isDirty), [isDirty, onDirtyChange])
  useEffect(() => {
    form.reset(defaults(detail))
    // Solo al cambiar de plan o tras guardar (el servidor devuelve la versión vigente).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [plan.id, plan.updated_at])

  const onSubmit = form.handleSubmit(async (v) => {
    const blank = (s: string) => (s.trim() === '' ? null : s.trim())
    try {
      const res = await save.mutateAsync({
        id: plan.id,
        competencies: blank(v.competencies), standards: blank(v.standards), dba: blank(v.dba), criteria: blank(v.criteria),
        evidences: blank(v.evidences), methodology: blank(v.methodology), resources: blank(v.resources),
        performance_levels: v.performance_levels,
        units: v.units.map((u) => ({ id: u.id, title: u.title.trim(), topics: blank(u.topics), starts_on: u.starts_on, ends_on: u.ends_on })),
      })
      toast.success(plan.status === 'approved' && res.data.plan?.status === 'draft' ? 'Plan guardado. Volvió a borrador: envíelo de nuevo a revisión.' : 'Plan guardado.')
    } catch (e) {
      applyServerErrors(e, form.setError)
      toast.error(errorText(e))
    }
  })

  const addUnit = () => {
    const last = form.getValues('units').at(-1)
    const start = last?.ends_on && last.ends_on < corte.ends_on ? nextDay(last.ends_on) : corte.starts_on
    units.append({ title: '', topics: '', starts_on: start, ends_on: corte.ends_on })
  }

  return (
    <form onSubmit={onSubmit} noValidate className="space-y-6" aria-label="Contenido del plan">
      {aiOpen && <PlanAiDialog planId={plan.id} onClose={() => setAiOpen(false)} onApply={applyDraft} />}
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
          <div>
            <CardTitle className="text-base">Referentes y evaluación</CardTitle>
            <CardDescription>Los campos marcados con * son obligatorios para enviar el plan a revisión.</CardDescription>
          </div>
          <AiButton feature="plan_draft" onClick={() => setAiOpen(true)}>Proponer con IA</AiButton>
        </CardHeader>
        <CardContent className="grid gap-4 lg:grid-cols-2">
          {CONTENT_FIELDS.map((f) => (
            <FormField key={f.key} id={f.key} label={`${f.label}${f.required ? ' *' : ''}`} hint={f.hint} error={errors[f.key]?.message}>
              <Textarea id={f.key} rows={3} aria-invalid={!!errors[f.key]} {...form.register(f.key)} />
            </FormField>
          ))}
        </CardContent>
      </Card>

      <Card>
        <CardHeader className="flex flex-row items-start justify-between gap-3">
          <div>
            <CardTitle className="text-base">Unidades y temas *</CardTitle>
            <CardDescription>Cada unidad con sus semanas dentro del corte. Los temas aparecen como sugerencia en el diario de Mis clases.</CardDescription>
          </div>
          <Button type="button" variant="outline" size="sm" onClick={addUnit}><Plus /> Agregar unidad</Button>
        </CardHeader>
        <CardContent className="space-y-3">
          {units.fields.length === 0 && <p className="text-muted-foreground rounded-lg border border-dashed p-4 text-center text-sm">Aún no hay unidades. Agregue al menos una.</p>}
          {units.fields.map((u, i) => {
            const e = errors.units?.[i]
            const from = form.watch(`units.${i}.starts_on`)
            const to = form.watch(`units.${i}.ends_on`)
            return (
              <fieldset key={u.key} className="grid items-start gap-3 rounded-lg border p-3 md:grid-cols-[2rem_1fr_9.5rem_9.5rem_auto]" aria-label={`Unidad ${i + 1}`}>
                <span className="bg-muted flex size-8 items-center justify-center rounded-full text-sm font-semibold">{i + 1}</span>
                <div className="grid gap-2">
                  <FormField id={`units.${i}.title`} label="Nombre de la unidad" error={e?.title?.message}>
                    <Input id={`units.${i}.title`} aria-invalid={!!e?.title} {...form.register(`units.${i}.title`)} />
                  </FormField>
                  <FormField id={`units.${i}.topics`} label="Temas y contenidos" error={e?.topics?.message}>
                    <Textarea id={`units.${i}.topics`} rows={2} {...form.register(`units.${i}.topics`)} />
                  </FormField>
                </div>
                <FormField id={`units.${i}.starts_on`} label="Desde" error={e?.starts_on?.message}>
                  <Input id={`units.${i}.starts_on`} type="date" min={corte.starts_on} max={corte.ends_on} aria-invalid={!!e?.starts_on} {...form.register(`units.${i}.starts_on`)} />
                </FormField>
                <FormField id={`units.${i}.ends_on`} label="Hasta" error={e?.ends_on?.message} hint={from && to && to >= from ? `${weeksBetween(from, to)} sem.` : undefined}>
                  <Input id={`units.${i}.ends_on`} type="date" min={corte.starts_on} max={corte.ends_on} aria-invalid={!!e?.ends_on} {...form.register(`units.${i}.ends_on`)} />
                </FormField>
                <Button type="button" variant="ghost" size="icon" className="self-start md:mt-6" onClick={() => units.remove(i)} aria-label={`Quitar unidad ${i + 1}`}>
                  <Trash2 />
                </Button>
              </fieldset>
            )
          })}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">Niveles de desempeño *</CardTitle>
          <CardDescription>Qué significa cada nivel de la escala institucional en este corte (Decreto 1290 de 2009).</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          {detail.levels.map((l) => (
            <FormField key={l.name} id={`level-${l.name}`} label={`${l.name} (${l.min_score.toFixed(1)} – ${l.max_score.toFixed(1)})`}>
              <Textarea id={`level-${l.name}`} rows={2} {...form.register(`performance_levels.${l.name}`)} />
            </FormField>
          ))}
        </CardContent>
      </Card>

      <div className="bg-background/95 supports-[backdrop-filter]:bg-background/80 sticky bottom-0 z-10 -mx-1 flex items-center justify-end gap-3 border-t px-1 py-3 backdrop-blur">
        {isDirty && <span className="text-muted-foreground text-sm">Hay cambios sin guardar.</span>}
        <Button type="button" variant="outline" disabled={!isDirty || isSubmitting} onClick={() => form.reset(defaults(detail))}>Descartar</Button>
        <Button type="submit" disabled={!isDirty || isSubmitting}>
          {isSubmitting ? <Loader2 className="animate-spin" /> : <Save />} Guardar plan
        </Button>
      </div>
    </form>
  )
}

function nextDay(d: string): string {
  const x = new Date(`${d}T12:00:00`)
  x.setDate(x.getDate() + 1)
  return x.toISOString().slice(0, 10)
}
