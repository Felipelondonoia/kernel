import { useState } from 'react'
import { Loader2, Search, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useStudentSearch } from '@/features/coexistence/api'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { useContacts, useMyStudents, useStartConversation } from './api'

const MAX = 2000

/** Nuevo mensaje: la familia elige hijo y docente; el funcionario busca al estudiante y elige al acudiente. */
export function NewMessageDialog({ isFamily, onClose, onCreated }: { isFamily: boolean; onClose: () => void; onCreated: (id: number) => void }) {
  const kids = useMyStudents(isFamily)
  const [term, setTerm] = useState('')
  const search = useStudentSearch(isFamily ? '' : term)
  const [student, setStudent] = useState<{ id: number; name: string } | null>(null)
  const studentId = student?.id ?? (isFamily && kids.data?.length === 1 ? kids.data[0].id : undefined)
  const contacts = useContacts(studentId)
  const [recipient, setRecipient] = useState<number | null>(null)
  const [body, setBody] = useState('')
  const [error, setError] = useState<string>()
  const start = useStartConversation()

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    if (!studentId || !recipient) {
      setError('Elija el estudiante y el destinatario.')
      return
    }
    try {
      const r = await start.mutateAsync({ student_id: studentId, recipient_id: recipient, body })
      onCreated(r.data.id)
    } catch (err) {
      const f = fieldErrors(err)
      setError(f.body ?? f.recipient_id ?? errorText(err))
    }
  }

  const teachers = contacts.data?.contacts.filter((c) => c.kind === 'teacher') ?? []
  const institutional = contacts.data?.contacts.filter((c) => c.kind !== 'teacher') ?? []
  const renderContact = (c: (typeof teachers)[number]) => (
    <li key={`${c.kind}-${c.user_id ?? c.name}`}>
      <button type="button" role="radio" aria-checked={recipient === c.user_id} disabled={!c.user_id}
        onClick={() => c.user_id && setRecipient(c.user_id)}
        className={cn('w-full rounded-md border px-3 py-2 text-left text-sm disabled:opacity-60',
          recipient === c.user_id ? 'border-primary bg-primary/5 ring-primary ring-1' : 'hover:bg-muted')}>
        <span className="font-medium">{c.name}</span>
        <span className="text-muted-foreground block text-xs">{c.detail}{c.kind === 'family' && !c.user_id ? ' · sin cuenta en la plataforma' : ''}</span>
        {c.office_hours && <span className="text-muted-foreground block text-xs">Atiende: {c.office_hours}</span>}
      </button>
    </li>
  )

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-lg">
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>Nuevo mensaje</DialogTitle>
            <DialogDescription>
              {isFamily ? 'Escriba al director de grupo, a un docente o a la institución. Los mensajes llegan por la plataforma; nadie ve su número de celular.'
                : 'Escriba a la familia de un estudiante. El acudiente lo recibe en la plataforma.'}
            </DialogDescription>
          </DialogHeader>

          <div className="grid gap-1.5">
            <span className="text-sm font-medium">Estudiante</span>
            {isFamily ? (
              <div role="radiogroup" aria-label="Estudiante" className="flex flex-wrap gap-2">
                {kids.data?.map((k) => (
                  <button key={k.id} type="button" role="radio" aria-checked={studentId === k.id}
                    onClick={() => { setStudent({ id: k.id, name: k.full_name }); setRecipient(null) }}
                    className={cn('rounded-md border px-3 py-1.5 text-sm', studentId === k.id ? 'border-primary bg-primary/5 ring-primary ring-1' : 'hover:bg-muted')}>
                    {k.full_name}{k.enrollment?.group ? ` · ${k.enrollment.group.code}` : ''}
                  </button>
                ))}
              </div>
            ) : student ? (
              <div className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
                <span className="font-medium">{student.name}</span>
                <Button type="button" size="icon" variant="ghost" aria-label="Cambiar estudiante" onClick={() => { setStudent(null); setRecipient(null) }}><X /></Button>
              </div>
            ) : (
              <div className="relative">
                <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                <Input aria-label="Buscar estudiante" placeholder="Nombre o código" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} autoFocus />
                {term.trim().length >= 2 && search.data && (
                  <ul role="listbox" aria-label="Resultados" className="bg-popover absolute z-10 mt-1 max-h-56 w-full overflow-auto rounded-md border shadow-md">
                    {search.data.length === 0 && <li className="text-muted-foreground px-3 py-2 text-sm">Sin resultados entre sus estudiantes</li>}
                    {search.data.map((s) => (
                      <li key={s.id} role="option" aria-selected={false}>
                        <button type="button" className="hover:bg-muted w-full px-3 py-2 text-left text-sm" onClick={() => { setStudent({ id: s.id, name: s.full_name }); setTerm('') }}>
                          {s.full_name} <span className="text-muted-foreground">· {s.enrollment?.group?.code ?? s.student_code}</span>
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            )}
          </div>

          {studentId && (
            <div className="grid gap-1.5">
              <span className="text-sm font-medium">Para</span>
              {contacts.isError && <p role="alert" className="text-destructive text-sm">{errorText(contacts.error)}</p>}
              {contacts.isLoading && <p className="text-muted-foreground text-sm">Cargando contactos…</p>}
              {contacts.data && contacts.data.contacts.length === 0 && <p className="text-muted-foreground text-sm">El estudiante no tiene acudientes registrados.</p>}
              <div role="radiogroup" aria-label="Destinatario" className="grid gap-3">
                {teachers.length > 0 && <ul className="grid gap-1.5">{teachers.map(renderContact)}</ul>}
                {institutional.length > 0 && (
                  <div className="grid gap-1.5">
                    {teachers.length > 0 && <span className="text-muted-foreground text-xs font-medium uppercase">Institución</span>}
                    <ul className="grid gap-1.5">{institutional.map(renderContact)}</ul>
                  </div>
                )}
              </div>
            </div>
          )}

          <div className="grid gap-1.5">
            <label htmlFor="new-message" className="text-sm font-medium">Mensaje</label>
            <Textarea id="new-message" rows={4} maxLength={MAX} value={body} onChange={(e) => setBody(e.target.value)} />
            <span className="text-muted-foreground text-right text-xs">{body.length}/{MAX}</span>
          </div>
          {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={start.isPending || !body.trim()}>{start.isPending && <Loader2 className="animate-spin" />} Enviar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
