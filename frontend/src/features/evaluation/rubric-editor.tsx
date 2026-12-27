import { useState } from 'react'
import { Loader2, Plus, Trash2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import type { RubricCriterion, RubricInput, RubricLevel } from './types'

const blankCriterion = (levels: number): RubricCriterion => ({ title: '', weight: 1, descriptors: Array.from({ length: levels }, () => '') })

/**
 * Editor de rúbrica: niveles (nombre y nota) y criterios con peso y descripción por nivel.
 * Con locked (ya hay estudiantes calificados) solo se corrigen textos.
 */
type EditorProps = {
  open: boolean
  onOpenChange: (o: boolean) => void
  initial: RubricInput | null
  defaultLevels: RubricLevel[]
  locked?: boolean
  title: string
  onSave: (input: RubricInput) => Promise<unknown>
}

export function RubricEditor(props: EditorProps) {
  return (
    <Dialog open={props.open} onOpenChange={props.onOpenChange}>
      {props.open && <EditorBody {...props} />}
    </Dialog>
  )
}

function EditorBody({ onOpenChange, initial, defaultLevels, locked = false, title, onSave }: EditorProps) {
  const [form, setForm] = useState<RubricInput>(() => (initial ? structuredClone(initial) : { title: '', description: '', levels: defaultLevels, criteria: [blankCriterion(defaultLevels.length)] }))
  const [error, setError] = useState<string | null>(null)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [saving, setSaving] = useState(false)

  const setLevel = (i: number, patch: Partial<RubricLevel>) => setForm((f) => ({ ...f, levels: f.levels.map((l, j) => (j === i ? { ...l, ...patch } : l)) }))
  const setCriterion = (i: number, patch: Partial<RubricCriterion>) => setForm((f) => ({ ...f, criteria: f.criteria.map((c, j) => (j === i ? { ...c, ...patch } : c)) }))
  const addLevel = () => setForm((f) => ({ ...f, levels: [...f.levels, { name: '', score: f.levels.at(-1)?.score ?? 5 }], criteria: f.criteria.map((c) => ({ ...c, descriptors: [...c.descriptors, ''] })) }))
  const removeLevel = (i: number) => setForm((f) => ({ ...f, levels: f.levels.filter((_, j) => j !== i), criteria: f.criteria.map((c) => ({ ...c, descriptors: c.descriptors.filter((_, j) => j !== i) })) }))

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    const local: Record<string, string> = {}
    if (!form.title.trim()) local.title = 'Escriba el nombre de la rúbrica.'
    form.levels.forEach((l, i) => {
      if (!l.name.trim()) local[`levels.${i}.name`] = 'Nombre del nivel.'
      if (i > 0 && l.score <= form.levels[i - 1].score) local[`levels.${i}.score`] = 'Debe ser mayor que el nivel anterior.'
    })
    form.criteria.forEach((c, i) => {
      if (!c.title.trim()) local[`criteria.${i}.title`] = 'Escriba el criterio.'
      if (!(c.weight >= 1)) local[`criteria.${i}.weight`] = 'Mínimo 1.'
    })
    setErrors(local)
    if (Object.keys(local).length) return
    setSaving(true)
    setError(null)
    try {
      await onSave({ ...form, title: form.title.trim(), description: form.description?.trim() || null })
      onOpenChange(false)
    } catch (err) {
      setErrors(fieldErrors(err))
      setError(errorText(err))
    } finally {
      setSaving(false)
    }
  }

  const err = (k: string) => errors[k] && <p className="text-destructive mt-1 text-xs">{errors[k]}</p>

  return (
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl">
        <form onSubmit={submit} className="space-y-5" noValidate>
          <DialogHeader>
            <DialogTitle>{title}</DialogTitle>
            <DialogDescription>
              {locked ? 'Ya hay estudiantes calificados con esta rúbrica: puede corregir los textos, pero no los niveles, notas ni pesos.' : 'Cada criterio tiene un peso relativo; la nota es el promedio ponderado de los niveles elegidos.'}
            </DialogDescription>
          </DialogHeader>
          <div className="grid gap-4 md:grid-cols-2">
            <div>
              <Label htmlFor="rubric-title">Nombre</Label>
              <Input id="rubric-title" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} aria-invalid={!!errors.title} className="mt-1.5" />
              {err('title')}
            </div>
            <div>
              <Label htmlFor="rubric-description">Descripción (opcional)</Label>
              <Input id="rubric-description" value={form.description ?? ''} onChange={(e) => setForm({ ...form, description: e.target.value })} className="mt-1.5" />
            </div>
          </div>

          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">Niveles de desempeño y su nota</legend>
            <div className="flex flex-wrap gap-2">
              {form.levels.map((l, i) => (
                <div key={i} className="bg-muted/40 flex items-start gap-1.5 rounded-lg border p-2">
                  <div>
                    <Input aria-label={`Nombre del nivel ${i + 1}`} value={l.name} disabled={locked} onChange={(e) => setLevel(i, { name: e.target.value })} className="h-8 w-28" />
                    {err(`levels.${i}.name`)}
                  </div>
                  <div>
                    <Input aria-label={`Nota del nivel ${l.name || i + 1}`} type="number" step="0.1" value={l.score} disabled={locked} onChange={(e) => setLevel(i, { score: Number(e.target.value) })} className="h-8 w-20 tabular-nums" />
                    {err(`levels.${i}.score`)}
                  </div>
                  {!locked && form.levels.length > 2 && (
                    <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={`Quitar nivel ${l.name}`} onClick={() => removeLevel(i)}>
                      <Trash2 className="size-3.5" />
                    </Button>
                  )}
                </div>
              ))}
              {!locked && form.levels.length < 6 && (
                <Button type="button" variant="outline" size="sm" onClick={addLevel} className="self-center">
                  <Plus /> Nivel
                </Button>
              )}
            </div>
          </fieldset>

          <fieldset className="space-y-3">
            <legend className="text-sm font-medium">Criterios</legend>
            {form.criteria.map((c, i) => (
              <div key={i} className="space-y-2 rounded-lg border p-3">
                <div className="flex items-start gap-2">
                  <div className="flex-1">
                    <Input aria-label={`Criterio ${i + 1}`} placeholder="Criterio (p. ej. Dominio del tema)" value={c.title} onChange={(e) => setCriterion(i, { title: e.target.value })} aria-invalid={!!errors[`criteria.${i}.title`]} />
                    {err(`criteria.${i}.title`)}
                  </div>
                  <div>
                    <Input aria-label={`Peso del criterio ${i + 1}`} type="number" min={1} max={100} value={c.weight} disabled={locked} onChange={(e) => setCriterion(i, { weight: Number(e.target.value) })} className="w-24 tabular-nums" />
                    {err(`criteria.${i}.weight`)}
                  </div>
                  {!locked && form.criteria.length > 1 && (
                    <Button type="button" variant="ghost" size="icon" aria-label={`Quitar criterio ${i + 1}`} onClick={() => setForm((f) => ({ ...f, criteria: f.criteria.filter((_, j) => j !== i) }))}>
                      <Trash2 />
                    </Button>
                  )}
                </div>
                <div className="grid gap-2" style={{ gridTemplateColumns: `repeat(${form.levels.length}, minmax(0, 1fr))` }}>
                  {form.levels.map((l, j) => (
                    <Textarea key={j} rows={2} aria-label={`${c.title || `Criterio ${i + 1}`} · ${l.name}`} placeholder={l.name} value={c.descriptors[j] ?? ''}
                      onChange={(e) => setCriterion(i, { descriptors: c.descriptors.map((d, k) => (k === j ? e.target.value : d)) })} className="min-h-14 text-xs" />
                  ))}
                </div>
                {err(`criteria.${i}.descriptors`)}
              </div>
            ))}
            {!locked && form.criteria.length < 12 && (
              <Button type="button" variant="outline" size="sm" onClick={() => setForm((f) => ({ ...f, criteria: [...f.criteria, blankCriterion(f.levels.length)] }))}>
                <Plus /> Agregar criterio
              </Button>
            )}
          </fieldset>
          {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
            <Button type="submit" disabled={saving}>{saving && <Loader2 className="animate-spin" />} Guardar rúbrica</Button>
          </DialogFooter>
        </form>
      </DialogContent>
  )
}
