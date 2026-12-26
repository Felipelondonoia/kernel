import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Info, Loader2, Search, X } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useStudent } from '@/features/students/api'
import { cn } from '@/lib/utils'
import { useCoexistenceOptions, useOpenCase, useStudentSearch } from './api'
import { TYPE_HELP, TYPE_SHORT } from './labels'
import { Choice } from '@/components/common/choice'
import { errorText, fieldErrors } from '@/lib/api-errors'

interface Involved {
  id: number
  name: string
  detail: string
  role: string
}

/** Reporte de una situación de convivencia. Puede venir de una novedad de clase (?nota=&estudiante=). */
export function NewCasePage() {
  const [params] = useSearchParams()
  const noteId = Number(params.get('nota')) || undefined
  const fromStudent = Number(params.get('estudiante')) || 0
  const options = useCoexistenceOptions()
  const prefill = useStudent(fromStudent)

  if (options.isError) return <ErrorState error={options.error} onRetry={() => options.refetch()} />
  if (!options.data || (fromStudent > 0 && prefill.isPending)) return <div className="text-muted-foreground p-6 text-sm">Cargando…</div>

  const initial: Involved[] = prefill.data
    ? [{ id: prefill.data.id, name: prefill.data.full_name, detail: prefill.data.enrollment?.group?.code ?? prefill.data.student_code, role: 'presunto_responsable' }]
    : []
  return <CaseForm options={options.data} noteId={noteId} initial={initial} />
}

