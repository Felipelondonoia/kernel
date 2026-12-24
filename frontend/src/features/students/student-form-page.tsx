import { useEffect } from 'react'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { Link, useNavigate, useParams } from 'react-router'
import { Loader2, ShieldAlert } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useBreadcrumbLabel } from '@/components/layout/breadcrumb-context'
import { FormField } from '@/components/common/form-field'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { useGroupOptions, useSaveStudent, useStudent } from './api'
import { applyNestedErrors, clean, emptyGuardian, errorAt, type GuardianFormValues } from './form-utils'
import { GuardianFields } from './guardian-fields'
import { BLOOD_TYPES, DOCUMENT_TYPES, ETHNIC_GROUPS, SEX_LABELS } from './labels'
import { PersonNameFields } from './person-fields'
import type { Student } from './types'

const NONE = '__none__'

interface Values {
  person: { document_type: string; document_number: string; first_name: string; middle_name: string; last_name: string; second_last_name: string; birth_date: string; sex: string; email: string; mobile: string; phone: string; address: string; city: string; emergency_contact_name: string; emergency_contact_phone: string }
  student_code: string
  admission_date: string
  previous_school: string
  academic_group_id: string
  with_guardian: boolean
  guardians: GuardianFormValues[]
  profile: { blood_type: string; health_insurer: string; medical_conditions: string; allergies: string; medications: string; has_disability: boolean; support_needs: string; socioeconomic_stratum: string; sisben_group: string; ethnic_group: string; is_conflict_victim: boolean; lives_with: string }
}

function defaults(s?: Student): Values {
  const p = s?.person
  const pr = s?.profile
  const v = (x: string | null | undefined) => x ?? ''
  return {
    person: {
      document_type: p?.document_type ?? 'TI', document_number: v(p?.document_number), first_name: v(p?.first_name), middle_name: v(p?.middle_name), last_name: v(p?.last_name),
      second_last_name: v(p?.second_last_name), birth_date: v(p?.birth_date), sex: p?.sex ?? NONE, email: v(p?.email), mobile: v(p?.mobile), phone: v(p?.phone),
      address: v(p?.address), city: v(p?.city), emergency_contact_name: v(p?.emergency_contact_name), emergency_contact_phone: v(p?.emergency_contact_phone),
    },
    student_code: v(s?.student_code), admission_date: s ? v(s.admission_date) : new Date().toLocaleDateString('en-CA'), previous_school: v(s?.previous_school),
    academic_group_id: NONE, with_guardian: !s, guardians: [{ ...emptyGuardian(), is_primary: true }],
    profile: {
      blood_type: pr?.blood_type ?? NONE, health_insurer: v(pr?.health_insurer), medical_conditions: v(pr?.medical_conditions), allergies: v(pr?.allergies), medications: v(pr?.medications),
      has_disability: pr?.has_disability ?? false, support_needs: v(pr?.support_needs), socioeconomic_stratum: pr?.socioeconomic_stratum ? String(pr.socioeconomic_stratum) : NONE,
      sisben_group: v(pr?.sisben_group), ethnic_group: pr?.ethnic_group ?? NONE, is_conflict_victim: pr?.is_conflict_victim ?? false, lives_with: v(pr?.lives_with),
    },
  }
}

export function StudentFormPage() {
  const { id } = useParams()
  const editing = !!id
  const query = useStudent(Number(id))
  useBreadcrumbLabel(`/estudiantes/${id}`, query.data?.full_name)
  if (editing && query.isLoading) return <Skeleton className="h-96 rounded-xl" />
  if (editing && (query.isError || !query.data)) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  return <StudentForm student={query.data} />
}

