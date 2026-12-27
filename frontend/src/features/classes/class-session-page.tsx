import { useMemo, useRef, useState, useSyncExternalStore } from 'react'
import { PiarMark } from '@/features/inclusion/piar-mark'
import { Link, useParams } from 'react-router'
import { ArrowLeft, CheckCheck, DoorOpen, Lock, Mic, MicOff, Plus, Save, Sparkles, Trash2, HeartHandshake } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import { useAddNote, useClassSession, useDeleteNote, useSaveAttendance } from './api'
import { OfflineBanner } from './class-widgets'
import { JournalCard } from './journal-card'
import { NEXT_STATUS, STATUS_LABELS, STATUS_STYLES, longDate } from './labels'
import { NoteDialog } from './note-dialog'
import { outbox, uuid } from './offline'
import type { AttendanceStatus, ClassSessionDetail, NoteInput, SessionNote, SessionStudent } from './types'
import { useOutbox } from './use-outbox'
import { parsePhrase, speechRecognition } from './voice'

export function ClassSessionPage() {
  const { id } = useParams()
  const query = useClassSession(Number(id))
  const d = query.data
  useBreadcrumbLabel(`/mis-clases/clase/${id}`, d ? `${d.offering.subject.name} · ${d.offering.group?.code ?? ''}` : undefined)
  if (!d && query.isLoading) return <Skeleton className="h-96 rounded-xl" />
  if (!d) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  return <ClassSession key={d.id} session={d} stale={query.isError} />
}

const TONE_STYLES = {
  positive: 'border-success/40 text-success',
  negative: 'border-destructive/40 text-destructive',
  neutral: 'text-muted-foreground',
} as const

