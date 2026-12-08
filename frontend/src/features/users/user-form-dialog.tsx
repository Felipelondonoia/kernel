import { useEffect } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { applyServerErrors } from '@/lib/form'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import type { User } from '@/types/api'
import { useRoleOptions, useSaveUser, type UserPayload } from './api'
import { createUserSchema, editUserSchema, type UserFormValues } from './schemas'

interface Props {
  open: boolean
  onOpenChange: (open: boolean) => void
  user?: User | null
}

/** Formulario único para crear y editar. Los roles se asignan al crear; luego, desde "Roles". */
export function UserFormDialog({ open, onOpenChange, user }: Props) {
  const editing = !!user
  const { can } = useAuth()
  const canAssignRoles = can('users.assign_roles')
  const roles = useRoleOptions(open && !editing && canAssignRoles)
  const save = useSaveUser()

  const form = useForm<UserFormValues>({
    resolver: zodResolver(editing ? editUserSchema : createUserSchema) as never,
    defaultValues: { name: '', email: '', password: '', password_confirmation: '', must_change_password: true, roles: [] },
  })

  useEffect(() => {
    if (open) {
      form.reset({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        password_confirmation: '',
        must_change_password: user?.must_change_password ?? true,
        roles: [],
      })
    }
  }, [open, user, form])

  const onSubmit = form.handleSubmit(async (values) => {
    const payload: UserPayload = { name: values.name, email: values.email, must_change_password: values.must_change_password }
    if (values.password) {
      payload.password = values.password
      payload.password_confirmation = values.password_confirmation
    }
    if (!editing && canAssignRoles && values.roles.length) payload.roles = values.roles
    try {
      await save.mutateAsync({ id: user?.id, payload })
      toast.success(editing ? 'Usuario actualizado' : 'Usuario creado')
      onOpenChange(false)
    } catch (e) {
      applyServerErrors(e, form.setError)
    }
  })

  const { errors, isSubmitting } = form.formState

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{editing ? 'Editar usuario' : 'Nuevo usuario'}</DialogTitle>
          <DialogDescription>
            {editing ? 'Deje la contraseña vacía para conservarla. Cambiarla cierra las sesiones móviles del usuario.' : 'La cuenta de acceso se vinculará a estudiante o docente en la Fase 2.'}
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={onSubmit} className="grid gap-4" noValidate>
          <FormField id="name" label="Nombre visible" error={errors.name?.message}>
            <Input id="name" aria-invalid={!!errors.name} {...form.register('name')} />
          </FormField>
          <FormField id="email" label="Correo (usuario de acceso)" error={errors.email?.message}>
            <Input id="email" type="email" autoComplete="off" aria-invalid={!!errors.email} {...form.register('email')} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="password" label={editing ? 'Nueva contraseña' : 'Contraseña'} error={errors.password?.message} hint="Mín. 10 caracteres, mayúscula, minúscula y número.">
              <Input id="password" type="password" autoComplete="new-password" aria-invalid={!!errors.password} {...form.register('password')} />
            </FormField>
            <FormField id="password_confirmation" label="Confirmar contraseña" error={errors.password_confirmation?.message}>
              <Input id="password_confirmation" type="password" autoComplete="new-password" aria-invalid={!!errors.password_confirmation} {...form.register('password_confirmation')} />
            </FormField>
          </div>
          <Controller
            control={form.control}
            name="must_change_password"
            render={({ field }) => (
              <Label className="font-normal">
                <Checkbox checked={field.value} onCheckedChange={(v) => field.onChange(v === true)} />
                Solicitar cambio de contraseña en el siguiente ingreso
              </Label>
            )}
          />
          {!editing && canAssignRoles && (
            <fieldset className="grid gap-2">
              <legend className="mb-1 text-sm font-medium">Roles iniciales</legend>
              {roles.isLoading ? (
                <p className="text-muted-foreground text-sm">Cargando roles…</p>
              ) : (
                <Controller
                  control={form.control}
                  name="roles"
                  render={({ field }) => (
                    <div className="grid gap-2 sm:grid-cols-2">
                      {roles.data?.map((role) => (
                        <Label key={role.name} className="font-normal">
                          <Checkbox
                            checked={field.value.includes(role.name)}
                            onCheckedChange={(v) => field.onChange(v ? [...field.value, role.name] : field.value.filter((r) => r !== role.name))}
                          />
                          {role.display_name}
                        </Label>
                      ))}
                    </div>
                  )}
                />
              )}
              {errors.roles?.message && <p className="text-destructive text-xs">{errors.roles.message}</p>}
            </fieldset>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Cancelar
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="animate-spin" />}
              {editing ? 'Guardar cambios' : 'Crear usuario'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
