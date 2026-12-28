import { useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, CalendarClock, Check, CheckCircle2, Clock, Download, FileDown, KeyRound, Loader2, Upload, X } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { api, downloadApplicantDocument, downloadSheet, useAdmissionAction, useApplicant } from './api'
import { APPLICANT_CLASS, fileProblem } from './logic'
import type { ApplicantDetail, EnrollResult, TrackDocument } from './types'

const ACCEPT = ['pdf', 'jpg', 'jpeg', 'png']

/** Ficha del aspirante: documentos, entrevista, decisión y matrícula. */
export function ApplicantPage() {
  const id = Number(useParams().applicantId)
  const query = useApplicant(id)
  const a = query.data
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!a) return <Skeleton className="h-96 w-full" />
  const st = a.student

  return (
    <div className="space-y-4">
      <Button variant="ghost" size="sm" asChild><Link to="/matricula?vista=aspirantes"><ArrowLeft /> Aspirantes</Link></Button>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight">{st.name}</h1>
          <p className="text-muted-foreground text-sm"><span className="font-mono">{a.code}</span> · Aspira a {a.level.name} · {a.academic_period}</p>
        </div>
        <Badge className={`${APPLICANT_CLASS[a.status]} text-sm`}>{a.status_label}</Badge>
      </div>
      <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <div className="space-y-4">
          <Card>
            <CardHeader><CardTitle className="text-base">Datos</CardTitle></CardHeader>
            <CardContent className="grid gap-4 text-sm sm:grid-cols-2">
              <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt className="text-muted-foreground">Documento</dt><dd>{st.document_type} {st.document_number}</dd>
                <dt className="text-muted-foreground">Nacimiento</dt><dd>{st.birth_date} ({st.age} años)</dd>
                <dt className="text-muted-foreground">Dirección</dt><dd>{st.address ?? '—'}</dd>
                <dt className="text-muted-foreground">Procedencia</dt><dd>{st.previous_school ?? '—'}</dd>
                <dt className="text-muted-foreground">EPS</dt><dd>{st.health_insurer ?? '—'}</dd>
                <dt className="text-muted-foreground">Discapacidad</dt><dd>{st.has_disability ? 'Sí: valorar PIAR al matricular' : 'No reportada'}</dd>
              </dl>
              <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt className="text-muted-foreground">Acudiente</dt><dd>{a.guardian.name} ({a.guardian.relationship})</dd>
                <dt className="text-muted-foreground">Documento</dt><dd>{a.guardian.document}</dd>
                <dt className="text-muted-foreground">Celular</dt><dd>{a.guardian.mobile}</dd>
                <dt className="text-muted-foreground">Correo</dt><dd className="break-all">{a.guardian.email}</dd>
                <dt className="text-muted-foreground">Autorización</dt><dd>{a.consent_at ? `Ley 1581 · ${formatDateTime(a.consent_at)}` : '—'}</dd>
              </dl>
              {st.family_notes && <p className="bg-muted/50 rounded-md p-2 sm:col-span-2"><span className="text-muted-foreground">La familia escribió: </span>{st.family_notes}</p>}
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle className="text-base">Documentos</CardTitle>
              <CardDescription>{a.progress.approved} de {a.progress.required} obligatorios aprobados{a.progress.missing.length > 0 && ` · faltan: ${a.progress.missing.join(', ')}`}.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-2">
              {a.documents.map((d) => <DocumentRow key={d.id} a={a} d={d} />)}
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle className="text-base">Historial</CardTitle></CardHeader>
            <CardContent>
              <ol className="space-y-1.5 text-sm">
                {a.events.map((e, i) => (
                  <li key={i} className="flex gap-2"><span className="text-muted-foreground w-36 shrink-0 text-xs">{formatDateTime(e.at)}</span><span><strong className="font-medium">{e.action}</strong> · {e.by}{e.comment && <span className="text-muted-foreground"> — {e.comment}</span>}</span></li>
                ))}
              </ol>
            </CardContent>
          </Card>
        </div>
        <div className="space-y-4">
          <InterviewCard a={a} />
          <DecisionCard a={a} />
          <EnrollCard a={a} />
        </div>
      </div>
    </div>
  )
}

