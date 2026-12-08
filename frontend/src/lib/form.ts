import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'

/**
 * Lleva los errores 422 del backend a los campos del formulario; el resto se muestra como notificación.
 * `fieldMap` traduce nombres anidados de la API (p. ej. `person.document_number`) a campos del formulario;
 * sin traducción se usa el primer segmento (`roles.0` → `roles`).
 */
export function applyServerErrors<T extends FieldValues>(error: unknown, setError: UseFormSetError<T>, fieldMap: Record<string, Path<T>> = {}) {
  if (error instanceof ApiError && error.status === 422 && Object.keys(error.errors).length > 0) {
    for (const [field, messages] of Object.entries(error.errors)) {
      setError(fieldMap[field] ?? (field.split('.')[0] as Path<T>), { type: 'server', message: messages[0] })
    }
    return
  }
  toast.error(error instanceof Error ? error.message : 'Ocurrió un error inesperado.')
}
