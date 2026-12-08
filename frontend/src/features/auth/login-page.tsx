import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { GraduationCap, Loader2 } from 'lucide-react'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { FormField } from '@/components/common/form-field'
import { useAuth } from './use-auth'
import { loginSchema, type LoginValues } from './schemas'

export function LoginPage() {
  const { login } = useAuth()
  const [formError, setFormError] = useState<string | null>(null)
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<LoginValues>({ resolver: zodResolver(loginSchema), defaultValues: { email: '', password: '' } })

  const onSubmit = async (values: LoginValues) => {
    setFormError(null)
    try {
      // Al establecerse el usuario, RedirectIfAuthenticated navega a la ruta solicitada.
      await login(values)
    } catch (e) {
      if (e instanceof ApiError) {
        setFormError(e.status === 422 ? (Object.values(e.errors)[0]?.[0] ?? e.message) : e.message)
      } else {
        setFormError('No fue posible iniciar sesión.')
      }
    }
  }

  return (
    <div className="bg-muted/40 flex min-h-dvh items-center justify-center p-4">
      <Card className="w-full max-w-sm">
        <CardHeader className="items-center text-center">
          <div className="bg-primary text-primary-foreground mx-auto mb-2 flex size-12 items-center justify-center rounded-xl">
            <GraduationCap className="size-7" aria-hidden />
          </div>
          <CardTitle className="text-xl">Kernel Aula</CardTitle>
          <CardDescription>Sistema integral de gestión educativa · Ingrese con su cuenta institucional</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={handleSubmit(onSubmit)} className="grid gap-4" noValidate>
            {formError && (
              <div role="alert" className="border-destructive/30 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm">
                {formError}
              </div>
            )}
            <FormField id="email" label="Correo electrónico" error={errors.email?.message}>
              <Input id="email" type="email" autoComplete="username" autoFocus aria-invalid={!!errors.email} {...register('email')} />
            </FormField>
            <FormField id="password" label="Contraseña" error={errors.password?.message}>
              <Input id="password" type="password" autoComplete="current-password" aria-invalid={!!errors.password} {...register('password')} />
            </FormField>
            <Button type="submit" disabled={isSubmitting} className="w-full">
              {isSubmitting && <Loader2 className="animate-spin" />}
              Ingresar
            </Button>
          </form>
          <p className="text-muted-foreground mt-6 text-center text-xs">
            Sus datos personales se tratan conforme a la Ley 1581 de 2012 y la política de tratamiento de datos de la institución.
          </p>
        </CardContent>
      </Card>
    </div>
  )
}
