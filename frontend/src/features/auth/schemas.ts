import { z } from 'zod'

export const loginSchema = z.object({
  email: z.email('Ingrese un correo válido.').max(150),
  password: z.string().min(1, 'Ingrese su contraseña.').max(255),
})

export type LoginValues = z.infer<typeof loginSchema>

/** Misma política que el backend (Password::defaults): 10+ caracteres, mayúscula, minúscula y número. */
export const PASSWORD_RULES = [
  { label: 'Al menos 10 caracteres', test: (v: string) => v.length >= 10 },
  { label: 'Una mayúscula y una minúscula', test: (v: string) => /[a-záéíóúñ]/.test(v) && /[A-ZÁÉÍÓÚÑ]/.test(v) },
  { label: 'Al menos un número', test: (v: string) => /\d/.test(v) },
] as const

export const changePasswordSchema = z
  .object({
    current_password: z.string().min(1, 'Escriba su contraseña actual.').max(255),
    password: z.string().max(255).refine((v) => PASSWORD_RULES.every((r) => r.test(v)), 'La nueva contraseña no cumple los requisitos.'),
    password_confirmation: z.string(),
  })
  .refine((d) => d.password === d.password_confirmation, { path: ['password_confirmation'], message: 'La confirmación no coincide.' })
  .refine((d) => d.password !== d.current_password, { path: ['password'], message: 'Debe ser distinta de la actual.' })

export type ChangePasswordValues = z.infer<typeof changePasswordSchema>