function StudentForm({ student }: { student?: Student }) {
  const navigate = useNavigate()
  const { can } = useAuth()
  const editing = !!student
  const canSensitive = editing ? !!student.permissions?.update_sensitive : can('students.view_sensitive') && can('students.create')
  const canEnroll = !editing && (can('enrollments.create') || can('enrollments.update'))
  const groups = useGroupOptions(canEnroll)
  const save = useSaveStudent()
  const form = useForm<Values>({ defaultValues: defaults(student) })
  const { register, control, formState: { errors } } = form
  const withGuardian = useWatch({ control, name: 'with_guardian' })
  const hasDisability = useWatch({ control, name: 'profile.has_disability' })

  useEffect(() => form.reset(defaults(student)), [student, form])

  async function onSubmit(v: Values) {
    const opt = (x: string) => (x === NONE ? null : x)
    const payload: Record<string, unknown> = clean({
      person: { ...v.person, sex: opt(v.person.sex) },
      admission_date: v.admission_date, previous_school: v.previous_school,
      ...(editing ? { student_code: v.student_code } : {}),
    })
    if (!editing) {
      if (v.academic_group_id !== NONE) payload.academic_group_id = Number(v.academic_group_id)
      payload.guardians = v.with_guardian ? clean(v.guardians) : []
    }
    if (canSensitive) {
      const pr = v.profile
      payload.profile = clean({
        ...pr, blood_type: opt(pr.blood_type), ethnic_group: opt(pr.ethnic_group), sisben_group: pr.sisben_group.toUpperCase(),
        socioeconomic_stratum: pr.socioeconomic_stratum === NONE ? null : Number(pr.socioeconomic_stratum),
      })
    }
    try {
      const saved = await save.mutateAsync({ id: student?.id, payload })
      toast.success(editing ? 'Ficha actualizada' : `Estudiante registrado con código ${saved.student_code}`)
      navigate(`/estudiantes/${saved.id}`)
    } catch (e) {
      applyNestedErrors(e, form.setError, (f) => /^(person|guardians|profile)\.|^(student_code|admission_date|previous_school|academic_group_id)$/.test(f))
    }
  }

  const textarea = (name: `profile.${'medical_conditions' | 'allergies' | 'medications' | 'support_needs'}`, label: string, hint?: string) => (
    <FormField id={name} label={label} hint={hint} error={errorAt(errors, name)}>
      <Textarea id={name} rows={2} {...register(name)} />
    </FormField>
  )

  return (
    <form className="space-y-6" onSubmit={form.handleSubmit(onSubmit)} noValidate>
      <PageHeader
        title={editing ? `Editar: ${student.full_name}` : 'Nuevo estudiante'}
        description={editing ? `Código ${student.student_code}` : 'El código se asigna automáticamente. Los datos personales son de uso exclusivo de la institución (Ley 1581 de 2012).'}
        actions={
          <>
            <Button type="button" variant="outline" asChild><Link to={editing ? `/estudiantes/${student.id}` : '/estudiantes'}>Cancelar</Link></Button>
            <Button type="submit" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
          </>
        }
      />

      <Card>
        <CardHeader><CardTitle>Identificación</CardTitle></CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <PersonNameFields prefix="person" control={control} register={register} errors={errors} documentTypes={Object.keys(DOCUMENT_TYPES)} />
          <FormField id="person-birth_date" label="Fecha de nacimiento" error={errorAt(errors, 'person.birth_date')}>
            <Input id="person-birth_date" type="date" {...register('person.birth_date')} />
          </FormField>
          <FormField id="person-sex" label="Sexo" error={errorAt(errors, 'person.sex')}>
            <Controller control={control} name="person.sex" render={({ field }) => (
              <Select value={field.value} onValueChange={field.onChange}>
                <SelectTrigger id="person-sex"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value={NONE}>Sin especificar</SelectItem>
                  {Object.entries(SEX_LABELS).map(([k, l]) => <SelectItem key={k} value={k}>{l}</SelectItem>)}
                </SelectContent>
              </Select>
            )} />
          </FormField>
          {editing && (
            <FormField id="student_code" label="Código" error={errorAt(errors, 'student_code')}>
              <Input id="student_code" {...register('student_code')} />
            </FormField>
          )}
          <FormField id="admission_date" label="Fecha de ingreso" error={errorAt(errors, 'admission_date')}>
            <Input id="admission_date" type="date" {...register('admission_date')} />
          </FormField>
          <FormField id="previous_school" label="Colegio de procedencia" error={errorAt(errors, 'previous_school')}>
            <Input id="previous_school" {...register('previous_school')} />
          </FormField>
        </CardContent>
      </Card>

      {(!editing || student.permissions?.view_contact) && (
        <Card>
          <CardHeader><CardTitle>Contacto</CardTitle></CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {([['address', 'Dirección'], ['city', 'Ciudad'], ['mobile', 'Celular'], ['phone', 'Teléfono fijo'], ['email', 'Correo'], ['emergency_contact_name', 'Contacto de emergencia'], ['emergency_contact_phone', 'Teléfono de emergencia']] as const).map(([f, l]) => (
              <FormField key={f} id={`person-${f}`} label={l} error={errorAt(errors, `person.${f}`)}>
                <Input id={`person-${f}`} type={f === 'email' ? 'email' : 'text'} {...register(`person.${f}`)} />
              </FormField>
            ))}
          </CardContent>
        </Card>
      )}

      {canEnroll && (
        <Card>
          <CardHeader>
            <CardTitle>Matrícula</CardTitle>
            <CardDescription>{groups.data?.academic_period ? `Periodo ${groups.data.academic_period.name}. ` : ''}Al matricularlo queda inscrito en las asignaturas del grupo y aparece en las planillas de notas.</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <FormField id="academic_group_id" label="Grupo" error={errorAt(errors, 'academic_group_id')}>
              <Controller control={control} name="academic_group_id" render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="academic_group_id"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={NONE}>Sin matricular por ahora</SelectItem>
                    {groups.data?.groups.map((g) => (
                      <SelectItem key={g.id} value={String(g.id)} disabled={g.enrolled >= g.capacity}>{g.code} · {g.level.name} · {g.enrolled}/{g.capacity} cupos</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )} />
            </FormField>
          </CardContent>
        </Card>
      )}

      {!editing && (
        <Card>
          <CardHeader>
            <CardTitle>Acudiente principal</CardTitle>
            <CardDescription>Si el acudiente ya está registrado (por ejemplo, de un hermano), escriba su documento y se precargarán sus datos. Puede agregar más acudientes desde la ficha.</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-4">
            <div className="flex items-center gap-2">
              <Controller control={control} name="with_guardian" render={({ field }) => <Checkbox id="with_guardian" checked={field.value} onCheckedChange={(v) => field.onChange(v === true)} />} />
              <Label htmlFor="with_guardian" className="font-normal">Registrar acudiente ahora</Label>
            </div>
            {withGuardian && <GuardianFields prefix="guardians.0" control={control} register={register} errors={errors} getValues={form.getValues} setValue={form.setValue} showPrimary={false} />}
          </CardContent>
        </Card>
      )}

      {canSensitive && (
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2"><ShieldAlert className="size-5" /> Salud y contexto</CardTitle>
            <CardDescription>Datos sensibles (Ley 1581, art. 5). Se guardan cifrados y solo los ven rectoría, coordinación y secretaría.</CardDescription>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <FormField id="profile-blood_type" label="Grupo sanguíneo (RH)" error={errorAt(errors, 'profile.blood_type')}>
              <Controller control={control} name="profile.blood_type" render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="profile-blood_type"><SelectValue /></SelectTrigger>
                  <SelectContent><SelectItem value={NONE}>Sin dato</SelectItem>{BLOOD_TYPES.map((b) => <SelectItem key={b} value={b}>{b}</SelectItem>)}</SelectContent>
                </Select>
              )} />
            </FormField>
            <FormField id="profile-health_insurer" label="EPS" error={errorAt(errors, 'profile.health_insurer')}>
              <Input id="profile-health_insurer" {...register('profile.health_insurer')} />
            </FormField>
            <FormField id="profile-lives_with" label="Vive con" error={errorAt(errors, 'profile.lives_with')}>
              <Input id="profile-lives_with" placeholder="Ej.: madre y abuela" {...register('profile.lives_with')} />
            </FormField>
            {textarea('profile.allergies', 'Alergias')}
            {textarea('profile.medical_conditions', 'Condiciones médicas')}
            {textarea('profile.medications', 'Medicamentos')}
            <FormField id="profile-socioeconomic_stratum" label="Estrato" error={errorAt(errors, 'profile.socioeconomic_stratum')}>
              <Controller control={control} name="profile.socioeconomic_stratum" render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="profile-socioeconomic_stratum"><SelectValue /></SelectTrigger>
                  <SelectContent><SelectItem value={NONE}>Sin dato</SelectItem>{[1, 2, 3, 4, 5, 6].map((n) => <SelectItem key={n} value={String(n)}>{n}</SelectItem>)}</SelectContent>
                </Select>
              )} />
            </FormField>
            <FormField id="profile-sisben_group" label="Grupo Sisbén IV" hint="Ej.: A3, B5, C12" error={errorAt(errors, 'profile.sisben_group')}>
              <Input id="profile-sisben_group" maxLength={3} {...register('profile.sisben_group')} />
            </FormField>
            <FormField id="profile-ethnic_group" label="Pertenencia étnica" error={errorAt(errors, 'profile.ethnic_group')}>
              <Controller control={control} name="profile.ethnic_group" render={({ field }) => (
                <Select value={field.value} onValueChange={field.onChange}>
                  <SelectTrigger id="profile-ethnic_group"><SelectValue /></SelectTrigger>
                  <SelectContent><SelectItem value={NONE}>Sin dato</SelectItem>{Object.entries(ETHNIC_GROUPS).map(([k, l]) => <SelectItem key={k} value={k}>{l}</SelectItem>)}</SelectContent>
                </Select>
              )} />
            </FormField>
            <div className="grid content-start gap-3 sm:col-span-2 lg:col-span-3">
              {([['has_disability', 'Tiene discapacidad o requiere ajustes razonables (PIAR)'], ['is_conflict_victim', 'Víctima del conflicto armado']] as const).map(([f, l]) => (
                <div key={f} className="flex items-center gap-2">
                  <Controller control={control} name={`profile.${f}`} render={({ field }) => <Checkbox id={`profile-${f}`} checked={field.value} onCheckedChange={(v) => field.onChange(v === true)} />} />
                  <Label htmlFor={`profile-${f}`} className="font-normal">{l}</Label>
                </div>
              ))}
            </div>
            {hasDisability && <div className="sm:col-span-2 lg:col-span-3">{textarea('profile.support_needs', 'Apoyos y ajustes requeridos', 'Describa los apoyos; el PIAR completo se gestionará en su módulo.')}</div>}
          </CardContent>
        </Card>
      )}

      <div className="flex justify-end gap-2">
        <Button type="button" variant="outline" asChild><Link to={editing ? `/estudiantes/${student.id}` : '/estudiantes'}>Cancelar</Link></Button>
        <Button type="submit" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
      </div>
    </form>
  )
}
