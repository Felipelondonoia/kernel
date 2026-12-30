import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Loader2 } from 'lucide-react'
import { BrandLogo, BrandMark } from '@/components/common/brand'
import { ApiError } from '@/lib/api'
import { Button } from '@/components/ui/button'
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
    <div className="bg-background grid min-h-dvh lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
      <section aria-label="Kernel Aula" className="relative hidden overflow-hidden bg-[var(--brand-night)] p-12 text-white lg:flex lg:flex-col lg:justify-between">
        <BrandLogo variant="horizontal" onDark className="w-[330px]" />
        <div className="flex items-center gap-10">
          <div className="max-w-sm space-y-4">
            <h1 className="text-4xl leading-tight font-semibold">Todo el colegio gira en un solo núcleo</h1>
            <p className="text-lg text-white/80">Horarios, clases, notas y familias conectados.</p>
          </div>
          <BrandMark symbols onDark size={260} className="ml-auto hidden xl:block" />
        </div>
        <p className="text-sm text-white/70">El núcleo del colegio</p>
      </section>
      <main className="flex items-center justify-center p-6">
        <div className="w-full max-w-sm space-y-8">
          <div className="space-y-3">
            <BrandLogo className="w-[200px] lg:hidden" />
            <div>
              <h2 className="text-2xl font-semibold">Ingresar</h2>
              <p className="text-muted-foreground mt-1 text-sm">Sistema integral de gestión educativa. Ingrese con su cuenta institucional.</p>
            </div>
          </div>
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
          <p className="text-muted-foreground text-center text-xs">
            Sus datos personales se tratan conforme a la Ley 1581 de 2012 y la política de tratamiento de datos de la institución.
          </p>
        </div>
      </main>
    </div>
  )
}
