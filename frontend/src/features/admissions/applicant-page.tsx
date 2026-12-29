import { useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, CalendarClock, Check, CheckCircle2, Circle, Clock, Download, FileDown, KeyRound, Loader2, Plus, Receipt, Trash2, Upload, X } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { api, downloadApplicantDocument, downloadApplicantPayment, downloadSheet, useAdmissionAction, useApplicant } from './api'
import { APPLICANT_CLASS, CONCEPTS, fileProblem, money, routeSteps, VALIDATIONS } from './logic'
import type { ApplicantDetail, Concept, EnrollResult, PaymentSupport, TrackDocument, ValidationResult } from './types'

const ACCEPT = ['pdf', 'jpg', 'jpeg', 'png']
const today = () => new Date().toLocaleDateString('en-CA')
const toLocal = (iso: string | null) => (iso ? iso.slice(0, 16) : '')

/** Ficha del aspirante: la ruta de admisión paso a paso. */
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
          <p className="text-muted-foreground text-sm"><span className="font-mono">{a.code}</span> · Aspira a {a.level.name} · {a.academic_period}{a.invited && ' · Inscrito por invitación'}</p>
        </div>
        <Badge className={`${APPLICANT_CLASS[a.status]} text-sm`}>{a.status_label}</Badge>
      </div>
      <RouteCard a={a} />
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
              <CardTitle className="text-base">1. Documentos <span className="text-muted-foreground text-sm font-normal">· Secretaría</span></CardTitle>
              <CardDescription>{a.progress.approved} de {a.progress.required} obligatorios aprobados{a.progress.missing.length > 0 && ` · faltan: ${a.progress.missing.join(', ')}`}.</CardDescription>
            </CardHeader>
            <CardContent className="space-y-2">
              {a.documents.map((d) => <DocumentRow key={d.id} a={a} d={d} />)}
            </CardContent>
          </Card>
          <InterviewCard a={a} />
          <ValidationCard a={a} />
          <PaymentCard a={a} />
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
          <AppointmentsCard a={a} />
          <StatusCard a={a} />
          <EnrollCard a={a} />
        </div>
      </div>
    </div>
  )
}

