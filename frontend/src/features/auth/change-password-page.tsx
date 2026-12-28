import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Check, Circle, Eye, EyeOff, KeyRound, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { FormField } from '@/components/common/form-field'
import { cn } from '@/lib/utils'
import { changePassword } from './api'
import { changePasswordSchema, PASSWORD_RULES, type ChangePasswordValues } from './schemas'
import { ME_QUERY_KEY, useAuth } from './use-auth'

/**
 * Cambio de contraseña. Si la cuenta tiene una contraseña temporal (creada por el colegio),
 * es la única pantalla disponible hasta definir una propia.
 */
export function ChangePasswordPage() {
  const { user, logout } = useAuth()
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const forced = !!user?.must_change_password
  const [show, setShow] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)
  const { register, handleSubmit, control, setError, formState: { errors, isSubmitting } } = useForm<ChangePasswordValues>({
    resolver: zodResolver(changePasswordSchema),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })
  const pwd = useWatch({ control, name: 'password' })

  const onSubmit = async (values: ChangePasswordValues) => {
    setFormError(null)
    try {
      const updated = await changePassword(values)
      queryClient.setQueryData(ME_QUERY_KEY, updated)
      toast.success('Contraseña actualizada. Se cerró la sesión en sus otros dispositivos.')
      navigate('/dashboard', { replace: true })
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        for (const [field, msgs] of Object.entries(e.errors)) {
          if (field === 'current_password' || field === 'password' || field === 'password_confirmation') setError(field, { message: msgs[0] })
        }
        if (!Object.keys(e.errors).length) setFormError(e.message)
      } else {
        setFormError(e instanceof ApiError ? e.message : 'No fue posible cambiar la contraseña.')
      }
    }
  }

  const type = show ? 'text' : 'password'
  return (
    <div className="bg-muted/40 flex min-h-dvh items-center justify-center p-4">
      <Card className="w-full max-w-md">
        <CardHeader>
          <div className="bg-primary text-primary-foreground mb-2 flex size-11 items-center justify-center rounded-xl"><KeyRound className="size-6" aria-hidden /></div>
          <CardTitle className="text-xl">{forced ? 'Cree su contraseña' : 'Cambiar contraseña'}</CardTitle>
          <CardDescription>
            {forced
              ? `Hola, ${user?.name}. Ingresó con una contraseña temporal entregada por el colegio. Para continuar, defina una contraseña propia que solo usted conozca.`
              : 'Al cambiarla se cerrará la sesión en sus otros dispositivos.'}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit(onSubmit)} className="grid gap-4" noValidate>
            {formError && <div role="alert" className="border-destructive/30 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm">{formError}</div>}
            <input type="email" autoComplete="username" value={user?.email ?? ''} readOnly hidden />
            <FormField id="current_password" label={forced ? 'Contraseña temporal' : 'Contraseña actual'} error={errors.current_password?.message}>
              <Input id="current_password" type={type} autoComplete="current-password" autoFocus aria-invalid={!!errors.current_password} {...register('current_password')} />
            </FormField>
            <FormField id="password" label="Nueva contraseña" error={errors.password?.message}>
              <Input id="password" type={type} autoComplete="new-password" aria-invalid={!!errors.password} aria-describedby="password-rules" {...register('password')} />
            </FormField>
            <ul id="password-rules" className="-mt-2 grid gap-1 text-xs" aria-label="Requisitos de la contraseña">
              {PASSWORD_RULES.map((r) => {
                const ok = r.test(pwd ?? '')
                return (
                  <li key={r.label} className={cn('flex items-center gap-1.5', ok ? 'text-emerald-700 dark:text-emerald-400' : 'text-muted-foreground')}>
                    {ok ? <Check className="size-3.5" aria-hidden /> : <Circle className="size-3.5" aria-hidden />} {r.label}
                    <span className="sr-only">{ok ? '(cumple)' : '(pendiente)'}</span>
                  </li>
                )
              })}
            </ul>
            <FormField id="password_confirmation" label="Confirme la nueva contraseña" error={errors.password_confirmation?.message}>
              <Input id="password_confirmation" type={type} autoComplete="new-password" aria-invalid={!!errors.password_confirmation} {...register('password_confirmation')} />
            </FormField>
            <Button type="button" variant="ghost" size="sm" className="justify-self-start" onClick={() => setShow((v) => !v)}>
              {show ? <EyeOff /> : <Eye />} {show ? 'Ocultar contraseñas' : 'Mostrar contraseñas'}
            </Button>
            <Button type="submit" disabled={isSubmitting} className="w-full">
              {isSubmitting && <Loader2 className="animate-spin" />} Guardar la contraseña
            </Button>
            {forced ? (
              <Button type="button" variant="outline" onClick={() => logout()}>Cerrar sesión</Button>
            ) : (
              <Button type="button" variant="outline" onClick={() => navigate(-1)}>Cancelar</Button>
            )}
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
