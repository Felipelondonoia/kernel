import { useState, type ReactNode } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useCaseAction, useCoexistenceOptions } from './api'
import type { CaseDetail, CaseStep, Citation, Commitment } from './types'
import { Choice } from '@/components/common/choice'
import { errorText, fieldErrors } from '@/lib/api-errors'

type Submit = { method: 'post' | 'patch'; url: string; body: Record<string, unknown> }

/** Marco común: envía la acción, muestra errores por campo y cierra al terminar. */
function ActionDialog({ caseId, title, description, submitLabel, destructive, build, onClose, children }: {
  caseId: number
  title: string
  description?: string
  submitLabel: string
  destructive?: boolean
  build: () => Submit
  onClose: () => void
  children: (errors: Record<string, string>) => ReactNode
}) {
  const action = useCaseAction(caseId)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string>()

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    setFormError(undefined)
    try {
      const r = await action.mutateAsync(build())
      toast.success(r.message)
      onClose()
    } catch (err) {
      const fe = fieldErrors(err)
      setErrors(fe)
      if (!Object.keys(fe).length) setFormError(errorText(err))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>{title}</DialogTitle>
            {description && <DialogDescription>{description}</DialogDescription>}
          </DialogHeader>
          {children(errors)}
          {formError && <p role="alert" className="text-destructive text-sm">{formError}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" variant={destructive ? 'destructive' : 'default'} disabled={action.isPending}>
              {action.isPending && <Loader2 className="animate-spin" />} {submitLabel}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

const studentOptions = (c: CaseDetail) => c.students.map((s) => ({ value: String(s.id), label: `${s.name} (${s.role_label.toLowerCase()})` }))

export function StepDialog({ c, step, onClose }: { c: CaseDetail; step: CaseStep; onClose: () => void }) {
  const [status, setStatus] = useState<CaseStep['status']>(step.status === 'pending' ? 'done' : step.status)
  const [notes, setNotes] = useState(step.notes ?? '')
  const [dueOn, setDueOn] = useState(step.due_on)
  return (
    <ActionDialog caseId={c.id} title={step.title} description={step.guidance ?? undefined} submitLabel="Guardar" onClose={onClose}
      build={() => ({ method: 'patch', url: `/coexistence/steps/${step.id}`, body: { status, notes: notes.trim() || null, due_on: dueOn } })}>
      {(e) => (
        <>
          <FormField id="step-status" label="Estado" error={e.status}>
            <Choice id="step-status" value={status} onChange={(v) => setStatus(v as CaseStep['status'])}
              options={[{ value: 'done', label: 'Cumplido' }, { value: 'not_applicable', label: 'No aplica' }, { value: 'pending', label: 'Pendiente' }]} />
          </FormField>
          <FormField id="step-notes" label={status === 'not_applicable' ? 'Por qué no aplica' : 'Constancia (opcional)'} error={e.notes}
            hint="Qué se hizo, con quién y cuándo. Queda en el expediente.">
            <Textarea id="step-notes" rows={3} maxLength={2000} value={notes} onChange={(ev) => setNotes(ev.target.value)} />
          </FormField>
          {status === 'pending' && (
            <FormField id="step-due" label="Fecha límite" error={e.due_on}>
              <Input id="step-due" type="date" value={dueOn} onChange={(ev) => setDueOn(ev.target.value)} />
            </FormField>
          )}
        </>
      )}
    </ActionDialog>
  )
}

export function EntryDialog({ c, statement, onClose }: { c: CaseDetail; statement: boolean; onClose: () => void }) {
  const [student, setStudent] = useState(statement ? String(c.students.find((s) => s.role === 'presunto_responsable')?.id ?? '') : '')
  const [body, setBody] = useState('')
  return (
    <ActionDialog caseId={c.id} title={statement ? 'Registrar descargos' : 'Nota de seguimiento'} onClose={onClose}
      description={statement ? 'Versión del estudiante sobre los hechos (debido proceso). Escriba lo que el estudiante expresa, en sus palabras.' : 'Queda en la bitácora del caso.'}
      submitLabel="Registrar"
      build={() => ({ method: 'post', url: `/coexistence/cases/${c.id}/entries`, body: { type: statement ? 'statement' : 'note', body, student_id: student ? Number(student) : null } })}>
      {(e) => (
        <>
          {statement && (
            <FormField id="entry-student" label="Estudiante" error={e.student_id}>
              <Choice id="entry-student" value={student} onChange={setStudent} options={studentOptions(c)} />
            </FormField>
          )}
          <FormField id="entry-body" label={statement ? 'Descargos' : 'Nota'} error={e.body}>
            <Textarea id="entry-body" rows={5} maxLength={5000} value={body} onChange={(ev) => setBody(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function CitationDialog({ c, onClose }: { c: CaseDetail; onClose: () => void }) {
  const [student, setStudent] = useState(String(c.students[0]?.id ?? ''))
  const [guardian, setGuardian] = useState('')
  const [when, setWhen] = useState('')
  const [place, setPlace] = useState('Coordinación de convivencia')
  const [reason, setReason] = useState('')
  const guardians = c.options?.guardians[student] ?? []
  return (
    <ActionDialog caseId={c.id} title="Citar acudiente" submitLabel="Programar citación" onClose={onClose}
      description="El acudiente verá la citación en su ficha. El aviso por mensaje llega con el módulo Comunicar."
      build={() => ({ method: 'post', url: `/coexistence/cases/${c.id}/citations`, body: { student_id: Number(student), guardian_id: guardian ? Number(guardian) : null, scheduled_at: when, place, reason } })}>
      {(e) => (
        <>
          <FormField id="cit-student" label="Estudiante" error={e.student_id}>
            <Choice id="cit-student" value={student} onChange={(v) => { setStudent(v); setGuardian('') }} options={studentOptions(c)} />
          </FormField>
          <FormField id="cit-guardian" label="Acudiente" error={e.guardian_id} hint={guardians.length === 0 ? 'El estudiante no tiene acudientes registrados.' : undefined}>
            <Choice id="cit-guardian" value={guardian} onChange={setGuardian} placeholder="Acudiente principal o el que asista"
              options={guardians.map((g) => ({ value: String(g.id), label: `${g.name}${g.relationship ? ` (${g.relationship})` : ''}${g.is_primary ? ' · principal' : ''}` }))} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="cit-when" label="Fecha y hora" error={e.scheduled_at}>
              <Input id="cit-when" type="datetime-local" value={when} onChange={(ev) => setWhen(ev.target.value)} />
            </FormField>
            <FormField id="cit-place" label="Lugar" error={e.place}>
              <Input id="cit-place" maxLength={150} value={place} onChange={(ev) => setPlace(ev.target.value)} />
            </FormField>
          </div>
          <FormField id="cit-reason" label="Motivo" error={e.reason} hint="Lo verá el acudiente: sin nombres de otros estudiantes.">
            <Textarea id="cit-reason" rows={2} maxLength={500} value={reason} onChange={(ev) => setReason(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function CitationResultDialog({ c, citation, onClose }: { c: CaseDetail; citation: Citation; onClose: () => void }) {
  const [status, setStatus] = useState<string>(citation.status === 'scheduled' ? 'attended' : citation.status)
  const [outcome, setOutcome] = useState(citation.outcome ?? '')
  return (
    <ActionDialog caseId={c.id} title="Resultado de la citación" submitLabel="Guardar" onClose={onClose}
      build={() => ({ method: 'patch', url: `/coexistence/citations/${citation.id}`, body: { status, outcome: outcome.trim() || null } })}>
      {(e) => (
        <>
          <FormField id="citr-status" label="Estado" error={e.status}>
            <Choice id="citr-status" value={status} onChange={setStatus}
              options={[{ value: 'attended', label: 'Asistió' }, { value: 'missed', label: 'No asistió' }, { value: 'cancelled', label: 'Cancelada' }, { value: 'scheduled', label: 'Programada' }]} />
          </FormField>
          <FormField id="citr-outcome" label="Lo tratado y acordado" error={e.outcome}>
            <Textarea id="citr-outcome" rows={4} maxLength={3000} value={outcome} onChange={(ev) => setOutcome(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function CommitmentDialog({ c, onClose }: { c: CaseDetail; onClose: () => void }) {
  const options = useCoexistenceOptions()
  const [party, setParty] = useState('student')
  const [student, setStudent] = useState(String(c.students[0]?.id ?? ''))
  const [description, setDescription] = useState('')
  const [dueOn, setDueOn] = useState('')
  return (
    <ActionDialog caseId={c.id} title="Nuevo compromiso" submitLabel="Registrar" onClose={onClose}
      build={() => ({ method: 'post', url: `/coexistence/cases/${c.id}/commitments`, body: { party, student_id: party === 'institution' ? null : Number(student), description, due_on: dueOn } })}>
      {(e) => (
        <>
          <FormField id="com-party" label="Quién se compromete" error={e.party}>
            <Choice id="com-party" value={party} onChange={setParty} options={options.data?.parties ?? []} />
          </FormField>
          {party !== 'institution' && (
            <FormField id="com-student" label="Estudiante" error={e.student_id}>
              <Choice id="com-student" value={student} onChange={setStudent} options={studentOptions(c)} />
            </FormField>
          )}
          <FormField id="com-desc" label="Compromiso" error={e.description}>
            <Textarea id="com-desc" rows={3} maxLength={1000} value={description} onChange={(ev) => setDescription(ev.target.value)} />
          </FormField>
          <FormField id="com-due" label="Fecha de revisión" error={e.due_on}>
            <Input id="com-due" type="date" value={dueOn} onChange={(ev) => setDueOn(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function CommitmentReviewDialog({ c, commitment, onClose }: { c: CaseDetail; commitment: Commitment; onClose: () => void }) {
  const [status, setStatus] = useState<string>(commitment.status === 'pending' ? 'fulfilled' : commitment.status)
  const [notes, setNotes] = useState(commitment.review_notes ?? '')
  return (
    <ActionDialog caseId={c.id} title="Revisar compromiso" description={commitment.description} submitLabel="Guardar" onClose={onClose}
      build={() => ({ method: 'patch', url: `/coexistence/commitments/${commitment.id}`, body: { status, review_notes: notes.trim() || null } })}>
      {(e) => (
        <>
          <FormField id="rev-status" label="Resultado" error={e.status}>
            <Choice id="rev-status" value={status} onChange={setStatus}
              options={[{ value: 'fulfilled', label: 'Cumplido' }, { value: 'unfulfilled', label: 'Incumplido' }, { value: 'pending', label: 'Pendiente' }]} />
          </FormField>
          <FormField id="rev-notes" label="Observación" error={e.review_notes}>
            <Textarea id="rev-notes" rows={3} maxLength={1000} value={notes} onChange={(ev) => setNotes(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function ReferralDialog({ c, onClose }: { c: CaseDetail; onClose: () => void }) {
  const options = useCoexistenceOptions()
  const [student, setStudent] = useState(String(c.students.find((s) => s.role === 'afectado')?.id ?? c.students[0]?.id ?? ''))
  const [destination, setDestination] = useState('orientacion')
  const [reason, setReason] = useState('')
  return (
    <ActionDialog caseId={c.id} title="Remitir" submitLabel="Enviar remisión" onClose={onClose}
      description="Las remisiones a orientación llegan a su bandeja; la respuesta de orientación es reservada. Las externas (EPS, ICBF, Comisaría, Policía) se registran aquí y se actualizan al recibir respuesta."
      build={() => ({ method: 'post', url: `/coexistence/cases/${c.id}/referrals`, body: { student_id: Number(student), destination, reason } })}>
      {(e) => (
        <>
          <FormField id="ref-student" label="Estudiante" error={e.student_id}>
            <Choice id="ref-student" value={student} onChange={setStudent} options={studentOptions(c)} />
          </FormField>
          <FormField id="ref-dest" label="Destino" error={e.destination}>
            <Choice id="ref-dest" value={destination} onChange={setDestination} options={options.data?.destinations ?? []} />
          </FormField>
          <FormField id="ref-reason" label="Motivo" error={e.reason}>
            <Textarea id="ref-reason" rows={3} maxLength={2000} value={reason} onChange={(ev) => setReason(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function ExternalReferralDialog({ c, referralId, current, onClose }: { c: CaseDetail; referralId: number; current: string; onClose: () => void }) {
  const [status, setStatus] = useState(current === 'sent' ? 'received' : current)
  const [response, setResponse] = useState('')
  return (
    <ActionDialog caseId={c.id} title="Actualizar remisión" submitLabel="Guardar" onClose={onClose}
      build={() => ({ method: 'patch', url: `/coexistence/referrals/${referralId}`, body: { status, response: response.trim() || null } })}>
      {(e) => (
        <>
          <FormField id="ext-status" label="Estado" error={e.status}>
            <Choice id="ext-status" value={status} onChange={setStatus}
              options={[{ value: 'received', label: 'Recibida' }, { value: 'attended', label: 'Atendida' }, { value: 'closed', label: 'Cerrada' }]} />
          </FormField>
          <FormField id="ext-response" label="Respuesta de la entidad" error={e.response}>
            <Textarea id="ext-response" rows={3} maxLength={5000} value={response} onChange={(ev) => setResponse(ev.target.value)} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function EditCaseDialog({ c, onClose }: { c: CaseDetail; onClose: () => void }) {
  const options = useCoexistenceOptions()
  const [type, setType] = useState(String(c.situation_type))
  const [category, setCategory] = useState(c.category)
  const [responsible, setResponsible] = useState(c.responsible ? String(c.responsible.id) : '')
  const reclass = type !== String(c.situation_type)
  return (
    <ActionDialog caseId={c.id} title="Clasificación y responsable" submitLabel="Guardar" onClose={onClose}
      build={() => ({ method: 'patch', url: `/coexistence/cases/${c.id}`, body: { situation_type: Number(type), category, responsible_id: responsible ? Number(responsible) : null } })}>
      {(e) => (
        <>
          <FormField id="edit-type" label="Tipo de situación" error={e.situation_type}
            hint={reclass ? 'Al reclasificar se conservan los pasos ya cumplidos y se agregan los del nuevo protocolo.' : undefined}>
            <Choice id="edit-type" value={type} onChange={setType} options={(options.data?.types ?? []).map((t) => ({ value: t.value, label: `Tipo ${['', 'I', 'II', 'III'][Number(t.value)]}` }))} />
          </FormField>
          <FormField id="edit-category" label="Categoría" error={e.category}>
            <Choice id="edit-category" value={category} onChange={setCategory} options={options.data?.categories ?? []} />
          </FormField>
          <FormField id="edit-responsible" label="Responsable" error={e.responsible_id}>
            <Choice id="edit-responsible" value={responsible} onChange={setResponsible} options={(c.options?.managers ?? []).map((m) => ({ value: String(m.id), label: m.name }))} />
          </FormField>
        </>
      )}
    </ActionDialog>
  )
}

export function CloseDialog({ c, reopen, onClose }: { c: CaseDetail; reopen: boolean; onClose: () => void }) {
  const [text, setText] = useState('')
  return (
    <ActionDialog caseId={c.id} title={reopen ? 'Reabrir caso' : 'Cerrar caso'} submitLabel={reopen ? 'Reabrir' : 'Cerrar caso'} destructive={!reopen} onClose={onClose}
      description={reopen ? 'El caso vuelve a seguimiento. El motivo queda en la bitácora.' : 'Solo se cierra con todos los pasos de la ruta cumplidos o justificados y sin remisiones pendientes.'}
      build={() => ({ method: 'post', url: `/coexistence/cases/${c.id}/${reopen ? 'reopen' : 'close'}`, body: reopen ? { reason: text } : { summary: text } })}>
      {(e) => (
        <FormField id="close-text" label={reopen ? 'Motivo' : 'Resumen de cierre'} error={e.summary ?? e.reason}
          hint={reopen ? undefined : 'Cómo se resolvió la situación y qué seguimiento quedó.'}>
          <Textarea id="close-text" rows={4} maxLength={3000} value={text} onChange={(ev) => setText(ev.target.value)} />
        </FormField>
      )}
    </ActionDialog>
  )
}
