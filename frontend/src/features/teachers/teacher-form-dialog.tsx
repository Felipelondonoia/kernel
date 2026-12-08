import { useEffect } from 'react'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { z } from 'zod'
import { useAuth } from '@/features/auth/use-auth'
import { useAcademicCatalog, useActiveSubjects, useSaveTeacher, type TeacherPayload } from '@/features/academic/api'
import { applyServerErrors } from '@/lib/form'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Teacher } from '@/types/api'
import { EDUCATION_LABELS } from './labels'

const NONE = '__none__'

const password = z.string().min(10, 'Mínimo 10 caracteres.').regex(/[a-z]/, 'Incluya una minúscula.').regex(/[A-Z]/, 'Incluya una mayúscula.').regex(/\d/, 'Incluya un número.')

const schema = z
  .object({
    document_type: z.string().min(1),
    document_number: z.string().trim().min(4, 'Ingrese el número de documento.').max(30).regex(/^[\d.\sA-Za-z-]+$/, 'Solo números, letras y guiones.'),
    first_name: z.string().trim().min(2, 'Ingrese los nombres.').max(80),
    last_name: z.string().trim().min(2, 'Ingrese el primer apellido.').max(80),
    second_last_name: z.string().max(80),
    email: z.union([z.literal(''), z.email('Correo no válido.')]),
    mobile: z.string().max(30),
    employee_code: z.string().trim().min(1, 'Ingrese el código.').max(30),
    contract_type: z.string().min(1, 'Seleccione la vinculación.'),
    hire_date: z.string(),
    specialty: z.string().max(150),
    education_level: z.string(),
    max_weekly_hours: z.string().refine((v) => v === '' || (Number(v) >= 1 && Number(v) <= 60), 'Entre 1 y 60 horas.'),
    main_campus_id: z.string(),
    subject_ids: z.array(z.number()),
    create_account: z.boolean(),
    account_email: z.string(),
    account_password: z.string(),
    account_password_confirmation: z.string(),
  })
  .superRefine((v, ctx) => {
    if (!v.create_account) return
    if (!z.email().safeParse(v.account_email).success) ctx.addIssue({ code: 'custom', path: ['account_email'], message: 'Correo no válido.' })
    const p = password.safeParse(v.account_password)
    if (!p.success) ctx.addIssue({ code: 'custom', path: ['account_password'], message: p.error.issues[0].message })
    if (v.account_password !== v.account_password_confirmation) ctx.addIssue({ code: 'custom', path: ['account_password_confirmation'], message: 'Las contraseñas no coinciden.' })
  })
type Values = z.infer<typeof schema>

/** Mapea errores del backend (person.x, account.x) a los campos planos del formulario. */
const SERVER_FIELD: Record<string, keyof Values> = {
  'person.document_type': 'document_type', 'person.mobile': 'mobile', 'subject_ids.0': 'subject_ids',
  'person.document_number': 'document_number', 'person.first_name': 'first_name', 'person.last_name': 'last_name',
  'person.email': 'email', 'account.email': 'account_email', 'account.password': 'account_password',
}

