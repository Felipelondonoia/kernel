import { useRef, useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { CalendarClock, CheckCircle2, CircleAlert, Clock, Handshake, Loader2, Receipt, Upload } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { usePublicPayment, usePublicUpload, useTracking } from './api'
import { APPLICANT_CLASS, fileProblem, money } from './logic'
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
          {t.appointments.psychology && (
            <p className="flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm"><CalendarClock className="text-primary size-4" /> Entrevista con psicología: <strong>{formatDateTime(t.appointments.psychology.at)}</strong>{t.appointments.psychology.place && ` · ${t.appointments.psychology.place}`}</p>
          )}
          {t.appointments.coordination && (
            <p className="flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm"><CalendarClock className="text-primary size-4" /> Cita con coordinación académica: <strong>{formatDateTime(t.appointments.coordination.at)}</strong>{t.appointments.coordination.place && ` · ${t.appointments.coordination.place}`}</p>
          )}
        </CardContent>
      </Card>
      {t.commitments && (
        <Card>
          <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Handshake className="size-4" /> Compromisos</CardTitle><CardDescription>Acordados con coordinación académica{t.commitments.accepted ? ' y aceptados por la familia.' : '.'}</CardDescription></CardHeader>
          <CardContent><ul className="list-disc space-y-0.5 pl-5 text-sm">{t.commitments.items.map((c, i) => <li key={i}>{c}</li>)}</ul></CardContent>
        </Card>
      )}
      {t.payment && <PaymentSection t={t} inst={inst} code={code} token={token} />}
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

/** Pago de la matrícula: la familia carga el soporte y secretaría lo verifica. */
function PaymentSection({ t, inst, code, token }: { t: Tracking; inst: string; code: string; token: string }) {
  const p = t.payment!
  const ref = useRef<HTMLInputElement>(null)
  const today = new Date().toLocaleDateString('en-CA')
  const inReview = p.supports.filter((x) => x.status === 'pending').reduce((t, x) => t + x.amount, 0)
  const remaining = p.expected !== null ? Math.max(0, p.expected - p.verified - inReview) : null
  const [f, setF] = useState({ amount: remaining ? String(remaining) : '', paid_on: today, reference: '' })
  // Lo ya cargado cubre el valor: no se ofrece cargar otro soporte mientras secretaría lo revisa.
  const canUpload = p.can_upload && remaining !== 0
  const upload = usePublicPayment(inst, code, token)
  const pick = async (file: File | undefined) => {
    if (!file) return
    const problem = fileProblem(file, t.accept, t.max_kb)
    if (problem) return void toast.error(problem)
    try {
      await upload.mutateAsync({ file, amount: Number(f.amount), paidOn: f.paid_on, reference: f.reference.trim() || undefined })
      toast.success('Soporte cargado. Secretaría lo verificará.')
    } catch (e) {
      toast.error(errorText(e, 'No fue posible cargar el soporte.'))
    } finally {
      if (ref.current) ref.current.value = ''
    }
  }
  return (
    <Card data-testid="family-payment">
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><Receipt className="size-4" /> Pago de la matrícula</CardTitle>
        <CardDescription>
          {p.expected !== null && <>Valor: <strong>{money(p.expected)}</strong>. </>}
          {p.complete ? 'Pago verificado por secretaría.' : p.pending ? 'Secretaría está verificando su soporte.' : 'Después de pagar, cargue aquí el comprobante.'}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {p.instructions && <p className="rounded-lg border bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-100">{p.instructions}</p>}
        {p.supports.map((s, i) => (
          <div key={i} className="rounded-lg border p-3 text-sm">
            <div className="flex items-center gap-2 font-medium">
              {s.status === 'verified' ? <CheckCircle2 className="size-4 text-emerald-600" /> : s.status === 'rejected' ? <CircleAlert className="text-destructive size-4" /> : <Clock className="size-4 text-amber-600" />}
              {money(s.amount)} <span className="text-muted-foreground font-normal">· {s.status_label}</span>
            </div>
            <div className="text-muted-foreground text-xs">{s.file_name} · pagado el {s.paid_on}</div>
            {s.status === 'rejected' && s.comment && <div className="text-destructive text-xs">Rechazado: {s.comment}</div>}
          </div>
        ))}
        {canUpload && (
          <div className="grid gap-2 sm:grid-cols-3">
            <div className="space-y-1"><Label htmlFor="fp-amount">Valor pagado</Label><Input id="fp-amount" inputMode="numeric" value={f.amount} onChange={(e) => setF({ ...f, amount: e.target.value.replace(/\D/g, '') })} /></div>
            <div className="space-y-1"><Label htmlFor="fp-date">Fecha del pago</Label><Input id="fp-date" type="date" max={today} value={f.paid_on} onChange={(e) => setF({ ...f, paid_on: e.target.value })} /></div>
            <div className="space-y-1"><Label htmlFor="fp-ref">Referencia <span className="text-muted-foreground font-normal">(opcional)</span></Label><Input id="fp-ref" value={f.reference} onChange={(e) => setF({ ...f, reference: e.target.value })} /></div>
            <input ref={ref} type="file" className="hidden" accept={t.accept.map((a) => `.${a}`).join(',')} aria-label="Archivo del soporte de pago" onChange={(e) => pick(e.target.files?.[0])} />
            <Button className="sm:col-span-3 sm:w-fit" disabled={upload.isPending || Number(f.amount) < 1000 || !f.paid_on} onClick={() => ref.current?.click()}>
              {upload.isPending ? <Loader2 className="animate-spin" /> : <Upload />} Cargar soporte de pago
            </Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