function DocumentRow({ a, d }: { a: ApplicantDetail; d: TrackDocument }) {
  const ref = useRef<HTMLInputElement>(null)
  const [rejecting, setRejecting] = useState(false)
  const [comment, setComment] = useState('')
  const review = useAdmissionAction(api.reviewDocument)
  const upload = useAdmissionAction(api.staffUpload)
  const doc = d.document
  const act = async (status: 'approved' | 'rejected') => {
    try {
      await review.mutateAsync({ applicantId: a.id, documentId: doc!.id!, status, comment: status === 'rejected' ? comment.trim() : undefined })
      setRejecting(false)
      setComment('')
      toast.success(status === 'approved' ? `${d.name}: aprobado.` : `${d.name}: rechazado. La familia verá el motivo.`)
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const pick = async (file?: File) => {
    if (!file) return
    const p = fileProblem(file, ACCEPT, 5120)
    if (p) return void toast.error(p)
    try {
      await upload.mutateAsync({ id: a.id, requirementId: d.id, file })
      toast.success('Documento cargado.')
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      if (ref.current) ref.current.value = ''
    }
  }
  return (
    <div className="rounded-lg border p-3" data-requirement={d.name}>
      <div className="flex flex-wrap items-center gap-2">
        <div className="min-w-0 flex-1">
          <div className="flex items-center gap-2 text-sm font-medium">
            {!doc ? <Clock className="text-muted-foreground size-4" /> : doc.status === 'approved' ? <CheckCircle2 className="size-4 text-emerald-600" /> : doc.status === 'rejected' ? <X className="text-destructive size-4" /> : <Clock className="size-4 text-amber-600" />}
            {d.name}{!d.required && <span className="text-muted-foreground font-normal">(opcional)</span>}
          </div>
          <div className="text-muted-foreground text-xs">{doc ? `${doc.file_name} · ${doc.status_label}${doc.uploaded_at ? ` · ${formatDateTime(doc.uploaded_at)}` : ''}` : 'Sin cargar'}</div>
          {doc?.comment && <div className="text-destructive text-xs">Motivo: {doc.comment}</div>}
        </div>
        {doc?.id && <Button size="sm" variant="ghost" onClick={() => downloadApplicantDocument(a.id, doc.id!, doc.file_name).catch((e) => toast.error(errorText(e)))}><Download /> Ver</Button>}
        {a.can.review && doc?.id && doc.status !== 'approved' && (
          <>
            <Button size="sm" variant="outline" disabled={review.isPending} onClick={() => act('approved')}><Check /> Aprobar</Button>
            {doc.status !== 'rejected' && <Button size="sm" variant="ghost" onClick={() => setRejecting((v) => !v)}><X /> Rechazar</Button>}
          </>
        )}
        {a.can.upload && doc?.status !== 'approved' && (
          <>
            <input ref={ref} type="file" className="hidden" accept=".pdf,.jpg,.jpeg,.png" aria-label={`Archivo: ${d.name}`} onChange={(e) => pick(e.target.files?.[0])} />
            <Button size="sm" variant="ghost" title="Cargar el documento que la familia trajo en físico" onClick={() => ref.current?.click()} disabled={upload.isPending}><Upload /> Cargar</Button>
          </>
        )}
      </div>
      {rejecting && (
        <div className="mt-2 flex gap-2">
          <Input aria-label={`Motivo del rechazo: ${d.name}`} placeholder="Motivo (la familia lo verá)" value={comment} onChange={(e) => setComment(e.target.value)} />
          <Button size="sm" variant="destructive" disabled={comment.trim().length < 3 || review.isPending} onClick={() => act('rejected')}>Rechazar</Button>
        </div>
      )}
    </div>
  )
}

function InterviewCard({ a }: { a: ApplicantDetail }) {
  const [at, setAt] = useState(a.interview.at ? a.interview.at.slice(0, 16) : '')
  const [place, setPlace] = useState(a.interview.place ?? '')
  const [notes, setNotes] = useState(a.interview.notes ?? '')
  const save = useAdmissionAction(api.interview)
  const canEdit = a.can.interview
  const submit = async (onlyNotes: boolean) => {
    try {
      await save.mutateAsync(onlyNotes ? { id: a.id, notes } : { id: a.id, interview_at: at.replace('T', ' '), place: place.trim() || undefined, notes: notes.trim() || undefined })
      toast.success(onlyNotes ? 'Notas guardadas.' : 'Entrevista programada. La familia la ve en su seguimiento.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  if (!canEdit && !a.interview.at) return null
  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><CalendarClock className="size-4" /> Entrevista</CardTitle>
        {a.interview.at && <CardDescription>{formatDateTime(a.interview.at)}{a.interview.place && ` · ${a.interview.place}`}{a.interview.interviewer && ` · ${a.interview.interviewer}`}</CardDescription>}
      </CardHeader>
      <CardContent className="space-y-2">
        {canEdit && ['submitted', 'interview', 'waitlisted'].includes(a.status) && (
          <>
            <div className="space-y-1.5"><Label htmlFor="iv-at">Fecha y hora</Label><Input id="iv-at" type="datetime-local" value={at} onChange={(e) => setAt(e.target.value)} /></div>
            <div className="space-y-1.5"><Label htmlFor="iv-place">Lugar</Label><Input id="iv-place" value={place} onChange={(e) => setPlace(e.target.value)} placeholder="Ej.: oficina de coordinación" /></div>
          </>
        )}
        {a.interview.notes !== null || canEdit ? (
          <div className="space-y-1.5">
            <Label htmlFor="iv-notes">Notas de la entrevista <span className="text-muted-foreground font-normal">(reservadas; la familia no las ve)</span></Label>
            <Textarea id="iv-notes" rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} disabled={!canEdit} />
          </div>
        ) : null}
        {canEdit && (
          <div className="flex flex-wrap gap-2">
            {['submitted', 'interview', 'waitlisted'].includes(a.status) && <Button size="sm" disabled={!at || save.isPending} onClick={() => submit(false)}>{a.interview.at ? 'Reprogramar' : 'Programar'}</Button>}
            {a.interview.at && <Button size="sm" variant="outline" disabled={save.isPending} onClick={() => submit(true)}>Guardar notas</Button>}
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function DecisionCard({ a }: { a: ApplicantDetail }) {
  const [note, setNote] = useState('')
  const decide = useAdmissionAction(api.decide)
  const withdraw = useAdmissionAction(api.withdraw)
  const open = ['submitted', 'interview', 'waitlisted', 'admitted'].includes(a.status)
  const run = async (decision: 'admitted' | 'waitlisted' | 'rejected') => {
    try {
      await decide.mutateAsync({ id: a.id, decision, note: note.trim() || undefined })
      setNote('')
      toast.success({ admitted: 'Aspirante admitido. Se avisó a secretaría.', waitlisted: 'Aspirante en lista de espera.', rejected: 'Aspirante no admitido.' }[decision])
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">Decisión</CardTitle>
        <CardDescription>{a.decision.at ? `${a.status_label} · ${a.decision.by} · ${formatDateTime(a.decision.at)}` : `Cupos libres en ${a.level.name}: ${Math.max(0, a.free_seats)}.`}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-2">
        {a.decision.note && <p className="text-sm">{a.decision.note}</p>}
        {a.can.decide && open && a.status !== 'admitted' && (
          <>
            <Textarea aria-label="Nota de la decisión" rows={2} placeholder="Nota para la familia (obligatoria si no se admite)" value={note} onChange={(e) => setNote(e.target.value)} />
            {a.progress.approved < a.progress.required && <p className="text-xs text-amber-700 dark:text-amber-300">Para admitir, apruebe primero los documentos obligatorios.</p>}
            <div className="flex flex-wrap gap-2">
              <Button size="sm" disabled={decide.isPending || a.progress.approved < a.progress.required || a.free_seats <= 0} onClick={() => run('admitted')}><Check /> Admitir</Button>
              {a.status !== 'waitlisted' && <Button size="sm" variant="outline" disabled={decide.isPending} onClick={() => run('waitlisted')}>Lista de espera</Button>}
              <Button size="sm" variant="ghost" className="text-destructive" disabled={decide.isPending || note.trim().length < 3} onClick={() => run('rejected')}><X /> No admitir</Button>
            </div>
          </>
        )}
        {a.can.withdraw && open && (
          <Button size="sm" variant="ghost" className="text-muted-foreground" disabled={withdraw.isPending}
            onClick={() => withdraw.mutateAsync({ id: a.id, reason: 'La familia desistió' }).then(() => toast.success('Registrado: la familia desistió.'), (e) => toast.error(errorText(e)))}>
            La familia desistió
          </Button>
        )}
        {!a.can.decide && open && a.status !== 'admitted' && <p className="text-muted-foreground text-xs">La decisión la toma coordinación o rectoría.</p>}
      </CardContent>
    </Card>
  )
}

function EnrollCard({ a }: { a: ApplicantDetail }) {
  const [group, setGroup] = useState(a.groups.find((g) => g.free > 0)?.id ? String(a.groups.find((g) => g.free > 0)!.id) : '')
  const [result, setResult] = useState<EnrollResult | null>(null)
  const enroll = useAdmissionAction(api.enroll)
  if (a.status === 'enrolled' && a.enrollment) {
    return (
      <Card className="border-emerald-300 dark:border-emerald-800">
        <CardHeader><CardTitle className="text-base">Matriculado</CardTitle><CardDescription>Grupo {a.enrollment.group}.</CardDescription></CardHeader>
        <CardContent className="flex flex-wrap gap-2">
          <Button size="sm" onClick={() => downloadSheet(a.enrollment!.id, a.student.name).catch((e) => toast.error(errorText(e)))}><FileDown /> Hoja de matrícula</Button>
          {a.enrollment.student_id && <Button size="sm" variant="outline" asChild><Link to={`/estudiantes/${a.enrollment.student_id}`}>Ficha del estudiante</Link></Button>}
          <AccountDialog result={result} onClose={() => setResult(null)} />
        </CardContent>
      </Card>
    )
  }
  if (a.status !== 'admitted' || !a.can.enroll) return null
  const submit = async () => {
    try {
      setResult(await enroll.mutateAsync({ id: a.id, groupId: Number(group) }))
      toast.success('Aspirante matriculado.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Matricular</CardTitle><CardDescription>Crea la ficha del estudiante con su acudiente y la cuenta de la familia.</CardDescription></CardHeader>
      <CardContent className="space-y-2">
        <Choice ariaLabel="Grupo" value={group} onChange={setGroup} options={a.groups.map((g) => ({ value: String(g.id), label: `${g.code} · ${g.free} cupos libres` }))} placeholder="Elija el grupo" />
        <Button size="sm" disabled={!group || enroll.isPending} onClick={submit}>{enroll.isPending && <Loader2 className="animate-spin" />} Matricular en {a.groups.find((g) => String(g.id) === group)?.code ?? '…'}</Button>
      </CardContent>
    </Card>
  )
}

/** Muestra una sola vez la contraseña temporal de la cuenta de la familia. */
function AccountDialog({ result, onClose }: { result: EnrollResult | null; onClose: () => void }) {
  const acc = result?.account
  return (
    <Dialog open={!!result} onOpenChange={(v) => { if (!v) onClose() }}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2"><KeyRound className="size-5" /> Cuenta de la familia</DialogTitle>
          <DialogDescription>{acc?.temporary_password ? 'Entréguela a la familia. Esta contraseña no se volverá a mostrar; al entrar, deberá cambiarla.' : acc?.existing ? 'La familia ya tenía cuenta: ahora verá al nuevo estudiante.' : 'No se creó cuenta porque el correo ya está en uso. Créela desde Usuarios.'}</DialogDescription>
        </DialogHeader>
        {acc && (
          <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg border p-3 text-sm">
            <dt className="text-muted-foreground">Correo</dt><dd className="font-medium">{acc.email}</dd>
            {acc.temporary_password && <><dt className="text-muted-foreground">Contraseña temporal</dt><dd className="font-mono text-base" data-testid="temp-password">{acc.temporary_password}</dd></>}
          </dl>
        )}
        <DialogFooter>
          {acc?.temporary_password && <Button variant="outline" onClick={() => navigator.clipboard?.writeText(`${acc.email} / ${acc.temporary_password}`).then(() => toast.success('Copiado.'))}>Copiar</Button>}
          <Button onClick={onClose}>Listo</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
