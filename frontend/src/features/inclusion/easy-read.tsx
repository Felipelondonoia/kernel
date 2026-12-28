import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { decideDraft, saveEasyRead, useAiFeature, useAiGenerate } from '@/features/ai/api'
import { AI_STEPS, AiButton, AiNotice } from '@/features/ai/ai-parts'
import { LISTS, easyReadText, type ListKey } from '@/features/ai/logic'
import type { EasyRead } from '@/features/ai/types'
import { formatDate } from '@/features/evaluation/logic'
import { ReadAloud } from './read-aloud'

/** Versión en lectura fácil del PIAR para la familia y el estudiante. La redacta la IA y la aprueba quien edita el PIAR. */
export function EasyReadTab({ piarId, studentId, saved, canEdit }: { piarId: number; studentId: number; saved: EasyRead | null; canEdit: boolean }) {
  const qc = useQueryClient()
  const [draft, setDraft] = useState<EasyRead | null>(null)
  const [gid, setGid] = useState<number | null>(null)
  const [saving, setSaving] = useState(false)
  const f = useAiFeature('piar_easy_read')
  const gen = useAiGenerate<void, EasyRead>(() => `/ai/piars/${piarId}/easy-read`)

  const generate = async () => {
    try {
      const r = await gen.mutateAsync()
      if (gid) decideDraft(gid, 'discarded')
      setGid(r.generation_id)
      setDraft(r.draft)
    } catch (e) {
      toast.error(errorText(e, 'No fue posible redactar la lectura fácil.'))
    }
  }
  const cancel = () => {
    if (gid) decideDraft(gid, 'discarded')
    setGid(null)
    setDraft(null)
  }
  const save = async () => {
    if (!draft) return
    const clean = { ...draft, summary: draft.summary.trim(), ...Object.fromEntries(LISTS.map(([k]) => [k, draft[k].map((s) => s.trim()).filter(Boolean)])) } as EasyRead
    if (!clean.summary) return toast.error('Escriba el resumen.')
    setSaving(true)
    try {
      const r = await saveEasyRead(piarId, { ...clean, generation_id: gid })
      toast.success(r.message)
      setGid(null)
      setDraft(null)
      await qc.invalidateQueries({ queryKey: ['inclusion', 'student', studentId] })
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      setSaving(false)
    }
  }
  const setItem = (k: ListKey, i: number, v: string) => setDraft((d) => d && { ...d, [k]: d[k].map((x, j) => (j === i ? v : x)) })

  if (draft) {
    return (
      <Card>
        <CardHeader><CardTitle className="text-base">Revisar la lectura fácil</CardTitle><CardDescription>Ajuste las frases antes de publicarla. La familia y el estudiante verán este texto.</CardDescription></CardHeader>
        <CardContent className="space-y-4">
          {gid && <AiNotice simulated={f?.simulated} />}
          <div>
            <Label htmlFor="er-summary">Resumen</Label>
            <Textarea id="er-summary" rows={4} maxLength={1500} value={draft.summary} onChange={(e) => setDraft({ ...draft, summary: e.target.value })} className="mt-1.5" />
          </div>
          {LISTS.map(([k, label]) => (
            <fieldset key={k} className="space-y-2">
              <legend className="text-sm font-medium">{label}</legend>
              {draft[k].map((item, i) => (
                <div key={i} className="flex gap-2">
                  <Input aria-label={`${label} ${i + 1}`} value={item} maxLength={300} onChange={(e) => setItem(k, i, e.target.value)} />
                  <Button type="button" size="icon" variant="ghost" aria-label="Quitar" onClick={() => setDraft({ ...draft, [k]: draft[k].filter((_, j) => j !== i) })}><Trash2 /></Button>
                </div>
              ))}
              {draft[k].length < 10 && <Button type="button" size="sm" variant="ghost" onClick={() => setDraft({ ...draft, [k]: [...draft[k], ''] })}><Plus /> Agregar</Button>}
            </fieldset>
          ))}
          <div className="flex justify-end gap-2 border-t pt-3">
            <Button variant="outline" onClick={cancel}>Cancelar</Button>
            <Button onClick={save} disabled={saving}>{saving && <Loader2 className="animate-spin" />} Aprobar y publicar</Button>
          </div>
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
        <div>
          <CardTitle className="text-base">PIAR en lectura fácil</CardTitle>
          <CardDescription>Explicación sencilla de los apoyos y compromisos, para la familia y el estudiante.</CardDescription>
        </div>
        {saved && <ReadAloud text={easyReadText(saved)} label="Escuchar la lectura fácil" />}
      </CardHeader>
      <CardContent className="space-y-4">
        {saved ? (
          <div className="space-y-4 text-base leading-relaxed">
            <p>{saved.summary}</p>
            {LISTS.map(([k, label]) => saved[k].length > 0 && (
              <div key={k}>
                <h3 className="font-semibold">{label}</h3>
                <ul className="mt-1 list-disc space-y-1 pl-5">{saved[k].map((s, i) => <li key={i}>{s}</li>)}</ul>
              </div>
            ))}
            {saved.approved_at && <p className="text-muted-foreground text-xs">Revisado por {saved.approved_by} el {formatDate(saved.approved_at)}{saved.ai_assisted ? ' · redactado con ayuda de IA' : ''}.</p>}
          </div>
        ) : (
          <p className="text-muted-foreground text-sm">{canEdit ? 'Aún no hay versión en lectura fácil. La IA la redacta con los ajustes y compromisos del PIAR, sin enviar el diagnóstico ni el nombre del estudiante.' : 'El colegio aún no ha publicado la versión en lectura fácil.'}</p>
        )}
        {canEdit && (
          <div className="flex flex-wrap items-start gap-2 border-t pt-3">
            <AiButton feature="piar_easy_read" pending={gen.isPending} onClick={generate}>{gen.isPending ? 'Redactando…' : saved ? 'Redactar de nuevo con IA' : 'Redactar con IA'}</AiButton>
            {saved && <Button size="sm" variant="outline" onClick={() => setDraft({ ...saved })}><Pencil /> Editar</Button>}
            {gen.isPending && <p className="text-muted-foreground text-xs" aria-live="polite">{AI_STEPS}</p>}
          </div>
        )}
      </CardContent>
    </Card>
  )
}