function CaseForm({ options, noteId, initial }: { options: NonNullable<ReturnType<typeof useCoexistenceOptions>['data']>; noteId?: number; initial: Involved[] }) {
  const navigate = useNavigate()
  const open = useOpenCase()
  const [type, setType] = useState('1')
  const [category, setCategory] = useState('')
  const [title, setTitle] = useState('')
  const [description, setDescription] = useState('')
  const [occurredOn, setOccurredOn] = useState(options.today)
  const [place, setPlace] = useState('')
  const [responsible, setResponsible] = useState('')
  const [students, setStudents] = useState<Involved[]>(initial)
  const [term, setTerm] = useState('')
  const search = useStudentSearch(term)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [formError, setFormError] = useState<string>()

  const add = (s: Involved) => {
    if (!students.some((x) => x.id === s.id)) setStudents([...students, s])
    setTerm('')
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    setFormError(undefined)
    try {
      const r = await open.mutateAsync({
        situation_type: Number(type), category, title, description, occurred_on: occurredOn, place: place || null,
        students: students.map((s) => ({ student_id: s.id, role: s.role })),
        responsible_id: responsible ? Number(responsible) : undefined,
        class_session_note_id: noteId,
      })
      toast.success(r.message)
      navigate(`/convivencia/${r.data.id}`, { replace: true })
    } catch (err) {
      const fe = fieldErrors(err)
      const studentsError = Object.entries(fe).find(([k]) => k.startsWith('students'))?.[1]
      setErrors({ ...fe, ...(studentsError ? { students: studentsError } : {}) })
      const shown = ['category', 'occurred_on', 'title', 'description', 'place', 'responsible_id']
      if (!Object.keys(fe).some((k) => shown.includes(k) || k.startsWith('students'))) setFormError(errorText(err))
    }
  }

  return (
    <form onSubmit={submit} noValidate className="mx-auto max-w-3xl space-y-6">
      <PageHeader title="Reportar situación de convivencia" description="Describa los hechos de forma objetiva. Lo que escriba es confidencial: solo lo ven coordinación, orientación y rectoría." />
      {noteId && (
        <div role="status" className="bg-muted flex items-start gap-2 rounded-md px-4 py-3 text-sm">
          <Info className="mt-0.5 size-4 shrink-0" /> El caso quedará vinculado a la novedad registrada en clase.
        </div>
      )}
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Tipo de situación</CardTitle>
          <CardDescription>Define la ruta de atención y sus plazos. Coordinación puede reclasificarla después.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-3">
          <div role="radiogroup" aria-label="Tipo de situación" className="grid gap-2 sm:grid-cols-3">
            {options.types.map((t) => (
              <button key={t.value} type="button" role="radio" aria-checked={type === t.value} onClick={() => setType(t.value)}
                className={cn('rounded-md border p-3 text-left text-sm', type === t.value ? 'border-primary bg-primary/5 ring-primary ring-1' : 'hover:bg-muted')}>
                <span className="font-medium">{TYPE_SHORT[Number(t.value)]}</span>
                <span className="text-muted-foreground mt-1 block text-xs leading-snug">{TYPE_HELP[Number(t.value)]}</span>
              </button>
            ))}
          </div>
          {type === '3' && (
            <p role="alert" className="text-destructive text-sm">
              Las situaciones tipo III se informan de inmediato a la Policía de Infancia y Adolescencia. Si hay riesgo para la vida, llame al 123.
            </p>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle className="text-base">Hechos</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <FormField id="case-category" label="Categoría" error={errors.category}>
            <Choice id="case-category" value={category} onChange={setCategory} options={options.categories} />
          </FormField>
          <FormField id="case-date" label="Fecha de los hechos" error={errors.occurred_on}>
            <Input id="case-date" type="date" max={options.today} value={occurredOn} onChange={(e) => setOccurredOn(e.target.value)} />
          </FormField>
          <div className="sm:col-span-2">
            <FormField id="case-title" label="Título breve" error={errors.title} hint="Ejemplo: «Empujones en la fila del restaurante». Sin nombres.">
              <Input id="case-title" maxLength={150} value={title} onChange={(e) => setTitle(e.target.value)} />
            </FormField>
          </div>
          <div className="sm:col-span-2">
            <FormField id="case-description" label="Descripción de los hechos" error={errors.description} hint="Qué pasó, cuándo y dónde. Evite juicios o diagnósticos.">
              <Textarea id="case-description" rows={5} maxLength={5000} value={description} onChange={(e) => setDescription(e.target.value)} />
            </FormField>
          </div>
          <FormField id="case-place" label="Lugar (opcional)" error={errors.place}>
            <Input id="case-place" maxLength={150} value={place} onChange={(e) => setPlace(e.target.value)} />
          </FormField>
          {options.managers.length > 0 && (
            <FormField id="case-responsible" label="Responsable del caso" error={errors.responsible_id} hint="Si lo deja vacío, queda a su cargo.">
              <Choice id="case-responsible" value={responsible} onChange={setResponsible} options={options.managers.map((m) => ({ value: String(m.id), label: m.name }))} />
            </FormField>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Estudiantes involucrados</CardTitle>
          <CardDescription>Indique el papel de cada uno. Un acudiente solo verá a su propio hijo.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-3">
          <div className="relative">
            <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
            <Input aria-label="Buscar estudiante" placeholder="Buscar estudiante por nombre o código" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} />
            {term.trim().length >= 2 && search.data && (
              <ul role="listbox" aria-label="Resultados" className="bg-popover absolute z-10 mt-1 max-h-64 w-full overflow-auto rounded-md border shadow-md">
                {search.data.length === 0 && <li className="text-muted-foreground px-3 py-2 text-sm">Sin resultados</li>}
                {search.data.map((s) => (
                  <li key={s.id} role="option" aria-selected={false}>
                    <button type="button" className="hover:bg-muted w-full px-3 py-2 text-left text-sm"
                      onClick={() => add({ id: s.id, name: s.full_name, detail: s.enrollment?.group?.code ?? s.student_code, role: 'involucrado' })}>
                      {s.full_name} <span className="text-muted-foreground">· {s.enrollment?.group?.code ?? s.student_code}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
          {students.length === 0 ? (
            <p className="text-muted-foreground text-sm">Aún no ha agregado estudiantes.</p>
          ) : (
            <ul className="divide-y rounded-md border">
              {students.map((s) => (
                <li key={s.id} className="flex flex-wrap items-center gap-3 px-3 py-2">
                  <div className="min-w-40 flex-1 text-sm">
                    <div className="font-medium">{s.name}</div>
                    <div className="text-muted-foreground text-xs">{s.detail}</div>
                  </div>
                  <Choice ariaLabel={`Papel de ${s.name}`} className="w-48" value={s.role} options={options.roles}
                    onChange={(role) => setStudents(students.map((x) => (x.id === s.id ? { ...x, role } : x)))} />
                  <Button type="button" variant="ghost" size="icon" aria-label={`Quitar a ${s.name}`} onClick={() => setStudents(students.filter((x) => x.id !== s.id))}><X /></Button>
                </li>
              ))}
            </ul>
          )}
          {errors.students && <p role="alert" className="text-destructive text-xs">{errors.students}</p>}
        </CardContent>
      </Card>
      {formError && <p role="alert" className="text-destructive text-sm">{formError}</p>}
      <div className="flex justify-end gap-2">
        <Button type="button" variant="outline" asChild><Link to="/convivencia">Cancelar</Link></Button>
        <Button type="submit" disabled={open.isPending}>{open.isPending && <Loader2 className="animate-spin" />} Abrir caso</Button>
      </div>
    </form>
  )
}
