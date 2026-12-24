import type { FieldErrors, FieldValues, Path, UseFormSetError } from 'react-hook-form'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'

/** Los campos del formulario se llaman igual que en la API (`person.first_name`), así que los 422 caen en su sitio. */
export function applyNestedErrors<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>, known: (field: string) => boolean): boolean {
  if (error instanceof ApiError && error.status === 422 && Object.keys(error.errors).length > 0) {
    const rest: string[] = []
    for (const [field, messages] of Object.entries(error.errors)) {
      if (known(field)) setError(field as Path<T>, { type: 'server', message: messages[0] })
      else rest.push(messages[0])
    }
    if (rest.length) toast.error(rest[0])
    return true
  }
  toast.error(error instanceof Error ? error.message : 'Ocurrió un error inesperado.')
  return false
}

/** Convierte '' en null y recorta texto, recursivamente. */
export function clean<T>(value: T): T {
  if (typeof value === 'string') return (value.trim() === '' ? null : value.trim()) as T
  if (Array.isArray(value)) return value.map(clean) as T
  if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, clean(v)])) as T
  return value
}

export const today = () => new Date().toLocaleDateString('en-CA')

export function formatDate(d: string | null | undefined) {
  if (!d) return '—'
  const [y, m, day] = d.slice(0, 10).split('-')
  return `${day}/${m}/${y}`
}

/** Lee un error anidado (`person.first_name`) del objeto de errores de RHF. */
export function errorAt(errors: FieldErrors, path: string): string | undefined {
  let cur: unknown = errors
  for (const part of path.split('.')) cur = (cur as Record<string, unknown> | undefined)?.[part]
  return (cur as { message?: string } | undefined)?.message
}

export interface GuardianFormValues {
  person: { document_type: string; document_number: string; first_name: string; middle_name: string; last_name: string; second_last_name: string; mobile: string; phone: string; email: string; address: string; city: string }
  relationship: string
  occupation: string
  workplace: string
  is_primary: boolean
  lives_with_student: boolean
  can_pick_up: boolean
  is_financial_responsible: boolean
}

export const emptyGuardian = (): GuardianFormValues => ({
  person: { document_type: 'CC', document_number: '', first_name: '', middle_name: '', last_name: '', second_last_name: '', mobile: '', phone: '', email: '', address: '', city: '' },
  relationship: 'madre', occupation: '', workplace: '', is_primary: false, lives_with_student: true, can_pick_up: true, is_financial_responsible: false,
})