function ClassSession({ session: s, stale }: { session: ClassSessionDetail; stale: boolean }) {
  const { user, can } = useAuth()
  const userId = user?.id ?? 0
  const sync = useOutbox(userId)
  const outboxItems = useSyncExternalStore(outbox.subscribe, outbox.items)
  const queued = useMemo(() => outboxItems.filter((i) => i.sessionId === s.id && i.userId === userId), [outboxItems, s.id, userId])
  const queuedAttendance = queued.find((i) => i.kind === 'attendance')
  const editable = s.can_record || s.can_correct

  // Asistencia mostrada: lo guardado, lo pendiente en este dispositivo y los cambios sin guardar.
  const initial = useMemo(() => {
    const map: Record<number, AttendanceStatus> = Object.fromEntries(s.students.map((st) => [st.sse_id, st.status]))
    if (queuedAttendance?.kind === 'attendance') queuedAttendance.body.records.forEach((r) => (map[r.sse_id] = r.status as AttendanceStatus))
    return map
  }, [s.students, queuedAttendance])
  const [edits, setEdits] = useState<Record<number, AttendanceStatus> | null>(null)
  const statuses = useMemo(() => ({ ...initial, ...edits }), [initial, edits])
  const dirty = edits !== null
  const [reason, setReason] = useState('')
  const [noteFor, setNoteFor] = useState<SessionStudent | null>(null)
  const save = useSaveAttendance(s.id, userId)
  const addNote = useAddNote(s.id, userId)
  const removeNote = useDeleteNote(s.id)

  const counts = useMemo(() => {
    const c = { present: 0, absent: 0, late: 0, excused: 0 }
    s.students.filter((st) => !st.withdrawn).forEach((st) => c[statuses[st.sse_id] ?? 'present']++)
    return c
  }, [s.students, statuses])

  const setStatus = (sseId: number, status: AttendanceStatus) => {
    if (!editable) return
    setEdits((m) => ({ ...m, [sseId]: status }))
  }

  const submit = async () => {
    try {
      const records = s.students.filter((st) => !st.withdrawn || st.recorded).map((st) => ({ sse_id: st.sse_id, status: statuses[st.sse_id] ?? 'present' }))
      const r = await save.mutateAsync({ records, reason: s.can_correct ? reason : null })
      setEdits(null)
      if (r.queued) toast.warning('Sin conexión: la asistencia quedó guardada en este dispositivo y se enviará al volver la red.')
      else toast.success(r.message ?? 'Asistencia guardada.')
    } catch (e) {
      toast.error(e instanceof ApiError && e.errors.reason ? e.errors.reason[0] : e instanceof Error ? e.message : 'No fue posible guardar la asistencia.')
    }
  }

  const createNote = async (body: Omit<NoteInput, 'client_uuid'>) => {
    const r = await addNote.mutateAsync({ ...body, client_uuid: uuid() })
    if (r.queued) toast.warning('Sin conexión: la novedad se enviará al volver la red.')
    return r
  }

  const pendingNotes = (studentId: number): SessionNote[] =>
    queued
      .filter((i) => i.kind === 'note' && i.body.student_id === studentId)
      .map((i) => {
        const body = i.body as NoteInput
        const t = s.note_types.find((n) => n.value === body.type)
        return { id: -1, type: body.type, label: t?.label ?? body.type, tone: t?.tone ?? 'neutral', description: body.description ?? null, in_observer: false, author: null, created_at: i.queuedAt, can_delete: false, pending: true }
      })

  return (
    <div className="space-y-5 pb-24">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="space-y-1">
          <Button variant="ghost" size="sm" className="-ml-2" asChild>
            <Link to={`/mis-clases?fecha=${s.date}`}><ArrowLeft /> Mi día</Link>
          </Button>
          <h1 className="text-2xl font-semibold tracking-tight">{s.offering.subject.name} · {s.offering.group?.code}</h1>
          <p className="text-muted-foreground flex flex-wrap items-center gap-x-3 text-sm">
            <span className="first-letter:uppercase">{longDate(s.date, true)}</span>
            <span className="tabular-nums">{s.start_time} – {s.end_time}</span>
            {s.classroom && <span className="inline-flex items-center gap-1"><DoorOpen className="size-3.5" /> {s.classroom.name}</span>}
            {s.offering.teacher && <span>{s.offering.teacher}</span>}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {s.corte && <Badge variant={s.corte.status === 'closed' ? 'secondary' : 'outline'}>{s.corte.status === 'closed' && <Lock />}{s.corte.name}</Badge>}
          {s.attendance_taken_at ? <Badge variant="success">Asistencia tomada</Badge> : <Badge variant="outline">Asistencia pendiente</Badge>}
        </div>
      </div>

      <OfflineBanner online={sync.online && !stale} pending={sync.pending.length} syncing={sync.syncing} onSync={sync.sync} />
      {!s.can_record && (
        <div className="bg-muted text-muted-foreground flex items-start gap-2 rounded-lg px-4 py-3 text-sm">
          <Lock className="mt-0.5 size-4 shrink-0" />
          <span>
            {s.can_correct ? 'Modo corrección de coordinación: cada cambio exige un motivo y queda en la auditoría. ' : 'Solo lectura. '}
            {s.blocked_reason}
          </span>
        </div>
      )}

      <div className="grid gap-5 lg:grid-cols-3">
        <div className="space-y-4 lg:col-span-2">
          {s.can_record && <PhraseBar students={s.students.filter((st) => !st.withdrawn)} types={s.note_types} onApply={async (st, status, types) => {
            if (status) setStatus(st.sse_id, status)
            for (const type of types) await createNote({ student_id: st.student.id, type })
          }} />}

          <Card className="gap-3">
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle className="text-base">Asistencia</CardTitle>
                <CardDescription>
                  {editable ? 'Todos empiezan presentes. Toque a un estudiante para cambiarlo: ausente → tarde → excusado.' : 'Asistencia registrada.'}
                </CardDescription>
              </div>
              <div className="flex flex-wrap gap-1.5 text-xs" aria-label="Resumen de asistencia">
                {(Object.keys(counts) as AttendanceStatus[]).map((k) => (
                  <span key={k} className={cn('rounded-md border px-2 py-0.5 tabular-nums', STATUS_STYLES[k])}>{STATUS_LABELS[k]}: {counts[k]}</span>
                ))}
              </div>
            </CardHeader>
            <CardContent>
              <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                {s.students.map((st) => {
                  const status = statuses[st.sse_id] ?? 'present'
                  const notes = [...st.notes, ...pendingNotes(st.student.id)]
                  return (
                    <li key={st.sse_id} className={cn('flex flex-col rounded-lg border', STATUS_STYLES[status], st.withdrawn && 'opacity-60')}>
                      <div className="flex items-stretch">
                        <button
                          type="button"
                          disabled={!editable || st.withdrawn}
                          onClick={() => setStatus(st.sse_id, NEXT_STATUS[status])}
                          aria-label={`${st.student.name}: ${STATUS_LABELS[status]}`}
                          className="min-w-0 flex-1 px-3 py-2 text-left disabled:cursor-default"
                        >
                          <span className="text-foreground flex items-center gap-1.5 text-sm font-medium"><span className="truncate">{st.student.name}</span>{st.student.piar && <PiarMark />}</span>
                          <span className="text-xs font-medium">{STATUS_LABELS[status]}{st.withdrawn ? ' · retirado' : ''}</span>
                        </button>
                        {s.can_record && !st.withdrawn && (
                          <button type="button" aria-label={`Novedad de ${st.student.name}`} onClick={() => setNoteFor(st)} className="text-muted-foreground hover:text-foreground border-l border-current/20 px-2">
                            <Plus className="size-4" />
                          </button>
                        )}
                      </div>
                      {notes.length > 0 && (
                        <div className="flex flex-wrap gap-1 px-3 pb-2">
                          {notes.map((n, i) => (
                            <span key={`${n.id}-${i}`} title={[n.description, n.in_observer ? 'Registrada en el observador' : null, n.pending ? 'Por sincronizar' : null].filter(Boolean).join(' · ')}
                              className={cn('bg-background inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[11px]', TONE_STYLES[n.tone], n.pending && 'border-dashed')}>
                              {n.label}{n.in_observer && ' · observador'}
                              {n.case ? (
                                <Link to={`/convivencia/${n.case.id}`} className="underline" title="Caso de convivencia">{n.case.code}</Link>
                              ) : (
                                n.tone === 'negative' && !n.pending && n.id > 0 && can('coexistence.create') && (
                                  <Link to={`/convivencia/nuevo?nota=${n.id}&estudiante=${st.student.id}`} aria-label={`Abrir caso de convivencia por ${n.label}`} title="Abrir caso de convivencia">
                                    <HeartHandshake className="size-3" />
                                  </Link>
                                )
                              )}
                              {n.can_delete && (
                                <button type="button" aria-label={`Borrar novedad ${n.label}`} onClick={() => removeNote.mutate(n.id, { onError: (e) => toast.error(e.message) })}>
                                  <Trash2 className="size-3" />
                                </button>
                              )}
                            </span>
                          ))}
                        </div>
                      )}
                    </li>
                  )
                })}
              </ul>
              {s.students.length === 0 && <p className="text-muted-foreground py-6 text-center text-sm">No hay estudiantes inscritos en esta asignatura.</p>}
            </CardContent>
          </Card>

          {s.can_correct && (
            <div className="space-y-1.5">
              <Label htmlFor="reason">Motivo de la corrección</Label>
              <Textarea id="reason" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Ej.: el acudiente presentó la excusa médica el día siguiente." />
            </div>
          )}
        </div>

        <JournalCard session={s} />
      </div>

      {editable && (
        <div className="bg-background/95 fixed inset-x-0 bottom-0 z-20 border-t px-4 py-3 backdrop-blur md:left-[var(--sidebar-width,0px)]">
          <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-end gap-2">
            {dirty && <span className="text-muted-foreground mr-auto text-sm">Cambios sin guardar</span>}
            {s.can_record && (
              <Button variant="outline" onClick={() => setEdits(Object.fromEntries(s.students.map((st) => [st.sse_id, 'present'])))}>
                <CheckCheck /> Todos presentes
              </Button>
            )}
            <Button onClick={submit} disabled={save.isPending || (!dirty && !!s.attendance_taken_at && !queuedAttendance)}>
              <Save /> {s.attendance_taken_at ? 'Guardar cambios' : 'Guardar asistencia'}
            </Button>
          </div>
        </div>
      )}

      {noteFor && (
        <NoteDialog
          student={noteFor}
          types={s.note_types}
          canObserve={can('followups.create')}
          onClose={() => setNoteFor(null)}
          onSave={async (body) => {
            await createNote(body)
            toast.success('Novedad registrada')
            setNoteFor(null)
          }}
        />
      )}
    </div>
  )
}

