import { useState } from 'react'
import { Download, Loader2, Search, X } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { useStudentSearch } from '@/features/coexistence/api'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { downloadPdf, useIssueCertificate } from './api'
import type { DocumentOptions, IssuedDocument } from './types'

const TYPES = [
  { value: 'study_certificate', label: 'Constancia de estudio', help: 'Certifica que el estudiante está matriculado y el grado que cursa. Requiere matrícula vigente.' },
  { value: 'grades_certificate', label: 'Certificado de notas', help: 'Valoraciones de los periodos cerrados del año. Si el año no ha terminado, sale como certificado parcial.' },
]

/** Emisión de constancias de estudio y certificados de notas. */
export function CertificatesTab({ options }: { options: DocumentOptions }) {
  const issue = useIssueCertificate()
  const [term, setTerm] = useState('')
  const search = useStudentSearch(term)
  const [student, setStudent] = useState<{ id: number; name: string; detail: string } | null>(null)
  const [type, setType] = useState('study_certificate')
  const [year, setYear] = useState(String(options.academic_period_id))
  const [purpose, setPurpose] = useState('')
  const [error, setError] = useState<string>()
  const [last, setLast] = useState<IssuedDocument | null>(null)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    if (!student) {
      setError('Seleccione el estudiante.')
      return
    }
    try {
      const r = await issue.mutateAsync({ student_id: student.id, type, academic_period_id: Number(year), purpose: purpose.trim() || null })
      toast.success(r.message)
      setLast(r.data)
    } catch (err) {
      setError(errorText(err))
    }
  }

  return (
    <div className="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Emitir certificado</CardTitle>
          <CardDescription>Cada documento queda en el registro con consecutivo y código QR para verificar su autenticidad.</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={submit} className="grid gap-4" noValidate>
            <div className="grid gap-1.5">
              <span className="text-sm font-medium">Estudiante</span>
              {student ? (
                <div className="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
                  <span><span className="font-medium">{student.name}</span> <span className="text-muted-foreground">· {student.detail}</span></span>
                  <Button type="button" size="icon" variant="ghost" aria-label="Cambiar estudiante" onClick={() => { setStudent(null); setLast(null) }}><X /></Button>
                </div>
              ) : (
                <div className="relative">
                  <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                  <Input aria-label="Buscar estudiante" placeholder="Nombre, código o documento" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} />
                  {term.trim().length >= 2 && search.data && (
                    <ul role="listbox" aria-label="Resultados" className="bg-popover absolute z-10 mt-1 max-h-64 w-full overflow-auto rounded-md border shadow-md">
                      {search.data.length === 0 && <li className="text-muted-foreground px-3 py-2 text-sm">Sin resultados</li>}
                      {search.data.map((s) => (
                        <li key={s.id} role="option" aria-selected={false}>
                          <button type="button" className="hover:bg-muted w-full px-3 py-2 text-left text-sm"
                            onClick={() => { setStudent({ id: s.id, name: s.full_name, detail: s.enrollment?.group?.code ?? s.student_code }); setTerm(''); setLast(null) }}>
                            {s.full_name} <span className="text-muted-foreground">· {s.enrollment?.group?.code ?? s.student_code}</span>
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              )}
            </div>
            <div role="radiogroup" aria-label="Tipo de documento" className="grid gap-2 sm:grid-cols-2">
              {TYPES.map((t) => (
                <button key={t.value} type="button" role="radio" aria-checked={type === t.value} onClick={() => setType(t.value)}
                  className={cn('rounded-md border p-3 text-left text-sm', type === t.value ? 'border-primary bg-primary/5 ring-primary ring-1' : 'hover:bg-muted')}>
                  <span className="font-medium">{t.label}</span>
                  <span className="text-muted-foreground mt-1 block text-xs leading-snug">{t.help}</span>
                </button>
              ))}
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormField id="cert-year" label="Año lectivo">
                <Choice id="cert-year" value={year} onChange={setYear} options={options.years.map((y) => ({ value: String(y.id), label: y.name }))} />
              </FormField>
              <FormField id="cert-purpose" label="Con destino a (opcional)" hint="Ejemplo: Caja de compensación, EPS, otro colegio.">
                <Input id="cert-purpose" maxLength={200} value={purpose} onChange={(e) => setPurpose(e.target.value)} />
              </FormField>
            </div>
            {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
            <div className="flex justify-end">
              <Button type="submit" disabled={issue.isPending}>{issue.isPending && <Loader2 className="animate-spin" />} Emitir documento</Button>
            </div>
          </form>
        </CardContent>
      </Card>
      {last && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Documento emitido</CardTitle>
            <CardDescription>{last.title}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3 text-sm">
            <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
              <dt className="text-muted-foreground">Número</dt><dd className="font-medium">{last.number}</dd>
              <dt className="text-muted-foreground">Estudiante</dt><dd>{last.student.name}</dd>
              <dt className="text-muted-foreground">Verificación</dt><dd className="font-mono">{last.verification_code}</dd>
            </dl>
            <Button onClick={() => downloadPdf(`/documents/${last.id}/pdf`, `${last.number}.pdf`).catch((err) => toast.error(errorText(err)))}><Download /> Descargar PDF</Button>
          </CardContent>
        </Card>
      )}
    </div>
  )
}