export function TeacherFormDialog({ open, onOpenChange, teacher, onSaved }: { open: boolean; onOpenChange: (o: boolean) => void; teacher?: Teacher | null; onSaved?: (t: Teacher) => void }) {
  const { can } = useAuth()
  const editing = !!teacher
  const canCreateAccount = !editing && can('users.create') && can('users.assign_roles')
  const catalog = useAcademicCatalog()
  const subjects = useActiveSubjects(open)
  const save = useSaveTeacher()
  const form = useForm<Values>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (!open) return
    const p = teacher?.person
    form.reset({
      document_type: p?.document_type ?? 'CC', document_number: p?.document_number ?? '', first_name: [p?.first_name, p?.middle_name].filter(Boolean).join(' '),
      last_name: p?.last_name ?? '', second_last_name: p?.second_last_name ?? '', email: p?.email ?? '', mobile: p?.mobile ?? '',
      employee_code: teacher?.employee_code ?? '', contract_type: teacher?.contract_type ?? 'full_time', hire_date: teacher?.hire_date ?? '',
      specialty: teacher?.specialty ?? '', education_level: teacher?.education_level ?? NONE,
      max_weekly_hours: teacher ? (teacher.max_weekly_hours != null ? String(teacher.max_weekly_hours) : '') : '22',
      main_campus_id: teacher?.main_campus ? String(teacher.main_campus.id) : NONE, subject_ids: teacher?.subjects?.map((s) => s.id) ?? [],
      create_account: false, account_email: '', account_password: '', account_password_confirmation: '',
    })
  }, [open, teacher, form])

  const onSubmit = form.handleSubmit(async (v) => {
    const [first, ...middle] = v.first_name.trim().split(/\s+/)
    const payload: TeacherPayload = {
      person: {
        document_type: v.document_type, document_number: v.document_number, first_name: first, middle_name: middle.join(' ') || null,
        last_name: v.last_name, second_last_name: v.second_last_name || null, email: v.email || null, mobile: v.mobile || null,
      },
      employee_code: v.employee_code, contract_type: v.contract_type, hire_date: v.hire_date || null, specialty: v.specialty || null,
      education_level: v.education_level === NONE ? null : v.education_level, max_weekly_hours: v.max_weekly_hours ? Number(v.max_weekly_hours) : null,
      main_campus_id: v.main_campus_id === NONE ? null : Number(v.main_campus_id), subject_ids: v.subject_ids,
    }
    if (canCreateAccount && v.create_account) {
      payload.account = { email: v.account_email, password: v.account_password, password_confirmation: v.account_password_confirmation }
    }
    try {
      const saved = await save.mutateAsync({ id: teacher?.id, payload })
      toast.success(editing ? 'Docente actualizado' : 'Docente registrado')
      onOpenChange(false)
      onSaved?.(saved)
    } catch (e) {
      applyServerErrors(e, form.setError, SERVER_FIELD)
    }
  })

  const { errors, isSubmitting } = form.formState
  const createAccount = useWatch({ control: form.control, name: 'create_account' })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>{editing ? `Editar a ${teacher.full_name}` : 'Registrar docente'}</DialogTitle>
          <DialogDescription>Los datos personales se guardan una sola vez y se comparten si la persona tiene otros roles en la institución.</DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} className="grid gap-6" noValidate>
          <fieldset className="grid gap-4">
            <legend className="mb-2 text-sm font-semibold">Identificación</legend>
            <div className="grid gap-4 sm:grid-cols-[8rem_1fr]">
              <FormField id="document_type" label="Tipo">
                <Controller control={form.control} name="document_type" render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="document_type" className="w-full"><SelectValue /></SelectTrigger>
                    <SelectContent>{catalog.data?.document_types.map((d) => <SelectItem key={d.value} value={d.value}>{d.label}</SelectItem>)}</SelectContent>
                  </Select>
                )} />
              </FormField>
              <FormField id="document_number" label="Número de documento" error={errors.document_number?.message}>
                <Input id="document_number" inputMode="numeric" aria-invalid={!!errors.document_number} {...form.register('document_number')} />
              </FormField>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
              <FormField id="first_name" label="Nombres" error={errors.first_name?.message}>
                <Input id="first_name" aria-invalid={!!errors.first_name} {...form.register('first_name')} />
              </FormField>
              <FormField id="last_name" label="Primer apellido" error={errors.last_name?.message}>
                <Input id="last_name" aria-invalid={!!errors.last_name} {...form.register('last_name')} />
              </FormField>
              <FormField id="second_last_name" label="Segundo apellido">
                <Input id="second_last_name" {...form.register('second_last_name')} />
              </FormField>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <FormField id="email" label="Correo personal" error={errors.email?.message}>
                <Input id="email" type="email" aria-invalid={!!errors.email} {...form.register('email')} />
              </FormField>
              <FormField id="mobile" label="Celular">
                <Input id="mobile" type="tel" inputMode="tel" {...form.register('mobile')} />
              </FormField>
            </div>
          </fieldset>

          <fieldset className="grid gap-4">
            <legend className="mb-2 text-sm font-semibold">Vinculación</legend>
            <div className="grid gap-4 sm:grid-cols-3">
              <FormField id="employee_code" label="Código de empleado" error={errors.employee_code?.message}>
                <Input id="employee_code" aria-invalid={!!errors.employee_code} {...form.register('employee_code')} />
              </FormField>
              <FormField id="contract_type" label="Tipo de vinculación" error={errors.contract_type?.message}>
                <Controller control={form.control} name="contract_type" render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="contract_type" className="w-full"><SelectValue /></SelectTrigger>
                    <SelectContent>{catalog.data?.contract_types.map((c) => <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>)}</SelectContent>
                  </Select>
                )} />
              </FormField>
              <FormField id="hire_date" label="Fecha de ingreso" error={errors.hire_date?.message}>
                <Input id="hire_date" type="date" {...form.register('hire_date')} />
              </FormField>
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
              <FormField id="education_level" label="Formación">
                <Controller control={form.control} name="education_level" render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="education_level" className="w-full"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value={NONE}>Sin registrar</SelectItem>
                      {catalog.data?.education_levels.map((l) => <SelectItem key={l} value={l}>{EDUCATION_LABELS[l] ?? l}</SelectItem>)}
                    </SelectContent>
                  </Select>
                )} />
              </FormField>
              <FormField id="max_weekly_hours" label="Carga máxima (h/semana)" error={errors.max_weekly_hours?.message} hint="Se valida al asignar asignaturas.">
                <Input id="max_weekly_hours" type="number" min="1" max="60" step="0.5" inputMode="decimal" aria-invalid={!!errors.max_weekly_hours} {...form.register('max_weekly_hours')} />
              </FormField>
              <FormField id="main_campus_id" label="Sede principal">
                <Controller control={form.control} name="main_campus_id" render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
                    <SelectTrigger id="main_campus_id" className="w-full"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value={NONE}>Sin sede</SelectItem>
                      {catalog.data?.campuses.map((c) => <SelectItem key={c.id} value={String(c.id)}>{c.name}</SelectItem>)}
                    </SelectContent>
                  </Select>
                )} />
              </FormField>
            </div>
            <FormField id="specialty" label="Especialidad o área de conocimiento">
              <Input id="specialty" placeholder="p. ej. Licenciatura en Matemáticas" {...form.register('specialty')} />
            </FormField>
          </fieldset>

          <fieldset className="grid gap-3">
            <legend className="mb-1 text-sm font-semibold">Asignaturas que puede orientar</legend>
            <p className="text-muted-foreground -mt-1 text-xs">Solo se le podrán asignar estas asignaturas en los grupos.</p>
            {subjects.isLoading ? (
              <p className="text-muted-foreground text-sm">Cargando asignaturas…</p>
            ) : (
              <Controller control={form.control} name="subject_ids" render={({ field }) => (
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                  {subjects.data?.data.map((s) => (
                    <Label key={s.id} className="font-normal">
                      <Checkbox checked={field.value.includes(s.id)} onCheckedChange={(on) => field.onChange(on ? [...field.value, s.id] : field.value.filter((id) => id !== s.id))} />
                      {s.name}
                    </Label>
                  ))}
                </div>
              )} />
            )}
            {errors.subject_ids?.message && <p className="text-destructive text-xs" role="alert">{errors.subject_ids.message}</p>}
          </fieldset>

          {canCreateAccount && (
            <fieldset className="bg-muted/40 grid gap-4 rounded-lg border p-4">
              <legend className="sr-only">Cuenta de acceso</legend>
              <Controller control={form.control} name="create_account" render={({ field }) => (
                <Label className="font-medium">
                  <Checkbox checked={field.value} onCheckedChange={(v) => field.onChange(v === true)} />
                  Crear cuenta de acceso con rol Docente
                </Label>
              )} />
              {createAccount && (
                <div className="grid gap-4 sm:grid-cols-3">
                  <FormField id="account_email" label="Correo de acceso" error={errors.account_email?.message}>
                    <Input id="account_email" type="email" autoComplete="off" aria-invalid={!!errors.account_email} {...form.register('account_email')} />
                  </FormField>
                  <FormField id="account_password" label="Contraseña inicial" error={errors.account_password?.message}>
                    <Input id="account_password" type="password" autoComplete="new-password" aria-invalid={!!errors.account_password} {...form.register('account_password')} />
                  </FormField>
                  <FormField id="account_password_confirmation" label="Confirmar" error={errors.account_password_confirmation?.message}>
                    <Input id="account_password_confirmation" type="password" autoComplete="new-password" aria-invalid={!!errors.account_password_confirmation} {...form.register('account_password_confirmation')} />
                  </FormField>
                  <p className="text-muted-foreground text-xs sm:col-span-3">El docente deberá cambiar la contraseña en su primer ingreso.</p>
                </div>
              )}
            </fieldset>
          )}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="animate-spin" />}
              {editing ? 'Guardar cambios' : 'Registrar docente'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
