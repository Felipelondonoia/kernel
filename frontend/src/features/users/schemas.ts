import { z } from 'zod'

// Misma política que el backend en desarrollo (Password::defaults); el servidor valida siempre.
const password = z
  .string()
  .min(10, 'Mínimo 10 caracteres.')
  .regex(/[a-z]/, 'Incluya una minúscula.')
  .regex(/[A-Z]/, 'Incluya una mayúscula.')
  .regex(/\d/, 'Incluya un número.')

const base = {
  name: z.string().trim().min(3, 'Ingrese el nombre.').max(150),
  email: z.email('Correo no válido.').max(150),
  must_change_password: z.boolean(),
  roles: z.array(z.string()),
}

export const createUserSchema = z
  .object({ ...base, password, password_confirmation: z.string() })
  .refine((v) => v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Las contraseñas no coinciden.' })

export const editUserSchema = z
  .object({ ...base, password: z.union([z.literal(''), password]), password_confirmation: z.string() })
  .refine((v) => v.password === '' || v.password === v.password_confirmation, { path: ['password_confirmation'], message: 'Las contraseñas no coinciden.' })

export type UserFormValues = z.infer<typeof createUserSchema>
