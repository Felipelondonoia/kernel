import { useState } from 'react'
import { Copy, Loader2, Plus, Save, Trash2, Wand2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { api, useAdmissionAction } from './api'
import type { Overview } from './types'

type Item = { key: string; id?: number; name: string; description: string; is_required: boolean; level_ids: number[] | null }

/** Configuración: preparar el año siguiente, abrir la pre-inscripción y definir los documentos que se piden. */
export function SettingsTab({ o }: { o: Overview }) {
  const s = o.setup
  const [withTeachers, setWithTeachers] = useState(true)
  const [open, setOpen] = useState(o.settings.open)
  const [message, setMessage] = useState(o.settings.message ?? '')
  const [items, setItems] = useState<Item[]>(() => o.requirements.map((r) => ({ key: `r${r.id}`, id: r.id, name: r.name, description: r.description ?? '', is_required: r.required, level_ids: r.level_ids })))
  const prepare = useAdmissionAction(api.prepareYear)
  const settings = useAdmissionAction(api.saveSettings)
  const reqs = useAdmissionAction(api.saveRequirements)
  const editable = o.can.setup

  const doPrepare = async () => {
    try {
      const r = await prepare.mutateAsync(withTeachers)
      toast.success(`Año preparado: ${r.groups} grupos, ${r.offerings} asignaturas${withTeachers ? `, ${r.assignments} docentes asignados` : ''}.`)
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const saveSettings = async () => {
    try {
      await settings.mutateAsync({ open, message: message.trim() || null })
      toast.success(open ? 'Pre-inscripción abierta.' : 'Pre-inscripción cerrada.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const saveReqs = async () => {
    if (items.some((i) => !i.name.trim())) {
      toast.error('Cada documento necesita un nombre.')
      return
    }
    try {
      const saved = await reqs.mutateAsync(items.map((i) => ({ id: i.id, name: i.name.trim(), description: i.description.trim() || null, is_required: i.is_required, level_ids: i.level_ids?.length ? i.level_ids : null })))
      setItems(saved.map((r) => ({ key: `r${r.id}`, id: r.id, name: r.name, description: r.description ?? '', is_required: r.required, level_ids: r.level_ids })))
      toast.success('Documentos guardados.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const setItem = (key: string, patch: Partial<Item>) => setItems((list) => list.map((i) => (i.key === key ? { ...i, ...patch } : i)))

  return (
    <div className="space-y-4">
      <Card>
        <CardHeader>
          <CardTitle className="text-base">1. Preparar el {s.target?.name.toLowerCase() ?? 'año siguiente'}</CardTitle>
          <CardDescription>Copia del {s.source?.name.toLowerCase()} los grupos, sus asignaturas e intensidad horaria y los cortes de evaluación. No duplica lo que ya exista; revise la copia en Estructura académica antes de matricular.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          {s.target ? (
            <p className="text-sm" data-testid="setup-status">
              {s.ready ? `Listo: ${s.groups} grupos, ${s.offerings} asignaturas (${s.assigned} con docente) y ${s.cortes} cortes.` : `Aún sin estructura. El ${s.source?.name.toLowerCase()} tiene ${s.source_groups} grupos.`}
            </p>
          ) : <p className="text-sm">Primero cree el año lectivo siguiente en Estructura académica.</p>}
          {editable && s.target && (
            <div className="flex flex-wrap items-center gap-3">
              <label className="flex items-center gap-2 text-sm"><Checkbox checked={withTeachers} onCheckedChange={(v) => setWithTeachers(v === true)} /> Copiar también los docentes y directores de grupo</label>
              <Button onClick={doPrepare} disabled={prepare.isPending}>{prepare.isPending ? <Loader2 className="animate-spin" /> : <Wand2 />} {s.ready ? 'Copiar lo que falte' : 'Preparar el año'}</Button>
            </div>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle className="text-base">2. Pre-inscripción en línea</CardTitle>
          <CardDescription>Formulario público para aspirantes nuevos. Las familias no necesitan cuenta.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          <label className="flex items-center gap-3 text-sm"><Switch checked={open} onCheckedChange={setOpen} disabled={!editable} aria-label="Pre-inscripción abierta" /> {open ? 'Abierta: recibe pre-inscripciones' : 'Cerrada'}</label>
          <div className="space-y-1.5">
            <Label htmlFor="adm-message">Mensaje para las familias <span className="text-muted-foreground font-normal">(opcional)</span></Label>
            <Textarea id="adm-message" rows={2} maxLength={500} value={message} onChange={(e) => setMessage(e.target.value)} disabled={!editable} placeholder="Ej.: inscripciones hasta el 31 de enero." />
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Input readOnly value={o.public_url} aria-label="Enlace público" className="max-w-md font-mono text-xs" />
            <Button variant="outline" size="sm" onClick={() => navigator.clipboard?.writeText(o.public_url).then(() => toast.success('Enlace copiado.'))}><Copy /> Copiar</Button>
            {editable && <Button size="sm" onClick={saveSettings} disabled={settings.isPending}><Save /> Guardar</Button>}
          </div>
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle className="text-base">3. Documentos que se piden</CardTitle>
          <CardDescription>Para admitir a un aspirante, secretaría debe aprobar todos los obligatorios. Puede limitar un documento a ciertos grados.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-2">
          {items.map((i, n) => (
            <div key={i.key} className="grid gap-2 rounded-lg border p-3 md:grid-cols-[1fr_1fr_auto]" data-requirement-row={n}>
              <Input aria-label="Nombre del documento" value={i.name} onChange={(e) => setItem(i.key, { name: e.target.value })} disabled={!editable} />
              <Input aria-label="Indicación para la familia" placeholder="Indicación (opcional)" value={i.description} onChange={(e) => setItem(i.key, { description: e.target.value })} disabled={!editable} />
              <div className="flex items-center gap-3">
                <label className="flex items-center gap-1.5 text-sm"><Checkbox checked={i.is_required} onCheckedChange={(v) => setItem(i.key, { is_required: v === true })} disabled={!editable} /> Obligatorio</label>
                {editable && <Button variant="ghost" size="icon" aria-label={`Quitar ${i.name}`} onClick={() => setItems((l) => l.filter((x) => x.key !== i.key))}><Trash2 /></Button>}
              </div>
              <div className="flex flex-wrap gap-x-3 gap-y-1 md:col-span-3">
                <span className="text-muted-foreground text-xs">Grados:</span>
                {o.levels.map((l) => (
                  <label key={l.id} className="flex items-center gap-1 text-xs">
                    <Checkbox disabled={!editable} checked={!i.level_ids || i.level_ids.includes(l.id)}
                      onCheckedChange={(v) => {
                        const all = o.levels.map((x) => x.id)
                        const current = i.level_ids ?? all
                        const next = v === true ? [...current, l.id] : current.filter((x) => x !== l.id)
                        setItem(i.key, { level_ids: next.length === all.length ? null : next })
                      }} /> {l.name}
                  </label>
                ))}
              </div>
            </div>
          ))}
          {editable && (
            <div className="flex gap-2">
              <Button variant="outline" size="sm" onClick={() => setItems((l) => [...l, { key: `n${Date.now()}`, name: '', description: '', is_required: true, level_ids: null }])}><Plus /> Agregar documento</Button>
              <Button size="sm" onClick={saveReqs} disabled={reqs.isPending}>{reqs.isPending ? <Loader2 className="animate-spin" /> : <Save />} Guardar documentos</Button>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}
