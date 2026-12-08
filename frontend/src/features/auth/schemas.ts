import { z } from 'zod'

export const loginSchema = z.object({
  email: z.email('Ingrese un correo válido.').max(150),
  password: z.string().min(1, 'Ingrese su contraseña.').max(255),
})

export type LoginValues = z.infer<typeof loginSchema>
