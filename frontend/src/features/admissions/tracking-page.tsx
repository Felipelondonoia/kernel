import { useRef, useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { CalendarClock, CheckCircle2, CircleAlert, Clock, Loader2, Upload } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { usePublicUpload, useTracking } from './api'
import { APPLICANT_CLASS, fileProblem } from './logic'
import { PublicShell } from './public-shell'
import type { TrackDocument, Tracking } from './types'

/** Seguimiento de la pre-inscripción: estado, entrevista y carga de documentos (con código y clave). */
export function TrackingPage() {
  const inst = (useParams().institution ?? '').toUpperCase()
  const [params, setParams] = useSearchParams()
  const code = params.get('codigo') ?? ''
  const token = params.get('clave') ?? ''
  const query = useTracking(inst, code, token)
  const [form, setForm] = useState({ code, token })

  if (!code || !token || query.isError) {
    return (
      <PublicShell>
        <Card>
          <CardHeader><CardTitle>Consultar una pre-inscripción</CardTitle><CardDescription>Abra el enlace que recibió al inscribirse, o escriba el código y la clave.</CardDescription></CardHeader>
          <CardContent>
            <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); setParams({ codigo: form.code.trim().toUpperCase(), clave: form.token.trim() }) }}>
              {query.isError && <p role="alert" className="text-destructive text-sm">No encontramos una pre-inscripción con ese código y clave.</p>}
              <div className="space-y-1.5"><Label htmlFor="t-code">Código</Label><Input id="t-code" className="font-mono uppercase" value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} /></div>
              <div className="space-y-1.5"><Label htmlFor="t-token">Clave</Label><Input id="t-token" value={form.token} onChange={(e) => setForm({ ...form, token: e.target.value })} /></div>
              <Button type="submit">Consultar</Button>
            </form>
          </CardContent>
        </Card>
      </PublicShell>
    )
  }
  if (!query.data) return <PublicShell><Skeleton className="h-96 w-full" /></PublicShell>
  const t = query.data
  const required = t.documents.filter((d) => d.required)
  const okCount = required.filter((d) => d.document?.status === 'approved').length

  return (
    <PublicShell>
      <Card>
        <CardHeader>
          <CardDescription className="font-mono">{t.code}</CardDescription>
          <CardTitle className="text-xl">{t.name}</CardTitle>
          <CardDescription>{t.level} · {t.academic_period}</CardDescription>
        </CardHeader>
        <CardContent className="space-y-3">
          <Badge className={APPLICANT_CLASS[t.status]}>{t.status_label}</Badge>
          <p className="text-sm">{t.message}</p>
          {t.interview && (
            <p className="flex items-center gap-2 rounded-lg border p-3 text-sm"><CalendarClock className="text-primary size-4" /> Entrevista: <strong>{formatDateTime(t.interview.at)}</strong>{t.interview.place && ` · ${t.interview.place}`}</p>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Documentos</CardTitle>
          <CardDescription>{okCount} de {required.length} obligatorios aprobados. Formatos: {t.accept.map((a) => a.toUpperCase()).join(', ')}, hasta {Math.round(t.max_kb / 1024)} MB.</CardDescription>
        </CardHeader>
        <CardContent className="space-y-2">
          {t.documents.map((d) => <DocRow key={d.id} d={d} t={t} inst={inst} code={code} token={token} />)}
        </CardContent>
      </Card>
    </PublicShell>
  )
}

function DocRow({ d, t, inst, code, token }: { d: TrackDocument; t: Tracking; inst: string; code: string; token: string }) {
  const ref = useRef<HTMLInputElement>(null)
  const upload = usePublicUpload(inst, code, token)
  const doc = d.document
  const icon = !doc ? <Clock className="text-muted-foreground size-4" /> : doc.status === 'approved' ? <CheckCircle2 className="size-4 text-emerald-600" /> : doc.status === 'rejected' ? <CircleAlert className="text-destructive size-4" /> : <Clock className="size-4 text-amber-600" />
  const pick = async (file: File | undefined) => {
    if (!file) return
    const problem = fileProblem(file, t.accept, t.max_kb)
    if (problem) {
      toast.error(problem)
      return
    }
    try {
      await upload.mutateAsync({ requirementId: d.id, file })
      toast.success(`${d.name}: cargado. Secretaría lo revisará.`)
    } catch (e) {
      toast.error(errorText(e, 'No fue posible cargar el archivo.'))
    } finally {
      if (ref.current) ref.current.value = ''
    }
  }
  return (
    <div className="flex flex-wrap items-center gap-3 rounded-lg border p-3" data-requirement={d.name}>
      <div className="min-w-0 flex-1">
        <div className="flex items-center gap-2 text-sm font-medium">{icon} {d.name}{!d.required && <span className="text-muted-foreground font-normal">(opcional)</span>}</div>
        <div className="text-muted-foreground text-xs">
          {doc ? `${doc.file_name} · ${doc.status_label}` : 'Sin cargar'}{d.description && !doc ? ` · ${d.description}` : ''}
        </div>
        {doc?.status === 'rejected' && doc.comment && <div className="text-destructive text-xs">Rechazado: {doc.comment}</div>}
      </div>
      {t.can_upload && doc?.status !== 'approved' && (
        <>
          <input ref={ref} type="file" className="hidden" accept={t.accept.map((a) => `.${a}`).join(',')} aria-label={`Archivo: ${d.name}`} onChange={(e) => pick(e.target.files?.[0])} />
          <Button size="sm" variant={doc ? 'outline' : 'default'} onClick={() => ref.current?.click()} disabled={upload.isPending}>
            {upload.isPending ? <Loader2 className="animate-spin" /> : <Upload />} {doc ? 'Reemplazar' : 'Cargar'}
          </Button>
        </>
      )}
    </div>
  )
}
