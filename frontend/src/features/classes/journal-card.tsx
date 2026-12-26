import { useState } from 'react'
import { Link } from 'react-router'
import { ExternalLink, Loader2, NotebookPen, Route } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { ApiError } from '@/lib/api'
import { useSaveJournal } from './api'
import { isNetworkError } from './offline'
import type { ClassSessionDetail } from './types'

/** Tema, diario de campo y tarea del día; la tarea puede crear una actividad en la planilla. */
export function JournalCard({ session: s }: { session: ClassSessionDetail }) {
  const [v, setV] = useState({ topic: s.topic ?? '', diary: s.diary ?? '', homework: s.homework ?? '', homework_due_on: s.homework_due_on ?? '' })
  const [createActivity, setCreateActivity] = useState(false)
  const [weight, setWeight] = useState('10')
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const save = useSaveJournal(s.id)
  const readOnly = !s.can_record
  const set = (k: keyof typeof v) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setV((o) => ({ ...o, [k]: e.target.value }))

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    try {
      await save.mutateAsync({ ...v, homework_due_on: v.homework_due_on || null, ...(createActivity ? { create_assessment: true, assessment_weight: Number(weight) } : {}) })
      setCreateActivity(false)
      toast.success(createActivity ? 'Diario guardado y actividad creada en la planilla' : 'Diario de clase guardado')
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length) setErrors(err.errors)
      else toast.error(isNetworkError(err) ? 'Sin conexión: el diario se guarda solo con red. La asistencia sí funciona sin conexión.' : err instanceof Error ? err.message : 'No fue posible guardar.')
    }
  }

  return (
    <Card className="h-fit gap-3">
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><NotebookPen className="size-4" /> Diario y tarea</CardTitle>
        <CardDescription>Lo que se trabajó hoy y la tarea para la casa.</CardDescription>
      </CardHeader>
      <CardContent>
        <form onSubmit={submit} className="grid gap-3" noValidate>
          <FormField id="j-topic" label="Tema de la clase" error={errors.topic?.[0]}>
            <Input id="j-topic" value={v.topic} onChange={set('topic')} readOnly={readOnly} maxLength={255} />
          </FormField>
          {(s.planned_units?.length ?? 0) > 0 && (
            <div className="bg-muted/50 rounded-lg border p-2.5 text-sm" aria-label="Tema planeado">
              <p className="text-muted-foreground flex items-center gap-1.5 text-xs"><Route className="size-3.5" /> Según la planeación de esta semana</p>
              {s.planned_units!.map((u) => (
                <div key={u.id} className="mt-1.5 flex items-start justify-between gap-2">
                  <div>
                    <div className="font-medium">{u.title}</div>
                    {u.topics && <div className="text-muted-foreground text-xs">{u.topics}</div>}
                  </div>
                  {!readOnly && v.topic !== u.title && (
                    <Button type="button" size="sm" variant="outline" className="h-7 shrink-0 text-xs" onClick={() => setV((o) => ({ ...o, topic: u.title }))}>Usar como tema</Button>
                  )}
                </div>
              ))}
            </div>
          )}
          <FormField id="j-diary" label="Diario de campo" error={errors.diary?.[0]}>
            <Textarea id="j-diary" rows={4} value={v.diary} onChange={set('diary')} readOnly={readOnly} placeholder="Cómo se desarrolló la clase, ajustes, observaciones del grupo…" />
          </FormField>
          <FormField id="j-homework" label="Tarea" error={errors.homework?.[0]}>
            <Textarea id="j-homework" rows={2} value={v.homework} onChange={set('homework')} readOnly={readOnly} />
          </FormField>
          <FormField id="j-due" label="Fecha de entrega" error={errors.homework_due_on?.[0]}>
            <Input id="j-due" type="date" min={s.date} value={v.homework_due_on} onChange={set('homework_due_on')} readOnly={readOnly} />
          </FormField>
          {s.assessment ? (
            <p className="text-sm">
              En la planilla: <span className="font-medium">{s.assessment.title}</span> ({s.assessment.weight} %){s.assessment.deleted && ' · eliminada'}{' '}
              {!s.assessment.deleted && <Link className="text-primary inline-flex items-center gap-1 underline-offset-2 hover:underline" to={`/calificaciones/${s.offering.id}`}>Calificar <ExternalLink className="size-3" /></Link>}
            </p>
          ) : s.can_create_assessment && (
            <div className="space-y-2 rounded-lg border p-3">
              <div className="flex items-start gap-2">
                <Checkbox id="j-activity" checked={createActivity} disabled={!s.assessment_weight_available} onCheckedChange={(c) => setCreateActivity(c === true)} />
                <Label htmlFor="j-activity" className="font-normal leading-snug">Crear la tarea como actividad en la planilla del {s.corte?.name.toLowerCase()}</Label>
              </div>
              <p className="text-muted-foreground text-xs">
                {s.assessment_weight_available
                  ? `Disponible en el corte: ${s.assessment_weight_available} %.`
                  : 'Las actividades del corte ya suman 100 %. Ajuste los porcentajes en la planilla para agregar esta tarea.'}
              </p>
              {createActivity && (
                <FormField id="j-weight" label="Porcentaje en el corte" error={errors.assessment_weight?.[0]}>
                  <Input id="j-weight" type="number" min={1} max={s.assessment_weight_available ?? 100} value={weight} onChange={(e) => setWeight(e.target.value)} className="w-28" />
                </FormField>
              )}
            </div>
          )}
          {!readOnly && <Button type="submit" variant="outline" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar diario</Button>}
        </form>
      </CardContent>
    </Card>
  )
}
