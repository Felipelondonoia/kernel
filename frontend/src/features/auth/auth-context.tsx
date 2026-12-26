import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, onUnauthorized } from '@/lib/api'
import { clearSessionCache } from '@/features/classes/offline'
import * as authApi from './api'
import { AuthContext, ME_QUERY_KEY } from './use-auth'

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient()
  const [signedOut, setSignedOut] = useState(false)

  const { data: user, isLoading } = useQuery({
    queryKey: ME_QUERY_KEY,
    queryFn: async () => {
      try {
        return await authApi.fetchMe()
      } catch (e) {
        if (e instanceof ApiError && e.status === 401) return null
        throw e
      }
    },
    staleTime: 5 * 60_000,
    retry: false,
  })

  useEffect(
    () =>
      onUnauthorized(() => {
        queryClient.setQueryData(ME_QUERY_KEY, null)
        queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== 'auth' && q.queryKey[0] !== 'public' })
      clearSessionCache()
      }),
    [queryClient],
  )

  // Color institucional como color primario de la interfaz.
  useEffect(() => {
    const color = user?.institution?.primary_color
    if (color) document.documentElement.style.setProperty('--primary', color)
    else document.documentElement.style.removeProperty('--primary')
  }, [user?.institution?.primary_color])

  const permissionSet = useMemo(() => new Set(user?.permissions ?? []), [user])
  const can = useCallback((p: string) => permissionSet.has(p), [permissionSet])
  const canAny = useCallback((ps: string[]) => ps.some((p) => permissionSet.has(p)), [permissionSet])

  const login = useCallback(
    async (values: { email: string; password: string }) => {
      const loggedIn = await authApi.login(values)
      setSignedOut(false)
      queryClient.setQueryData(ME_QUERY_KEY, loggedIn)
      return loggedIn
    },
    [queryClient],
  )

  const logout = useCallback(async () => {
    setSignedOut(true)
    try {
      await authApi.logout()
    } finally {
      // No usar queryClient.clear(): eliminaría la consulta que observa este proveedor y la UI
      // conservaría el usuario anterior. Se anula el perfil y se descartan los demás datos.
      queryClient.setQueryData(ME_QUERY_KEY, null)
      queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== 'auth' && q.queryKey[0] !== 'public' })
      clearSessionCache()
    }
  }, [queryClient])

  const value = useMemo(
    () => ({ user: user ?? null, isLoading, signedOut, can, canAny, login, logout }),
    [user, isLoading, signedOut, can, canAny, login, logout],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

