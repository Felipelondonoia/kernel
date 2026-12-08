import { Navigate } from 'react-router'
import { useAuth } from '@/features/auth/use-auth'
import { EmptyState } from '@/components/common/states'

/** "Mi carga académica": abre el perfil docente vinculado a la cuenta. */
export function MyTeachingLoadRedirect() {
  const { user } = useAuth()
  if (user?.teacher_id) return <Navigate to={`/docentes/${user.teacher_id}`} replace />
  return <EmptyState title="Su cuenta no está vinculada a un perfil docente" description="Solicite a la administración que vincule su cuenta." />
}