/** «Valentina llegó tarde y sin tarea»: escrito o dictado por voz. */
function PhraseBar({ students, types, onApply }: { students: SessionStudent[]; types: ClassSessionDetail['note_types']; onApply: (s: SessionStudent, status: AttendanceStatus | null, types: string[]) => Promise<void> }) {
  const [text, setText] = useState('')
  const [listening, setListening] = useState(false)
  const [choices, setChoices] = useState<SessionStudent[]>([])
  const rec = useRef<{ stop: () => void } | null>(null)
  const Recognition = speechRecognition()

  const apply = async (phrase: string, forced?: SessionStudent) => {
    const p = parsePhrase(phrase, students)
    const st = forced ?? p.student
    if (!st) {
      if (p.candidates.length) setChoices(p.candidates)
      else toast.error('No reconocí el nombre del estudiante. Diga el nombre y la novedad, por ejemplo: «Valentina llegó tarde».')
      return
    }
    if (!p.status && p.noteTypes.length === 0) {
      toast.error('No reconocí la novedad. Ejemplos: «llegó tarde», «no vino», «sin tarea», «buena participación».')
      return
    }
    setChoices([])
    try {
      await onApply(st, p.status, p.noteTypes)
      const parts = [p.status ? STATUS_LABELS[p.status] : null, ...p.noteTypes.map((t) => types.find((x) => x.value === t)?.label ?? t)].filter(Boolean)
      toast.success(`${st.student.short_name}: ${parts.join(' · ')}`)
      setText('')
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible registrar la novedad.')
    }
  }

  const listen = () => {
    if (!Recognition) return
    if (listening) {
      rec.current?.stop()
      return
    }
    const r = new Recognition()
    r.lang = 'es-CO'
    r.interimResults = false
    r.maxAlternatives = 1
    r.onresult = (e) => {
      const phrase = e.results[0]?.[0]?.transcript ?? ''
      setText(phrase)
      void apply(phrase)
    }
    r.onerror = (e) => toast.error(e.error === 'not-allowed' ? 'Permita el uso del micrófono para dictar novedades.' : 'No se pudo usar el micrófono.')
    r.onend = () => setListening(false)
    rec.current = r
    setListening(true)
    r.start()
  }

  return (
    <Card className="gap-2 py-4">
      <CardContent className="space-y-2 px-4">
        <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim()) void apply(text) }}>
          <div className="relative flex-1">
            <Sparkles className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
            <Input aria-label="Novedad rápida" value={text} onChange={(e) => setText(e.target.value)} className="pl-8" placeholder="Escriba o dicte: «Valentina llegó tarde y sin tarea»" />
          </div>
          {Recognition && (
            <Button type="button" variant={listening ? 'destructive' : 'outline'} size="icon" onClick={listen} aria-label={listening ? 'Detener dictado' : 'Dictar novedad'}>
              {listening ? <MicOff /> : <Mic />}
            </Button>
          )}
          <Button type="submit" variant="secondary" disabled={!text.trim()}>Aplicar</Button>
        </form>
        {choices.length > 0 && (
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <span className="text-muted-foreground">¿A quién se refiere?</span>
            {choices.map((c) => <Button key={c.sse_id} size="sm" variant="outline" onClick={() => apply(text, c)}>{c.student.name}</Button>)}
          </div>
        )}
        {!Recognition && <p className="text-muted-foreground text-xs">Este navegador no permite dictar; escriba la novedad. El dictado funciona en Chrome, Edge y Safari.</p>}
      </CardContent>
    </Card>
  )
}
