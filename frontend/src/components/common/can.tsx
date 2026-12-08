import type { ReactNode } from 'react'
import { useAuth } from '@/features/auth/use-auth'

/** Renderiza hijos solo si el usuario tiene alguno de los permisos. No reemplaza la autorización del backend. */
export function Can({ permission, children, fallback = null }: { permission: string | string[]; children: ReactNode; fallback?: ReactNode }) {
  const { canAny } = useAuth()
  return <>{canAny(Array.isArray(permission) ? permission : [permission]) ? children : fallback}</>
}
