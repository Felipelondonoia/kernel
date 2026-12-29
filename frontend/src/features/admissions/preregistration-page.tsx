import { useEffect, useState } from 'react'
import { Link, useParams, useSearchParams } from 'react-router'
import { CheckCircle2, Copy, Loader2, MailCheck, Send } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { submitPreregistration, usePublicOptions } from './api'
import { trackingUrl } from './logic'
import { PublicShell } from './public-shell'
import type { PreregistrationInput } from './types'

const EMPTY: PreregistrationInput = {
  academic_level_id: '', document_type: 'TI', document_number: '', first_name: '', middle_name: '', last_name: '', second_last_name: '',
  birth_date: '', sex: '', address: '', previous_school: '', health_insurer: '', has_disability: false, family_notes: '',
  guardian_document_type: 'CC', guardian_document_number: '', guardian_first_name: '', guardian_last_name: '', guardian_relationship: '',
  guardian_email: '', guardian_mobile: '', consent: false, website: '',
}
const SEX = [{ value: 'F', label: 'Femenino' }, { value: 'M', label: 'Masculino' }, { value: 'X', label: 'Otro / prefiere no decir' }]

/** Pre-matrícula en línea: la familia inscribe al aspirante desde el celular, sin crear cuenta. */
export function PreregistrationPage() {
  const inst = (useParams().institution ?? '').toUpperCase()
  const invitation = useSearchParams()[0].get('invitacion') ?? undefined
  const query = usePublicOptions(inst, invitation)
  const [f, setF] = useState<PreregistrationInput>(EMPTY)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [sending, setSending] = useState(false)
  const [done, setDone] = useState<{ code: string; token: string; mail_sent: boolean } | null>(null)
  const o = query.data
  const set = <K extends keyof PreregistrationInput>(k: K, v: PreregistrationInput[K]) => setF((p) => ({ ...p, [k]: v }))
  // Con invitación, el correo y el grado llegan prellenados.
  const inv = o?.invitation
  useEffect(() => {
    if (inv) setF((p) => ({ ...p, guardian_email: p.guardian_email || inv.email, academic_level_id: p.academic_level_id === '' && inv.academic_level_id ? inv.academic_level_id : p.academic_level_id }))
  }, [inv])

  if (query.isError) return <PublicShell><Card><CardContent className="text-sm">No encontramos la institución. Revise el enlace de inscripción.</CardContent></Card></PublicShell>
  if (!o) return <PublicShell><Skeleton className="h-96 w-full" /></PublicShell>

  if (done) {
    const url = trackingUrl(window.location.origin, inst, done.code, done.token)
    return (
      <PublicShell institution={o.institution.name}>
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2 text-emerald-700 dark:text-emerald-300"><CheckCircle2 /> Pre-inscripción recibida</CardTitle>
            <CardDescription>Guarde este enlace: con él consulta el estado, carga los documentos y, si el aspirante es admitido, el soporte de pago. Es personal; no lo comparta.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="rounded-lg border p-3">
              <div className="text-muted-foreground text-xs">Código de seguimiento</div>
              <div className="font-mono text-2xl font-semibold tracking-wider" data-testid="tracking-code">{done.code}</div>
            </div>
            {done.mail_sent && <p className="flex items-center gap-2 text-sm"><MailCheck className="size-4 text-emerald-600" /> También le enviamos el enlace a {f.guardian_email}.</p>}
            <div className="flex flex-col gap-2 sm:flex-row">
              <Button asChild className="flex-1"><Link to={`/inscripciones/${inst}/seguimiento?codigo=${done.code}&clave=${done.token}`}>Cargar los documentos</Link></Button>
              <Button variant="outline" onClick={() => navigator.clipboard?.writeText(url).then(() => toast.success('Enlace copiado.'))}><Copy /> Copiar el enlace</Button>
            </div>
          </CardContent>
        </Card>
      </PublicShell>
    )
  }

  const required = (k: keyof PreregistrationInput, label: string) => (!String(f[k] ?? '').trim() ? { [k]: `Escriba ${label}.` } : {})
  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    const local = {
      ...(f.academic_level_id === '' ? { academic_level_id: 'Elija el grado.' } : {}),
      ...required('document_number', 'el número de documento'), ...required('first_name', 'el nombre'), ...required('last_name', 'el apellido'),
      ...required('birth_date', 'la fecha de nacimiento'), ...required('guardian_document_number', 'el documento del acudiente'),
      ...required('guardian_first_name', 'el nombre del acudiente'), ...required('guardian_last_name', 'el apellido del acudiente'),
      ...(f.guardian_relationship ? {} : { guardian_relationship: 'Elija el parentesco.' }),
      ...(/^\S+@\S+\.\S+$/.test(f.guardian_email) ? {} : { guardian_email: 'Escriba un correo válido.' }),
      ...required('guardian_mobile', 'el celular'),
      ...(f.consent ? {} : { consent: 'Debe autorizar el tratamiento de los datos personales para continuar.' }),
    }
    setErrors(local)
    setError(null)
    if (Object.keys(local).length) {
      setError('Revise los campos marcados.')
      return
    }
    setSending(true)
    try {
      setDone(await submitPreregistration(inst, { ...f, invitation }))
      window.scrollTo?.({ top: 0 })
    } catch (err) {
      setErrors(fieldErrors(err))
      setError(errorText(err, 'No fue posible enviar la pre-inscripción.'))
    } finally {
      setSending(false)
    }
  }

  const field = (k: keyof PreregistrationInput, label: string, props: React.ComponentProps<typeof Input> = {}, optional = false) => (
    <div className="space-y-1.5">
      <Label htmlFor={`f-${k}`}>{label}{optional && <span className="text-muted-foreground font-normal"> (opcional)</span>}</Label>
      <Input id={`f-${k}`} value={String(f[k] ?? '')} onChange={(e) => set(k, e.target.value as never)} aria-invalid={!!errors[k]} {...props} />
      {errors[k] && <p className="text-destructive text-xs">{errors[k]}</p>}
    </div>
  )
  const docOptions = o.document_types.map((d) => ({ value: d, label: d }))

  return (
    <PublicShell institution={o.institution.name}>
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Pre-inscripción{o.academic_period && ` · ${o.academic_period.name}`}</h1>
        <p className="text-muted-foreground text-sm">Para aspirantes nuevos. Si su hijo ya estudia en el colegio, renueve la matrícula desde su cuenta de acudiente.</p>
      </div>
      {!o.open ? (
        <Card><CardContent className="text-sm" data-testid="closed">
          {o.needs_invitation
            ? invitation
              ? 'Este enlace de inscripción ya fue usado o venció. Solicite uno nuevo a la secretaría del colegio.'
              : 'La inscripción de aspirantes se hace con el enlace personal que envía la secretaría del colegio por correo electrónico. Comuníquese con secretaría para solicitarlo.'
            : (o.message ?? 'Las inscripciones no están abiertas en este momento.')}
        </CardContent></Card>
      ) : (
        <form onSubmit={submit} className="space-y-4" noValidate>
          {inv && <p className="rounded-lg border p-3 text-sm">Hola, <strong>{inv.guardian_name}</strong>. Complete la información básica del aspirante; secretaría la validará y le confirmará las citas.</p>}
          {o.message && <p className="rounded-lg border bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950 dark:text-sky-100">{o.message}</p>}
          <Card>
            <CardHeader><CardTitle className="text-base">1. Grado al que aspira</CardTitle></CardHeader>
            <CardContent className="space-y-2">
              <Choice id="f-academic_level_id" ariaLabel="Grado" value={String(f.academic_level_id)} onChange={(v) => set('academic_level_id', Number(v))}
                options={o.levels.map((l) => ({ value: String(l.id), label: `${l.name}${l.has_seats ? '' : ' (lista de espera)'}` }))} placeholder="Elija el grado" />
              {errors.academic_level_id && <p className="text-destructive text-xs">{errors.academic_level_id}</p>}
              {f.academic_level_id !== '' && !o.levels.find((l) => l.id === f.academic_level_id)?.has_seats && <Badge variant="outline">Este grado no tiene cupo por ahora: el aspirante quedará en lista de espera.</Badge>}
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle className="text-base">2. Datos del aspirante</CardTitle></CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-2">
              <div className="space-y-1.5">
                <Label htmlFor="f-document_type">Tipo de documento</Label>
                <Choice id="f-document_type" value={f.document_type} onChange={(v) => set('document_type', v)} options={docOptions} />
              </div>
              {field('document_number', 'Número de documento', { inputMode: 'numeric', autoComplete: 'off' })}
              {field('first_name', 'Primer nombre')}
              {field('middle_name', 'Segundo nombre', {}, true)}
              {field('last_name', 'Primer apellido')}
              {field('second_last_name', 'Segundo apellido', {}, true)}
              {field('birth_date', 'Fecha de nacimiento', { type: 'date' })}
              <div className="space-y-1.5">
                <Label htmlFor="f-sex">Sexo <span className="text-muted-foreground font-normal">(opcional)</span></Label>
                <Choice id="f-sex" value={f.sex ?? ''} onChange={(v) => set('sex', v)} options={SEX} />
              </div>
              {field('address', 'Dirección de residencia', {}, true)}
              {field('previous_school', 'Colegio de procedencia', {}, true)}
              {field('health_insurer', 'EPS', {}, true)}
              <label className="flex items-center gap-2 self-end pb-2 text-sm">
                <Checkbox checked={f.has_disability} onCheckedChange={(v) => set('has_disability', v === true)} /> Tiene alguna discapacidad o diagnóstico
              </label>
              <div className="space-y-1.5 sm:col-span-2">
                <Label htmlFor="f-family_notes">¿Algo que el colegio deba saber? <span className="text-muted-foreground font-normal">(opcional)</span></Label>
                <Textarea id="f-family_notes" rows={2} maxLength={1000} value={f.family_notes} onChange={(e) => set('family_notes', e.target.value)} />
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle className="text-base">3. Acudiente</CardTitle><CardDescription>Con este correo se creará su cuenta cuando el aspirante quede matriculado.</CardDescription></CardHeader>
            <CardContent className="grid gap-3 sm:grid-cols-2">
              <div className="space-y-1.5">
                <Label htmlFor="f-guardian_document_type">Tipo de documento</Label>
                <Choice id="f-guardian_document_type" value={f.guardian_document_type} onChange={(v) => set('guardian_document_type', v)} options={docOptions.filter((d) => d.value !== 'RC')} />
              </div>
              {field('guardian_document_number', 'Número de documento', { inputMode: 'numeric' })}
              {field('guardian_first_name', 'Nombres')}
              {field('guardian_last_name', 'Apellidos')}
              <div className="space-y-1.5">
                <Label htmlFor="f-guardian_relationship">Parentesco</Label>
                <Choice id="f-guardian_relationship" value={f.guardian_relationship} onChange={(v) => set('guardian_relationship', v)} options={o.relationships} />
                {errors.guardian_relationship && <p className="text-destructive text-xs">{errors.guardian_relationship}</p>}
              </div>
              {field('guardian_mobile', 'Celular', { inputMode: 'tel', autoComplete: 'tel' })}
              <div className="sm:col-span-2">{field('guardian_email', 'Correo electrónico', { type: 'email', autoComplete: 'email' })}</div>
            </CardContent>
          </Card>
          <Card>
            <CardHeader><CardTitle className="text-base">4. Documentos que se piden</CardTitle><CardDescription>Los carga después de enviar, desde el enlace de seguimiento (PDF, JPG o PNG).</CardDescription></CardHeader>
            <CardContent>
              <ul className="space-y-1 text-sm">
                {o.requirements.filter((r) => !r.level_ids || f.academic_level_id === '' || r.level_ids.includes(Number(f.academic_level_id))).map((r) => (
                  <li key={r.id}>• {r.name}{!r.required && <span className="text-muted-foreground"> (opcional)</span>}</li>
                ))}
              </ul>
            </CardContent>
          </Card>
          {/* Campo trampa para bots: oculto para las personas. */}
          <input type="text" name="website" tabIndex={-1} autoComplete="off" className="hidden" value={f.website} onChange={(e) => set('website', e.target.value)} aria-hidden />
          <label className="flex items-start gap-2 text-sm">
            <Checkbox className="mt-0.5" checked={f.consent} onCheckedChange={(v) => set('consent', v === true)} aria-label="Autorizo el tratamiento de datos" />
            <span>Autorizo a {o.institution.name} a tratar los datos personales del aspirante y del acudiente para el proceso de admisión y matrícula, según la Ley 1581 de 2012.</span>
          </label>
          {errors.consent && <p className="text-destructive text-xs">{errors.consent}</p>}
          {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
          <Button type="submit" className="w-full sm:w-auto" disabled={sending}>{sending ? <Loader2 className="animate-spin" /> : <Send />} Enviar pre-inscripción</Button>
        </form>
      )}
    </PublicShell>
  )
}