function RouteCard({ a }: { a: ApplicantDetail }) {
  const steps = routeSteps(a)
  const next = steps.find((s) => !s.done)
  return (
    <Card className="py-4">
      <CardContent>
        <ol className="grid gap-2 sm:grid-cols-4 lg:grid-cols-7" aria-label="Ruta de admisión">
          {steps.map((s, i) => (
            <li key={s.key} data-step={s.key} data-done={s.done} className={`flex items-start gap-2 rounded-md p-1.5 text-sm ${next?.key === s.key && !['rejected', 'withdrawn'].includes(a.status) ? 'bg-primary/10' : ''}`}>
              {s.done ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" /> : <Circle className="text-muted-foreground mt-0.5 size-4 shrink-0" />}
              <span><span className="font-medium">{i + 1}. {s.label}</span><span className="text-muted-foreground block text-xs">{s.who}</span></span>
            </li>
          ))}
        </ol>
      </CardContent>
    </Card>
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

/** Secretaría agenda la entrevista con psicología y la cita con coordinación académica. */
function AppointmentsCard({ a }: { a: ApplicantDetail }) {
  const ps = a.appointments.psychology
  const co = a.appointments.coordination
  const [f, setF] = useState({
    interview_at: toLocal(ps.at), interview_place: ps.place ?? '', interviewer_id: ps.user_id ? String(ps.user_id) : (a.staff?.psychology.length === 1 ? String(a.staff.psychology[0].id) : ''),
    coord_at: toLocal(co.at), coord_place: co.place ?? '', coordinator_id: co.user_id ? String(co.user_id) : (a.staff?.coordination.length === 1 ? String(a.staff.coordination[0].id) : ''),
  })
  const save = useAdmissionAction(api.appointments)
  const set = (k: keyof typeof f, v: string) => setF((p) => ({ ...p, [k]: v }))
  const submit = async () => {
    try {
      await save.mutateAsync({
        id: a.id,
        ...(f.interview_at && f.interview_at !== toLocal(ps.at) ? { interview_at: f.interview_at.replace('T', ' ') } : {}),
        interview_place: f.interview_place.trim() || undefined, interviewer_id: f.interviewer_id ? Number(f.interviewer_id) : undefined,
        ...(f.coord_at && f.coord_at !== toLocal(co.at) ? { coord_at: f.coord_at.replace('T', ' ') } : {}),
        coord_place: f.coord_place.trim() || undefined, coordinator_id: f.coordinator_id ? Number(f.coordinator_id) : undefined,
      })
      toast.success('Citas guardadas. Se avisó a la familia por correo.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const line = (label: string, ap: typeof ps) => (
    <p className="text-sm"><span className="text-muted-foreground">{label}: </span>{ap.at ? <><strong className="font-medium">{formatDateTime(ap.at)}</strong>{ap.place && ` · ${ap.place}`}{ap.user && ` · ${ap.user}`}</> : 'sin agendar'}</p>
  )
  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><CalendarClock className="size-4" /> 2. Citas <span className="text-muted-foreground text-sm font-normal">· Secretaría</span></CardTitle>
        <CardDescription>Entrevista con psicología y cita con coordinación académica.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {line('Psicología', ps)}
        {line('Coordinación', co)}
        {a.can.schedule && a.staff && (
          <div className="space-y-3 border-t pt-3">
            {a.progress.missing.length > 0 && <p className="text-xs text-amber-700 dark:text-amber-300">Aún faltan documentos obligatorios aprobados; puede agendar igual.</p>}
            <fieldset className="space-y-1.5">
              <legend className="text-sm font-medium">Entrevista con psicología</legend>
              <Input aria-label="Fecha de la entrevista con psicología" type="datetime-local" value={f.interview_at} onChange={(e) => set('interview_at', e.target.value)} />
              <Choice ariaLabel="Psicóloga u orientador" value={f.interviewer_id} onChange={(v) => set('interviewer_id', v)} placeholder="¿Quién atiende?"
                options={a.staff.psychology.map((u) => ({ value: String(u.id), label: u.name }))} />
              <Input aria-label="Lugar de la entrevista" placeholder="Lugar (ej.: oficina de psicología)" value={f.interview_place} onChange={(e) => set('interview_place', e.target.value)} />
            </fieldset>
            <fieldset className="space-y-1.5">
              <legend className="text-sm font-medium">Cita con coordinación académica</legend>
              <Input aria-label="Fecha de la cita con coordinación" type="datetime-local" value={f.coord_at} onChange={(e) => set('coord_at', e.target.value)} />
              <Choice ariaLabel="Coordinador académico" value={f.coordinator_id} onChange={(v) => set('coordinator_id', v)} placeholder="¿Quién atiende?"
                options={a.staff.coordination.map((u) => ({ value: String(u.id), label: u.name }))} />
              <Input aria-label="Lugar de la cita con coordinación" placeholder="Lugar (ej.: coordinación académica)" value={f.coord_place} onChange={(e) => set('coord_place', e.target.value)} />
            </fieldset>
            <Button size="sm" disabled={save.isPending || (!f.interview_at && !f.coord_at)} onClick={submit}>{save.isPending && <Loader2 className="animate-spin" />} {ps.at || co.at ? 'Guardar citas' : 'Agendar citas'}</Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

/** Psicología registra el test de la entrevista; quien decide ve solo el concepto y las recomendaciones. */
function InterviewCard({ a }: { a: ApplicantDetail }) {
  const iv = a.interview
  const template = iv.template ?? []
  const previous = Object.fromEntries((iv.test ?? []).map((q) => [q.key, q.answer]))
  const [answers, setAnswers] = useState<Record<string, string | number | null>>(() => Object.fromEntries(template.map((q) => [q.key, previous[q.key] ?? (q.type === 'scale' ? null : '')])))
  const [concept, setConcept] = useState<string>(iv.concept ?? '')
  const [recommendations, setRecommendations] = useState(iv.recommendations ?? '')
  const [notes, setNotes] = useState(iv.notes ?? '')
  const [editing, setEditing] = useState(!iv.done_at)
  const save = useAdmissionAction(api.interviewTest)
  const canEdit = a.can.interview && template.length > 0
  const missing = template.filter((q) => answers[q.key] === null || answers[q.key] === '' || answers[q.key] === undefined).length
  const submit = async () => {
    try {
      await save.mutateAsync({ id: a.id, answers, concept, recommendations: recommendations.trim() || undefined, notes: notes.trim() || undefined })
      setEditing(false)
      toast.success('Test de la entrevista guardado. Coordinación ya puede validar.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <Card data-testid="interview-card">
      <CardHeader>
        <CardTitle className="text-base">3. Entrevista con psicología <span className="text-muted-foreground text-sm font-normal">· Psicología</span></CardTitle>
        <CardDescription>
          {iv.done_at ? `Registrada por ${iv.by} · ${formatDateTime(iv.done_at)}.` : 'Pendiente: sin el test de la entrevista no avanza la ruta de admisión.'}
          {a.can.interview && ' El test y las notas son reservados de psicología; coordinación ve el concepto y las recomendaciones.'}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {iv.concept_label && (
          <div className="rounded-lg border p-3 text-sm">
            <div><span className="text-muted-foreground">Concepto: </span><strong className="font-medium" data-testid="interview-concept">{iv.concept_label}</strong></div>
            {iv.recommendations && <p className="mt-1"><span className="text-muted-foreground">Recomendaciones: </span>{iv.recommendations}</p>}
          </div>
        )}
        {!iv.concept_label && !canEdit && <p className="text-muted-foreground text-sm">{iv.done_at ? 'El detalle es reservado de psicología.' : 'Aún sin registrar.'}</p>}
        {canEdit && !editing && iv.done_at && <Button size="sm" variant="outline" onClick={() => setEditing(true)}>Ver o editar el test</Button>}
        {canEdit && editing && (
          <div className="space-y-3">
            {template.map((q, i) => (
              <div key={q.key} className="space-y-1.5" data-question={q.key}>
                <Label htmlFor={`q-${q.key}`}>{i + 1}. {q.text}</Label>
                {q.type === 'scale' ? (
                  <div className="flex items-center gap-1" role="radiogroup" aria-label={q.text}>
                    {[1, 2, 3, 4, 5].map((n) => (
                      <Button key={n} type="button" size="sm" role="radio" aria-checked={answers[q.key] === n} variant={answers[q.key] === n ? 'default' : 'outline'} className="w-9"
                        onClick={() => setAnswers((p) => ({ ...p, [q.key]: n }))}>{n}</Button>
                    ))}
                    <span className="text-muted-foreground ml-2 text-xs">1 = bajo · 5 = alto</span>
                  </div>
                ) : (
                  <Textarea id={`q-${q.key}`} rows={2} maxLength={2000} value={String(answers[q.key] ?? '')} onChange={(e) => setAnswers((p) => ({ ...p, [q.key]: e.target.value }))} />
                )}
              </div>
            ))}
            <div className="grid gap-3 border-t pt-3 sm:grid-cols-2">
              <div className="space-y-1.5">
                <Label>Concepto</Label>
                <Choice ariaLabel="Concepto de la entrevista" value={concept} onChange={setConcept} placeholder="Elija el concepto"
                  options={(Object.keys(CONCEPTS) as Concept[]).map((c) => ({ value: c, label: CONCEPTS[c] }))} />
              </div>
              <div className="space-y-1.5 sm:col-span-2">
                <Label htmlFor="iv-rec">Recomendaciones para coordinación {concept === 'favorable' && <span className="text-muted-foreground font-normal">(opcional)</span>}</Label>
                <Textarea id="iv-rec" rows={2} value={recommendations} onChange={(e) => setRecommendations(e.target.value)} />
              </div>
              <div className="space-y-1.5 sm:col-span-2">
                <Label htmlFor="iv-notes">Notas privadas de psicología <span className="text-muted-foreground font-normal">(opcional; nadie más las ve)</span></Label>
                <Textarea id="iv-notes" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
              </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <Button size="sm" disabled={save.isPending || !concept || missing > 0} onClick={submit}>{save.isPending && <Loader2 className="animate-spin" />} Guardar test</Button>
              {missing > 0 && <span className="text-muted-foreground text-xs">Faltan {missing} respuesta(s).</span>}
              {iv.done_at && <Button size="sm" variant="ghost" onClick={() => setEditing(false)}>Cancelar</Button>}
            </div>
          </div>
        )}
        {a.can.interview && template.length > 0 && !['in_process', 'waitlisted'].includes(a.status) && !iv.done_at && (
          <p className="text-muted-foreground text-xs">Se registra cuando secretaría agenda la entrevista.</p>
        )}
      </CardContent>
    </Card>
  )
}

/** Coordinación académica valida y fija los compromisos con la familia. */
function ValidationCard({ a }: { a: ApplicantDetail }) {
  const v = a.validation
  const [result, setResult] = useState<string>(v.result ?? '')
  const [notes, setNotes] = useState(v.notes ?? '')
  const [items, setItems] = useState<string[]>(v.commitments.length ? v.commitments : [''])
  const [accepted, setAccepted] = useState(v.accepted)
  const [editing, setEditing] = useState(!v.at)
  const save = useAdmissionAction(api.validate)
  const submit = async () => {
    try {
      await save.mutateAsync({ id: a.id, result, notes: notes.trim() || undefined, commitments: items.map((i) => i.trim()).filter(Boolean), accepted })
      setEditing(false)
      toast.success('Validación guardada.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const canEdit = a.can.validate
  return (
    <Card data-testid="validation-card">
      <CardHeader>
        <CardTitle className="text-base">4. Validación y compromisos <span className="text-muted-foreground text-sm font-normal">· Coordinación académica</span></CardTitle>
        <CardDescription>{v.at ? `${v.result_label} · ${v.by} · ${formatDateTime(v.at)}` : a.interview.done_at ? 'Pendiente.' : 'Disponible cuando psicología registre el test de la entrevista.'}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {v.at && !editing && (
          <div className="space-y-2 text-sm">
            {v.notes && <p><span className="text-muted-foreground">Observaciones: </span>{v.notes}</p>}
            {v.commitments.length > 0 && (
              <>
                <ul className="list-disc space-y-0.5 pl-5">{v.commitments.map((c, i) => <li key={i}>{c}</li>)}</ul>
                <Badge variant="outline" className={v.accepted ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'}>{v.accepted ? 'Aceptados por la familia' : 'La familia aún no los acepta'}</Badge>
              </>
            )}
            {canEdit && <div><Button size="sm" variant="outline" onClick={() => setEditing(true)}>Editar</Button></div>}
          </div>
        )}
        {canEdit && editing && a.interview.done_at && (
          <div className="space-y-3">
            <Choice ariaLabel="Resultado de la validación" value={result} onChange={setResult} placeholder="Resultado"
              options={(Object.keys(VALIDATIONS) as ValidationResult[]).map((r) => ({ value: r, label: VALIDATIONS[r] }))} />
            <Textarea aria-label="Observaciones de coordinación" rows={2} placeholder={result === 'not_approved' ? 'Motivo (obligatorio; uso interno)' : 'Observaciones (uso interno, opcional)'} value={notes} onChange={(e) => setNotes(e.target.value)} />
            <div className="space-y-1.5">
              <Label>Compromisos de la familia y el aspirante {result !== 'with_commitments' && <span className="text-muted-foreground font-normal">(opcional)</span>}</Label>
              {items.map((it, i) => (
                <div key={i} className="flex gap-2">
                  <Input aria-label={`Compromiso ${i + 1}`} placeholder="Ej.: asistir a la escuela de padres" value={it} onChange={(e) => setItems((l) => l.map((x, j) => (j === i ? e.target.value : x)))} />
                  {items.length > 1 && <Button size="icon" variant="ghost" aria-label={`Quitar compromiso ${i + 1}`} onClick={() => setItems((l) => l.filter((_, j) => j !== i))}><Trash2 /></Button>}
                </div>
              ))}
              <Button size="sm" variant="ghost" onClick={() => setItems((l) => [...l, ''])}><Plus /> Agregar compromiso</Button>
            </div>
            {items.some((i) => i.trim()) && (
              <label className="flex items-center gap-2 text-sm"><Checkbox checked={accepted} onCheckedChange={(c) => setAccepted(c === true)} aria-label="La familia aceptó los compromisos" /> La familia y el aspirante aceptaron estos compromisos en la cita</label>
            )}
            <div className="flex gap-2">
              <Button size="sm" disabled={save.isPending || !result} onClick={submit}>{save.isPending && <Loader2 className="animate-spin" />} Guardar validación</Button>
              {v.at && <Button size="sm" variant="ghost" onClick={() => setEditing(false)}>Cancelar</Button>}
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

/** Coordinación cambia el estado: en proceso, admitido, lista de espera o no admitido. */
function StatusCard({ a }: { a: ApplicantDetail }) {
  const [note, setNote] = useState('')
  const decide = useAdmissionAction(api.decide)
  const withdraw = useAdmissionAction(api.withdraw)
  const open = ['submitted', 'in_process', 'waitlisted', 'admitted', 'rejected'].includes(a.status)
  const run = async (decision: 'in_process' | 'admitted' | 'waitlisted' | 'rejected') => {
    try {
      await decide.mutateAsync({ id: a.id, decision, note: note.trim() || undefined })
      setNote('')
      toast.success({ in_process: 'Estado: en proceso.', admitted: 'Aspirante admitido. Se avisó a la familia para que realice el pago.', waitlisted: 'Aspirante en lista de espera.', rejected: 'Aspirante no admitido.' }[decision])
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const blocked = a.blockers.length > 0
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">5. Estado <span className="text-muted-foreground text-sm font-normal">· Coordinación</span></CardTitle>
        <CardDescription>{a.decision.at ? `${a.status_label} · ${a.decision.by} · ${formatDateTime(a.decision.at)}` : `Cupos libres en ${a.level.name}: ${Math.max(0, a.free_seats)}.`}</CardDescription>
      </CardHeader>
      <CardContent className="space-y-2">
        {a.decision.note && <p className="text-sm">{a.decision.note}</p>}
        {a.can.decide && open && (
          <>
            {a.status !== 'admitted' && blocked && (
              <ul className="space-y-0.5 text-xs text-amber-700 dark:text-amber-300" data-testid="blockers">{a.blockers.map((b) => <li key={b}>• {b}</li>)}</ul>
            )}
            {a.status !== 'admitted' && <Textarea aria-label="Nota de la decisión" rows={2} placeholder="Nota interna (obligatoria si no se admite)" value={note} onChange={(e) => setNote(e.target.value)} />}
            <div className="flex flex-wrap gap-2">
              {a.status !== 'admitted' && <Button size="sm" disabled={decide.isPending || blocked || a.free_seats <= 0} onClick={() => run('admitted')}><Check /> Admitir</Button>}
              {a.status !== 'in_process' && a.status !== 'submitted' && <Button size="sm" variant="outline" disabled={decide.isPending || (a.status === 'admitted' && a.payment.verified > 0)} onClick={() => run('in_process')}>En proceso</Button>}
              {!['waitlisted', 'admitted'].includes(a.status) && <Button size="sm" variant="outline" disabled={decide.isPending} onClick={() => run('waitlisted')}>Lista de espera</Button>}
              {!['rejected', 'admitted'].includes(a.status) && <Button size="sm" variant="ghost" className="text-destructive" disabled={decide.isPending || note.trim().length < 3} onClick={() => run('rejected')}><X /> No admitir</Button>}
            </div>
          </>
        )}
        {a.can.withdraw && open && a.status !== 'rejected' && (
          <Button size="sm" variant="ghost" className="text-muted-foreground" disabled={withdraw.isPending}
            onClick={() => withdraw.mutateAsync({ id: a.id, reason: 'La familia desistió' }).then(() => toast.success('Registrado: la familia desistió.'), (e) => toast.error(errorText(e)))}>
            La familia desistió
          </Button>
        )}
        {!a.can.decide && open && <p className="text-muted-foreground text-xs">El estado lo cambia coordinación académica.</p>}
      </CardContent>
    </Card>
  )
}

/** Secretaría verifica los soportes de pago que sube la familia (o los carga ella misma). */
function PaymentCard({ a }: { a: ApplicantDetail }) {
  const p = a.payment
  const ref = useRef<HTMLInputElement>(null)
  const [form, setForm] = useState({ amount: p.expected ? String(Math.max(0, p.expected - p.verified)) : '', paid_on: today(), reference: '' })
  const upload = useAdmissionAction(api.staffPayment)
  if (!['admitted', 'enrolled'].includes(a.status) && p.supports.length === 0) return null
  const pick = async (file?: File) => {
    if (!file) return
    const problem = fileProblem(file, ACCEPT, 5120)
    if (problem) return void toast.error(problem)
    try {
      await upload.mutateAsync({ id: a.id, file, amount: Number(form.amount), paidOn: form.paid_on, reference: form.reference.trim() || undefined })
      toast.success('Soporte cargado.')
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      if (ref.current) ref.current.value = ''
    }
  }
  return (
    <Card data-testid="payment-card">
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><Receipt className="size-4" /> 6. Pago de la matrícula <span className="text-muted-foreground text-sm font-normal">· Secretaría</span></CardTitle>
        <CardDescription>
          {p.expected !== null ? `Valor: ${money(p.expected)} · verificado: ${money(p.verified)}` : `Sin tarifa de matrícula en Finanzas · verificado: ${money(p.verified)}`}
          {p.complete ? ' · Pago completo.' : p.pending ? ` · ${p.pending} soporte(s) por verificar.` : ''}
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-2">
        {p.supports.length === 0 && <p className="text-muted-foreground text-sm">La familia aún no ha cargado el soporte de pago.</p>}
        {p.supports.map((s) => <PaymentRow key={s.id} a={a} s={s} />)}
        {a.can.upload_payment && (
          <div className="grid gap-2 border-t pt-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
            <div className="space-y-1"><Label htmlFor="pay-amount" className="text-xs">Valor</Label><Input id="pay-amount" inputMode="numeric" value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value.replace(/\D/g, '') })} /></div>
            <div className="space-y-1"><Label htmlFor="pay-date" className="text-xs">Fecha del pago</Label><Input id="pay-date" type="date" max={today()} value={form.paid_on} onChange={(e) => setForm({ ...form, paid_on: e.target.value })} /></div>
            <div className="space-y-1"><Label htmlFor="pay-ref" className="text-xs">Referencia</Label><Input id="pay-ref" value={form.reference} onChange={(e) => setForm({ ...form, reference: e.target.value })} /></div>
            <input ref={ref} type="file" className="hidden" accept=".pdf,.jpg,.jpeg,.png" aria-label="Soporte de pago" onChange={(e) => pick(e.target.files?.[0])} />
            <Button size="sm" variant="outline" disabled={upload.isPending || Number(form.amount) < 1000} onClick={() => ref.current?.click()} title="Cargar el soporte que la familia entregó en físico"><Upload /> Cargar soporte</Button>
          </div>
        )}
      </CardContent>
    </Card>
  )
}

function PaymentRow({ a, s }: { a: ApplicantDetail; s: PaymentSupport }) {
  const [rejecting, setRejecting] = useState(false)
  const [comment, setComment] = useState('')
  const review = useAdmissionAction(api.reviewPayment)
  const act = async (status: 'verified' | 'rejected') => {
    try {
      await review.mutateAsync({ id: a.id, paymentId: s.id!, status, comment: status === 'rejected' ? comment.trim() : undefined })
      toast.success(status === 'verified' ? 'Pago verificado.' : 'Soporte rechazado. Se avisó a la familia.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <div className="rounded-lg border p-3" data-payment={s.amount}>
      <div className="flex flex-wrap items-center gap-2">
        <div className="min-w-0 flex-1 text-sm">
          <div className="flex items-center gap-2 font-medium">
            {s.status === 'verified' ? <CheckCircle2 className="size-4 text-emerald-600" /> : s.status === 'rejected' ? <X className="text-destructive size-4" /> : <Clock className="size-4 text-amber-600" />}
            {money(s.amount)} <span className="text-muted-foreground font-normal">· pagado el {s.paid_on}{s.reference && ` · ref. ${s.reference}`}</span>
          </div>
          <div className="text-muted-foreground text-xs">{s.file_name} · {s.status_label}{s.uploaded_at && ` · cargado ${formatDateTime(s.uploaded_at)}`}</div>
          {s.comment && <div className="text-destructive text-xs">Motivo: {s.comment}</div>}
        </div>
        <Button size="sm" variant="ghost" onClick={() => downloadApplicantPayment(a.id, s.id!, s.file_name).catch((e) => toast.error(errorText(e)))}><Download /> Ver</Button>
        {a.can.verify_payment && s.status === 'pending' && (
          <>
            <Button size="sm" variant="outline" disabled={review.isPending} onClick={() => act('verified')}><Check /> Verificar</Button>
            <Button size="sm" variant="ghost" onClick={() => setRejecting((v) => !v)}><X /> Rechazar</Button>
          </>
        )}
      </div>
      {rejecting && (
        <div className="mt-2 flex gap-2">
          <Input aria-label="Motivo del rechazo del soporte" placeholder="Motivo (la familia lo verá)" value={comment} onChange={(e) => setComment(e.target.value)} />
          <Button size="sm" variant="destructive" disabled={comment.trim().length < 3 || review.isPending} onClick={() => act('rejected')}>Rechazar</Button>
        </div>
      )}
    </div>
  )
}

function EnrollCard({ a }: { a: ApplicantDetail }) {
  const firstFree = a.groups.find((g) => g.free > 0)
  const [group, setGroup] = useState(firstFree ? String(firstFree.id) : '')
  const [result, setResult] = useState<EnrollResult | null>(null)
  const enroll = useAdmissionAction(api.enroll)
  if (a.status === 'enrolled' && a.enrollment) {
    return (
      <Card className="border-emerald-300 dark:border-emerald-800">
        <CardHeader><CardTitle className="text-base">7. Matriculado</CardTitle><CardDescription>Grupo {a.enrollment.group}.</CardDescription></CardHeader>
        <CardContent className="flex flex-wrap gap-2">
          <Button size="sm" onClick={() => downloadSheet(a.enrollment!.id, a.student.name).catch((e) => toast.error(errorText(e)))}><FileDown /> Hoja de matrícula</Button>
          {a.enrollment.student_id && <Button size="sm" variant="outline" asChild><Link to={`/estudiantes/${a.enrollment.student_id}`}>Ficha del estudiante</Link></Button>}
          <AccountDialog result={result} onClose={() => setResult(null)} />
        </CardContent>
      </Card>
    )
  }
  if (a.status !== 'admitted') return null
  const submit = async () => {
    try {
      setResult(await enroll.mutateAsync({ id: a.id, groupId: Number(group) }))
      toast.success('Aspirante matriculado. Los pagos verificados quedaron registrados en Finanzas.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-base">7. Matricular <span className="text-muted-foreground text-sm font-normal">· Coordinación</span></CardTitle>
        <CardDescription>{a.payment.complete ? 'Crea la ficha del estudiante con su acudiente y la cuenta de la familia.' : 'Disponible cuando secretaría verifique el pago de la matrícula.'}</CardDescription>
      </CardHeader>
      {a.can.enroll ? (
        <CardContent className="space-y-2">
          <Choice ariaLabel="Grupo" value={group} onChange={setGroup} options={a.groups.map((g) => ({ value: String(g.id), label: `${g.code} · ${g.free} cupos libres` }))} placeholder="Elija el grupo" />
          <Button size="sm" disabled={!group || enroll.isPending || !a.payment.complete} onClick={submit}>{enroll.isPending && <Loader2 className="animate-spin" />} Matricular en {a.groups.find((g) => String(g.id) === group)?.code ?? '…'}</Button>
        </CardContent>
      ) : <CardContent><p className="text-muted-foreground text-xs">La matrícula la formaliza coordinación académica.</p></CardContent>}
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
