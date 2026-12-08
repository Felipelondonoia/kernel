import { useMemo, useState } from 'react'
import { AlertTriangle, CheckCircle2, Loader2, OctagonX, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { useDebounce } from '@/hooks/use-debounce'
import { ApiError } from '@/lib/api'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import type { Classroom, ScheduleBlock, ScheduleConflict, ScheduleResponse } from '@/types/api'
import { useCancelSchedule, useSaveSchedule, useScheduleCheck, type SchedulePayload } from './api'
import { WEEKDAYS, toMinutes, toTime } from './time'

const NONE = '__none__'

export interface ScheduleDraft {
  block?: ScheduleBlock
  weekday?: number
  start_time?: string
  offering_id?: number
}

interface Props {
  draft: ScheduleDraft | null
  onClose: () => void
  meta: ScheduleResponse['meta']
  classrooms: Classroom[]
}

const CONFLICT_LABEL: Record<ScheduleConflict['type'], string> = {
  group: 'Grupo ocupado', teacher: 'Docente ocupado', period: 'Fuera del periodo', inactive: 'Asignatura retirada',
  classroom: 'Aula ocupada', availability: 'Disponibilidad del docente', shift: 'Fuera de la jornada', capacity: 'Capacidad del aula',
}

export function ScheduleDialog({ draft, onClose, meta, classrooms }: Props) {
  return (
    <Dialog open={!!draft} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">{draft && <ScheduleForm key={draft.block?.id ?? `${draft.weekday}-${draft.start_time}`} draft={draft} onClose={onClose} meta={meta} classrooms={classrooms} />}</DialogContent>
    </Dialog>
  )
}

function ScheduleForm({ draft, onClose, meta, classrooms }: Props & { draft: ScheduleDraft }) {
  const editing = draft.block
  const offerings = meta.offerings ?? []
  const firstPending = offerings.find((o) => o.scheduled_hours < o.weekly_hours)
  const [offeringId, setOfferingId] = useState<string>(String(editing?.offering_id ?? draft.offering_id ?? firstPending?.offering_id ?? offerings[0]?.offering_id ?? ''))
  const [weekday, setWeekday] = useState(String(editing?.weekday ?? draft.weekday ?? 1))
  const [start, setStart] = useState(editing?.start_time ?? draft.start_time ?? meta.window.start)
  const [end, setEnd] = useState(editing?.end_time ?? toTime(toMinutes(draft.start_time ?? meta.window.start) + meta.class_minutes))
  const [classroom, setClassroom] = useState<string>(editing ? (editing.classroom ? String(editing.classroom.id) : NONE) : meta.entity.classroom ? String(meta.entity.classroom.id) : meta.view === 'classroom' ? String(meta.entity.id) : NONE)
  const [override, setOverride] = useState(false)
  const [reason, setReason] = useState('')
  const [confirmDelete, setConfirmDelete] = useState(false)
  // Conflictos devueltos al guardar (409); solo valen para la franja exacta que se envió.
  const [server, setServer] = useState<{ key: string; conflicts: ScheduleConflict[] } | null>(null)
  const save = useSaveSchedule()
  const cancel = useCancelSchedule()

  const validTimes = /^\d{2}:\d{2}$/.test(start) && /^\d{2}:\d{2}$/.test(end) && end > start
  const payload: SchedulePayload & { schedule_id?: number } = useMemo(
    () => ({
      ...(editing ? { schedule_id: editing.id } : { subject_offering_id: Number(offeringId) }),
      weekday: Number(weekday), start_time: start, end_time: end, classroom_id: classroom === NONE ? null : Number(classroom),
    }),
    [editing, offeringId, weekday, start, end, classroom],
  )
  const debounced = useDebounce(payload, 300)
  const check = useScheduleCheck(validTimes && (editing || offeringId) ? debounced : null)
  const payloadKey = JSON.stringify(payload)
  const serverConflicts = server?.key === payloadKey ? server.conflicts : null

  const conflicts = serverConflicts ?? check.data?.conflicts ?? []
  const hard = conflicts.filter((c) => !c.overridable)
  const soft = conflicts.filter((c) => c.overridable)
  const canSubmit = validTimes && hard.length === 0 && (soft.length === 0 || (override && reason.trim().length >= 10))

  const submit = async () => {
    try {
      const { schedule_id: _ignored, ...body } = payload
      void _ignored
      await save.mutateAsync({ id: editing?.id, payload: { ...body, ...(soft.length ? { override: true, override_reason: reason } : {}) } })
      toast.success(editing ? 'Clase actualizada' : 'Clase programada')
      onClose()
    } catch (e) {
      if (e instanceof ApiError && e.status === 409 && Array.isArray(e.body.conflicts)) setServer({ key: payloadKey, conflicts: e.body.conflicts as ScheduleConflict[] })
      else toast.error(e instanceof Error ? e.message : 'No fue posible guardar la clase.')
    }
  }

  const remove = async () => {
    if (!editing) return
    try {
      await cancel.mutateAsync(editing.id)
      toast.success('Clase retirada del horario')
      onClose()
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible retirar la clase.')
    }
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>{editing ? `${editing.subject.name} · ${editing.group?.code ?? ''}` : 'Programar clase'}</DialogTitle>
        <DialogDescription>
          {editing ? (editing.teacher ? `Docente: ${editing.teacher.name}` : 'Sin docente asignado') : 'Los conflictos se verifican en el servidor mientras edita.'}
        </DialogDescription>
      </DialogHeader>
      <div className="grid gap-4">
        {!editing && (
          <FormField id="offering" label="Asignatura">
            <Select value={offeringId} onValueChange={setOfferingId}>
              <SelectTrigger id="offering" className="w-full"><SelectValue placeholder="Seleccione" /></SelectTrigger>
              <SelectContent>
                {offerings.map((o) => (
                  <SelectItem key={o.offering_id} value={String(o.offering_id)}>
                    {o.subject.name}{meta.view !== 'group' && o.group ? ` · ${o.group.code}` : ''} · {o.scheduled_hours}/{o.weekly_hours} h
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </FormField>
        )}
        <div className="grid gap-4 sm:grid-cols-3">
          <FormField id="weekday" label="Día">
            <Select value={weekday} onValueChange={setWeekday}>
              <SelectTrigger id="weekday" className="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>{[1, 2, 3, 4, 5, 6].map((d) => <SelectItem key={d} value={String(d)}>{WEEKDAYS[d]}</SelectItem>)}</SelectContent>
            </Select>
          </FormField>
          <FormField id="start" label="Inicio">
            <Input id="start" type="time" step={300} value={start} onChange={(e) => {
              const v = e.target.value
              if (/^\d{2}:\d{2}$/.test(v) && /^\d{2}:\d{2}$/.test(start) && /^\d{2}:\d{2}$/.test(end)) setEnd(toTime(toMinutes(v) + (toMinutes(end) - toMinutes(start))))
              setStart(v)
            }} />
          </FormField>
          <FormField id="end" label="Fin" error={validTimes ? undefined : 'Debe ser posterior al inicio.'}>
            <Input id="end" type="time" step={300} value={end} aria-invalid={!validTimes} onChange={(e) => setEnd(e.target.value)} />
          </FormField>
        </div>
        <FormField id="classroom" label="Aula">
          <Select value={classroom} onValueChange={setClassroom}>
            <SelectTrigger id="classroom" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value={NONE}>Sin aula</SelectItem>
              {classrooms.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name} · {c.campus.name} · {c.capacity} puestos</SelectItem>)}
            </SelectContent>
          </Select>
        </FormField>

        <div aria-live="polite" className="grid gap-2">
          {!validTimes ? null : check.isError && !serverConflicts ? (
            <p role="alert" className="text-destructive flex items-center gap-2 text-sm"><OctagonX className="size-4" /> No fue posible verificar conflictos: {check.error instanceof Error ? check.error.message : 'error desconocido'}. El servidor volverá a validar al guardar.</p>
          ) : check.isFetching && !serverConflicts ? (
            <p className="text-muted-foreground flex items-center gap-2 text-sm"><Loader2 className="size-4 animate-spin" /> Verificando conflictos…</p>
          ) : conflicts.length === 0 ? (
            <p className="text-success flex items-center gap-2 text-sm font-medium"><CheckCircle2 className="size-4" /> Sin conflictos</p>
          ) : (
            <ul className="grid gap-2">
              {conflicts.map((c, i) => (
                <li key={i} className={cn('flex gap-2 rounded-md border px-3 py-2 text-sm', c.overridable ? 'border-warning/40 bg-warning/10' : 'border-destructive/30 bg-destructive/10')}>
                  {c.overridable ? <AlertTriangle className="text-warning mt-0.5 size-4 shrink-0" /> : <OctagonX className="text-destructive mt-0.5 size-4 shrink-0" />}
                  <span><span className="font-semibold">{CONFLICT_LABEL[c.type]}.</span> {c.message}</span>
                </li>
              ))}
            </ul>
          )}
          {hard.length === 0 && soft.length > 0 && (
            meta.can_override ? (
              <div className="grid gap-2 rounded-md border p-3">
                <Label className="font-medium">
                  <Checkbox checked={override} onCheckedChange={(v) => setOverride(v === true)} /> Autorizar excepción
                </Label>
                {override && (
                  <FormField id="override_reason" label="Motivo (queda en la auditoría)" error={reason.trim().length >= 10 || !reason ? undefined : 'Mínimo 10 caracteres.'}>
                    <Textarea id="override_reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="p. ej. El polideportivo admite dos grupos a la vez" />
                  </FormField>
                )}
              </div>
            ) : (
              <p className="text-muted-foreground text-xs">Solo coordinación puede autorizar estas excepciones.</p>
            )
          )}
        </div>
      </div>
      <DialogFooter className="sm:justify-between">
        {editing ? (
          confirmDelete ? (
            <Button variant="destructive" onClick={remove} disabled={cancel.isPending}><Trash2 /> Confirmar retiro</Button>
          ) : (
            <Button variant="ghost" className="text-destructive" onClick={() => setConfirmDelete(true)}><Trash2 /> Retirar del horario</Button>
          )
        ) : <span />}
        <div className="flex gap-2">
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={submit} disabled={!canSubmit || save.isPending}>
            {save.isPending && <Loader2 className="animate-spin" />}
            {editing ? 'Guardar' : 'Programar'}
          </Button>
        </div>
      </DialogFooter>
    </>
  )
}
