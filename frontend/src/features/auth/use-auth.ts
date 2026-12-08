import { createContext, useContext } from 'react'
import type { AuthUser } from '@/types/api'

export const ME_QUERY_KEY = ['auth', 'me'] as const

export interface AuthContextValue {
  user: AuthUser | null
  isLoading: boolean
  /** true tras un cierre de sesión explícito: no se debe volver a la ruta anterior al ingresar. */
  signedOut: boolean
  /** Ayuda de UX: el backend vuelve a autorizar cada operación. */
  can: (permission: string) => boolean
  canAny: (permissions: string[]) => boolean
  login: (values: { email: string; password: string }) => Promise<AuthUser>
  logout: () => Promise<void>
}

export const AuthContext = createContext<AuthContextValue | null>(null)

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth debe usarse dentro de <AuthProvider>.')
  return ctx
}
