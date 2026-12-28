import { Navigate, Outlet, useLocation } from 'react-router'
import { Loader2 } from 'lucide-react'
import { useAuth } from '@/features/auth/use-auth'
import { ForbiddenPage } from '@/components/common/status-pages'

export function FullPageLoader() {
  return (
    <div className="flex min-h-dvh items-center justify-center" role="status" aria-live="polite">
      <Loader2 className="text-primary size-8 animate-spin" />
      <span className="sr-only">Cargando…</span>
    </div>
  )
}

export function RequireAuth() {
  const { user, isLoading, signedOut } = useAuth()
  const location = useLocation()
  if (isLoading) return <FullPageLoader />
  // Solo se recuerda la ruta cuando la sesión expiró o no existía, no tras un cierre explícito.
  if (!user) return <Navigate to="/login" replace state={signedOut ? undefined : { from: location.pathname + location.search }} />
  // Con contraseña temporal solo se permite crear una propia.
  if (user.must_change_password && location.pathname !== '/cambiar-contrasena') return <Navigate to="/cambiar-contrasena" replace />
  return <Outlet />
}

/** Única fuente de la redirección post-login: vuelve a la ruta solicitada o al dashboard. */
export function RedirectIfAuthenticated() {
  const { user, isLoading } = useAuth()
  const location = useLocation()
  if (isLoading) return <FullPageLoader />
  if (!user) return <Outlet />
  const from = (location.state as { from?: string } | null)?.from
  return <Navigate to={from && from !== '/login' ? from : '/dashboard'} replace />
}

export function RequirePermission({ permission }: { permission: string | string[] }) {
  const { canAny } = useAuth()
  return canAny(Array.isArray(permission) ? permission : [permission]) ? <Outlet /> : <ForbiddenPage />
}
