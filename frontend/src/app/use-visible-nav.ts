import { useAuth } from '@/features/auth/use-auth'
import { NAV_ITEMS, type NavItem } from './navigation'

/** Entradas de menú que el usuario puede ver según sus permisos. */
export function useVisibleNav(): NavItem[] {
  const { user, canAny } = useAuth()
  return NAV_ITEMS.filter((item) => canAny(item.permissions) && (!item.teacherOnly || !!user?.teacher_id))
}
