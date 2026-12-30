import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { useResourceActions } from './api'
import { VISIBILITY, formatSize, isHttpUrl, parseTags } from './logic'
import type { ResourceDetail, ResourceOptions, ResourceRow, Visibility } from './types'

type Errors = Partial<Record<'title' | 'url' | 'file' | 'form', string>>

/** Aportar o editar un recurso: archivo (PDF, imagen, audio, documento) o enlace. */
export function ResourceDialog({ options, resource, onClose, onSaved }: { options: ResourceOptions; resource?: ResourceRow; onClose: () => void; onSaved?: (r: ResourceDetail) => void }) {
  const actions = useResourceActions()
  const [kind, setKind] = useState<'file' | 'link'>(resource?.kind ?? 'file')
  const [title, setTitle] = useState(resource?.title ?? '')
  const [description, setDescription] = useState(resource?.description ?? '')
  const [url, setUrl] = useState(resource?.url ?? '')
  const [file, setFile] = useState<File | null>(null)
  const [subject, setSubject] = useState(resource?.subject ? String(resource.subject.id) : '')
  const [level, setLevel] = useState(resource?.level ? String(resource.level.id) : '')
  const [tags, setTags] = useState((resource?.tags ?? []).join(', '))
  const [competence, setCompetence] = useState(resource?.competence ?? '')
  const [dba, setDba] = useState(resource?.dba ?? '')
  const [visibility, setVisibility] = useState<Visibility>(resource?.visibility ?? 'institution')
  const [errors, setErrors] = useState<Errors>({})
  const saving = actions.create.isPending || actions.update.isPending
  const maxMb = Math.round(options.max_kb / 1024)

  const submit = async () => {
    const e: Errors = {}
    if (title.trim().length < 3) e.title = 'Escriba un título de al menos 3 caracteres.'
    if (kind === 'link' && !isHttpUrl(url)) e.url = 'Escriba un enlace válido que empiece por https://'
    if (kind === 'file' && !resource && !file) e.file = 'Elija el archivo.'
    if (file && file.size > options.max_kb * 1024) e.file = `El archivo supera ${maxMb} MB.`
    if (file && !options.accept.includes(file.name.split('.').pop()?.toLowerCase() ?? '')) e.file = 'Ese formato no se admite.'
    setErrors(e)
    if (Object.keys(e).length) return
    const form = new FormData()
    if (!resource) form.append('kind', kind)
    form.append('title', title.trim())
    form.append('description', description.trim())
    if (kind === 'link') form.append('url', url.trim())
    if (file) form.append('file', file)
    form.append('subject_id', subject)
    form.append('academic_level_id', level)
    parseTags(tags).forEach((t) => form.append('tags[]', t))
    if (!parseTags(tags).length) form.append('tags', '')
    form.append('competence', competence.trim())
    form.append('dba', dba.trim())
    form.append('visibility', visibility)
    try {
      const saved = resource ? await actions.update.mutateAsync({ id: resource.id, form }) : await actions.create.mutateAsync(form)
      toast.success(resource ? 'Recurso actualizado.' : 'Recurso publicado en la biblioteca.')
      onSaved?.(saved)
      onClose()
    } catch (err) {
      const f = fieldErrors(err)
      setErrors({ title: f.title, url: f.url, file: f.file, form: Object.keys(f).length ? undefined : errorText(err) })
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{resource ? 'Editar recurso' : 'Aportar un recurso'}</DialogTitle>
          <DialogDescription>Comparta guías, talleres, lecturas, audios o enlaces con otros docentes.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-4 md:grid-cols-2">
          {!resource && (
            <div className="md:col-span-2" role="radiogroup" aria-label="Tipo de recurso">
              <div className="bg-muted inline-flex gap-1 rounded-lg p-1">
                {(['file', 'link'] as const).map((k) => (
                  <button key={k} type="button" role="radio" aria-checked={kind === k} onClick={() => setKind(k)}
                    className={cn('rounded-md px-3 py-1.5 text-sm', kind === k ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>
                    {k === 'file' ? 'Archivo' : 'Enlace'}
                  </button>
                ))}
              </div>
            </div>
          )}
          <div className="md:col-span-2">
            <Label htmlFor="res-title">Título</Label>
            <Input id="res-title" value={title} maxLength={150} aria-invalid={!!errors.title} onChange={(e) => setTitle(e.target.value)} className="mt-1.5" />
            {errors.title && <p className="text-destructive mt-1 text-sm">{errors.title}</p>}
          </div>
          {kind === 'file' ? (
            <div className="md:col-span-2">
              <Label htmlFor="res-file">{resource ? 'Reemplazar el archivo (opcional)' : 'Archivo'}</Label>
              <Input id="res-file" type="file" accept={options.accept.map((a) => `.${a}`).join(',')} aria-invalid={!!errors.file} onChange={(e) => setFile(e.target.files?.[0] ?? null)} className="mt-1.5" />
              <p className="text-muted-foreground mt-1 text-xs">
                {resource?.file_name && !file ? `Actual: ${resource.file_name} (${formatSize(resource.size)}). ` : ''}PDF, Word, PowerPoint, Excel, imágenes o audio, hasta {maxMb} MB.
              </p>
              {errors.file && <p className="text-destructive mt-1 text-sm">{errors.file}</p>}
            </div>
          ) : (
            <div className="md:col-span-2">
              <Label htmlFor="res-url">Enlace</Label>
              <Input id="res-url" type="url" placeholder="https://" value={url} aria-invalid={!!errors.url} onChange={(e) => setUrl(e.target.value)} className="mt-1.5" />
              {errors.url && <p className="text-destructive mt-1 text-sm">{errors.url}</p>}
            </div>
          )}
          <div className="md:col-span-2">
            <Label htmlFor="res-desc">Descripción</Label>
            <Textarea id="res-desc" rows={2} maxLength={2000} value={description} onChange={(e) => setDescription(e.target.value)} className="mt-1.5" placeholder="Para qué sirve y cómo usarlo en clase." />
          </div>
          <div>
            <Label htmlFor="res-subject">Asignatura</Label>
            <Choice id="res-subject" className="mt-1.5 w-full" value={subject || 'none'} onChange={(v) => setSubject(v === 'none' ? '' : v)}
              options={[{ value: 'none', label: 'General (sin asignatura)' }, ...options.subjects.map((s) => ({ value: String(s.id), label: s.name }))]} />
          </div>
          <div>
            <Label htmlFor="res-level">Grado</Label>
            <Choice id="res-level" className="mt-1.5 w-full" value={level || 'none'} onChange={(v) => setLevel(v === 'none' ? '' : v)}
              options={[{ value: 'none', label: 'Todos los grados' }, ...options.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
          </div>
          <div className="md:col-span-2">
            <Label htmlFor="res-tags">Temas</Label>
            <Input id="res-tags" value={tags} onChange={(e) => setTags(e.target.value)} className="mt-1.5" placeholder="Separados por comas: fracciones, números racionales" />
          </div>
          <div>
            <Label htmlFor="res-competence">Competencia</Label>
            <Input id="res-competence" maxLength={200} value={competence} onChange={(e) => setCompetence(e.target.value)} className="mt-1.5" />
          </div>
          <div>
            <Label htmlFor="res-dba">DBA</Label>
            <Input id="res-dba" maxLength={300} value={dba} onChange={(e) => setDba(e.target.value)} className="mt-1.5" placeholder="Derecho Básico de Aprendizaje" />
          </div>
          <div className="md:col-span-2">
            <Label htmlFor="res-visibility">Quién lo ve</Label>
            <Choice id="res-visibility" className="mt-1.5 w-full md:w-72" value={visibility} onChange={(v) => setVisibility(v as Visibility)}
              options={options.visibility.map((v) => ({ value: v.value, label: v.label }))} />
            <p className="text-muted-foreground mt-1 text-xs">{VISIBILITY[visibility].hint}{visibility === 'area' && !subject ? ' Elija la asignatura para saber el área.' : ''}</p>
          </div>
        </div>
        {errors.form && <p className="text-destructive text-sm" role="alert">{errors.form}</p>}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={submit} disabled={saving}>{saving && <Loader2 className="animate-spin" />} {resource ? 'Guardar cambios' : 'Publicar'}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
