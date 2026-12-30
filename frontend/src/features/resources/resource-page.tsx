import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { ArchiveRestore, ArrowLeft, Ban, Download, ExternalLink, Loader2, Pencil, Send, Sparkle, Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { ErrorState } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { openResource, useResource, useResourceActions, useResourceOptions } from './api'
import { FORMAT, formatDay, formatSize } from './logic'
import { FormatIcon, ResourceBadges, StarInput, Stars } from './parts'
import { ResourceDialog } from './resource-dialog'
import type { ResourceDetail } from './types'

export function ResourcePage() {
  const id = Number(useParams().id)
  const query = useResource(id)
  const options = useResourceOptions()
  const actions = useResourceActions()
  const navigate = useNavigate()
  const [editing, setEditing] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [retiring, setRetiring] = useState(false)

  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data || !options.data) return <Skeleton className="h-96 w-full" />
  const r = query.data

  const run = async (fn: () => Promise<unknown>, ok: string) => {
    try {
      await fn()
      toast.success(ok)
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const open = () => run(() => openResource(r), r.kind === 'link' ? 'Enlace abierto en otra pestaña.' : 'Descarga iniciada.')

  return (
    <div className="space-y-4">
      <Button variant="ghost" size="sm" asChild><Link to="/recursos"><ArrowLeft /> Biblioteca</Link></Button>
      <Card>
        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
          <div className="flex min-w-0 items-start gap-3">
            <span className="bg-muted flex size-11 shrink-0 items-center justify-center rounded-lg"><FormatIcon format={r.format} className="size-5" /></span>
            <div className="min-w-0 space-y-1">
              <CardTitle className="flex flex-wrap items-center gap-2 text-xl">{r.title} <ResourceBadges r={r} /></CardTitle>
              <CardDescription>
                {FORMAT[r.format].label}{r.file_name && ` · ${r.file_name} (${formatSize(r.size)})`} · {[r.subject?.name ?? 'General', r.level?.name ?? 'Todos los grados'].join(' · ')} · aportado por {r.owner} el {formatDay(r.created_at)}
              </CardDescription>
              <div className="flex flex-wrap items-center gap-3 pt-1">
                <Stars value={r.rating_avg} count={r.rating_count} size="md" />
                <span className="text-muted-foreground text-sm">{r.uses} uso{r.uses === 1 ? '' : 's'} · en {r.units} unidad{r.units === 1 ? '' : 'es'} de planeación</span>
              </div>
            </div>
          </div>
          <div className="flex flex-wrap gap-2">
            {!r.removed && <Button onClick={open}>{r.kind === 'link' ? <ExternalLink /> : <Download />} {r.kind === 'link' ? 'Abrir enlace' : 'Descargar'}</Button>}
            {r.can.edit && <Button variant="outline" onClick={() => setEditing(true)}><Pencil /> Editar</Button>}
            {r.can.edit && <Button variant="ghost" onClick={() => setConfirmDelete(true)}><Trash2 /> Eliminar</Button>}
          </div>
        </CardHeader>
        <CardContent className="space-y-3 text-sm">
          {r.removed && (
            <p className="border-destructive/40 bg-destructive/5 rounded-lg border p-3" role="status">
              <strong>Retirado por coordinación</strong> el {formatDay(r.removed.at)}. Motivo: {r.removed.reason}
            </p>
          )}
          {r.description && <p className="whitespace-pre-line">{r.description}</p>}
          <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[auto_1fr]">
            {r.tags.length > 0 && <><dt className="text-muted-foreground">Temas</dt><dd className="flex flex-wrap gap-1">{r.tags.map((t) => <Badge key={t} variant="secondary">{t}</Badge>)}</dd></>}
            {r.competence && <><dt className="text-muted-foreground">Competencia</dt><dd>{r.competence}</dd></>}
            {r.dba && <><dt className="text-muted-foreground">DBA</dt><dd>{r.dba}</dd></>}
            {r.kind === 'link' && r.url && <><dt className="text-muted-foreground">Enlace</dt><dd className="break-all">{r.url}</dd></>}
            {r.is_mine && <><dt className="text-muted-foreground">Quién lo ve</dt><dd>{r.visibility_label}</dd></>}
          </dl>
        </CardContent>
      </Card>

      <div className="grid gap-4 lg:grid-cols-2">
        {r.can.share && options.data.offerings.length > 0 && <ShareCard r={r} offerings={options.data.offerings} />}
        {r.can.rate && <RateCard r={r} />}
        {r.can.curate && (
          <Card>
            <CardHeader>
              <CardTitle className="text-base">Curaduría</CardTitle>
              <CardDescription>Destaque los mejores recursos o retire los que no sean adecuados. El autor recibe un aviso.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-wrap gap-2">
              {r.removed ? (
                <Button variant="outline" onClick={() => run(() => actions.restore.mutateAsync(r.id), 'Recurso restaurado.')}><ArchiveRestore /> Restaurar</Button>
              ) : (
                <>
                  <Button variant="outline" onClick={() => run(() => actions.feature.mutateAsync({ id: r.id, featured: !r.featured }), r.featured ? 'Ya no está destacado.' : 'Recurso destacado.')}>
                    <Sparkle /> {r.featured ? 'Quitar destacado' : 'Destacar'}
                  </Button>
                  <Button variant="outline" className="text-destructive" onClick={() => setRetiring(true)}><Ban /> Retirar</Button>
                </>
              )}
            </CardContent>
          </Card>
        )}
      </div>

      <Card>
        <CardHeader><CardTitle className="text-base">Comentarios de los docentes</CardTitle></CardHeader>
        <CardContent>
          {r.ratings.length === 0 ? <p className="text-muted-foreground text-sm">Aún no hay comentarios.</p> : (
            <ul className="divide-y" aria-label="Comentarios">
              {r.ratings.map((c, i) => (
                <li key={i} className="space-y-1 py-3 first:pt-0">
                  <div className="flex flex-wrap items-center gap-2 text-sm"><span className="font-medium">{c.user}</span><Stars value={c.stars} /><span className="text-muted-foreground text-xs">{formatDay(c.at)}</span></div>
                  <p className="text-sm">{c.comment}</p>
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>

      {editing && <ResourceDialog options={options.data} resource={r} onClose={() => setEditing(false)} />}
      {retiring && <RetireDialog title={r.title} onClose={() => setRetiring(false)} onConfirm={(reason) => actions.retire.mutateAsync({ id: r.id, reason })} />}
      <AlertDialog open={confirmDelete} onOpenChange={setConfirmDelete}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>¿Eliminar este recurso?</AlertDialogTitle>
            <AlertDialogDescription>Se borra el archivo y desaparece de la biblioteca, de las planeaciones y de lo publicado a los estudiantes.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={() => run(async () => { await actions.remove.mutateAsync(r.id); navigate('/recursos') }, 'Recurso eliminado.')}>Eliminar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}

function RateCard({ r }: { r: ResourceDetail }) {
  const actions = useResourceActions()
  const [stars, setStars] = useState(r.my_rating ?? 0)
  const [comment, setComment] = useState(r.my_comment ?? '')
  const save = async () => {
    try {
      await actions.rate.mutateAsync({ id: r.id, stars, comment: comment.trim() || null })
      toast.success('Gracias por calificar el recurso.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">{r.my_rating ? 'Su calificación' : 'Califique este recurso'}</CardTitle>
        <CardDescription>Ayuda a que otros docentes encuentren los mejores materiales.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        <StarInput value={stars} onChange={setStars} />
        <div>
          <Label htmlFor="rate-comment">Comentario (opcional)</Label>
          <Textarea id="rate-comment" rows={2} maxLength={500} value={comment} onChange={(e) => setComment(e.target.value)} className="mt-1.5" placeholder="¿Cómo le funcionó en clase?" />
        </div>
        <Button onClick={save} disabled={stars === 0 || actions.rate.isPending}>{actions.rate.isPending && <Loader2 className="animate-spin" />} Guardar calificación</Button>
      </CardContent>
    </Card>
  )
}

function ShareCard({ r, offerings }: { r: ResourceDetail; offerings: { id: number; label: string }[] }) {
  const actions = useResourceActions()
  const free = offerings.filter((o) => !r.shares.some((s) => s.offering_id === o.id))
  const [offering, setOffering] = useState('')
  const [note, setNote] = useState('')
  const share = async () => {
    try {
      await actions.share.mutateAsync({ id: r.id, offering: Number(offering), note: note.trim() || null })
      toast.success('Publicado: sus estudiantes ya lo ven en «Mis recursos».')
      setOffering('')
      setNote('')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Publicar para mis estudiantes</CardTitle>
        <CardDescription>Los estudiantes del grupo lo verán en «Mis recursos» y recibirán un aviso.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {r.shares.length > 0 && (
          <ul className="space-y-1 text-sm" aria-label="Publicado en">
            {r.shares.map((s) => (
              <li key={s.id} className="bg-muted/50 flex items-center gap-2 rounded-md px-2 py-1">
                <span className="flex-1">{s.label}{s.note && <span className="text-muted-foreground"> — {s.note}</span>}</span>
                <Button variant="ghost" size="icon" className="size-7" aria-label={`Retirar publicación de ${s.label}`}
                  onClick={() => actions.unshare.mutateAsync({ shareId: s.id, resourceId: r.id }).then(() => toast.success('Publicación retirada.'), (e) => toast.error(errorText(e)))}><X className="size-3.5" /></Button>
              </li>
            ))}
          </ul>
        )}
        {free.length > 0 ? (
          <>
            <Choice ariaLabel="Asignatura y grupo" value={offering} onChange={setOffering} placeholder="Elija la asignatura y el grupo" options={free.map((o) => ({ value: String(o.id), label: o.label }))} />
            <Input aria-label="Indicación para los estudiantes" maxLength={300} value={note} onChange={(e) => setNote(e.target.value)} placeholder="Indicación (opcional): leer antes de la clase del lunes" />
            <Button onClick={share} disabled={!offering || actions.share.isPending}><Send /> Publicar</Button>
          </>
        ) : <p className="text-muted-foreground text-sm">Ya está publicado en todas sus asignaturas.</p>}
      </CardContent>
    </Card>
  )
}

export function RetireDialog({ title, onClose, onConfirm }: { title: string; onClose: () => void; onConfirm: (reason: string) => Promise<unknown> }) {
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const submit = async () => {
    if (reason.trim().length < 5) return setError('Explique el motivo (al menos 5 caracteres).')
    setSaving(true)
    try {
      await onConfirm(reason.trim())
      toast.success('Retirado. El autor recibió el aviso con el motivo.')
      onClose()
    } catch (e) {
      setError(errorText(e))
    } finally {
      setSaving(false)
    }
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Retirar «{title}»</DialogTitle>
          <DialogDescription>Deja de verse en la biblioteca, en las sugerencias y para los estudiantes. Puede restaurarlo después.</DialogDescription>
        </DialogHeader>
        <div>
          <Label htmlFor="retire-reason">Motivo</Label>
          <Textarea id="retire-reason" rows={3} maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} className="mt-1.5" />
          {error && <p className="text-destructive mt-1 text-sm" role="alert">{error}</p>}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button variant="destructive" onClick={submit} disabled={saving}>{saving && <Loader2 className="animate-spin" />} Retirar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
