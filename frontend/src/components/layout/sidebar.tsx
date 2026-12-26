import { NavLink } from 'react-router'
import { GraduationCap } from 'lucide-react'
import { useAuth } from '@/features/auth/use-auth'
import { useVisibleNav } from '@/app/use-visible-nav'
import { useCounters } from '@/features/communication/api'
import { cn } from '@/lib/utils'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'

export function SidebarNav({ collapsed = false, onNavigate }: { collapsed?: boolean; onNavigate?: () => void }) {
  const items = useVisibleNav()
  const { user } = useAuth()
  const sections = [...new Set(items.map((i) => i.section))]
  const counters = useCounters(items.some((i) => i.counter))

  return (
    <div className="flex h-full flex-col">
      <div className={cn('flex h-14 items-center gap-2 border-b px-4', collapsed && 'justify-center px-0')}>
        <div className="bg-primary text-primary-foreground flex size-8 shrink-0 items-center justify-center rounded-lg">
          <GraduationCap className="size-5" aria-hidden />
        </div>
        {!collapsed && (
          <div className="min-w-0">
            <p className="text-sm leading-tight font-semibold">Kernel Aula</p>
            <p className="text-muted-foreground truncate text-xs">{user?.institution?.name ?? 'Administración del sistema'}</p>
          </div>
        )}
      </div>
      <nav aria-label="Menú principal" className="flex-1 space-y-4 overflow-y-auto p-2">
        {sections.map((section) => (
          <div key={section}>
            {!collapsed && <p className="text-muted-foreground px-3 pb-1 text-[11px] font-semibold tracking-wider uppercase">{section}</p>}
            <ul className="space-y-0.5">
              {items
                .filter((i) => i.section === section)
                .map((item) => {
                  const count = item.counter ? counters.data?.[item.counter] ?? 0 : 0
                  const link = (
                    <NavLink
                      to={item.path}
                      // Coincidencia exacta solo si otra opción del menú cuelga de esta ruta (p. ej. /horarios y /horarios/general).
                      end={items.some((o) => o.path.startsWith(item.path + '/'))}
                      onClick={onNavigate}
                      className={({ isActive }) =>
                        cn(
                          'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors',
                          'hover:bg-sidebar-accent text-sidebar-foreground/80 hover:text-sidebar-foreground',
                          isActive && 'bg-primary/10 text-primary hover:bg-primary/15 hover:text-primary',
                          collapsed && 'justify-center px-0',
                        )
                      }
                    >
                      <span className="relative">
                        <item.icon className="size-4 shrink-0" aria-hidden />
                        {collapsed && count > 0 && <span className="bg-primary absolute -top-1 -right-1 size-2 rounded-full" aria-hidden />}
                      </span>
                      {collapsed ? <span className="sr-only">{item.label}{count > 0 ? ` (${count} sin leer)` : ''}</span> : item.label}
                      {!collapsed && count > 0 && (
                        <span className="bg-primary text-primary-foreground ml-auto rounded-full px-1.5 text-[10px] leading-4 font-semibold" aria-label={`${count} sin leer`}>{count > 99 ? '99+' : count}</span>
                      )}
                    </NavLink>
                  )
                  return (
                    <li key={item.path}>
                      {collapsed ? (
                        <Tooltip>
                          <TooltipTrigger asChild>{link}</TooltipTrigger>
                          <TooltipContent side="right">{item.label}</TooltipContent>
                        </Tooltip>
                      ) : (
                        link
                      )}
                    </li>
                  )
                })}
            </ul>
          </div>
        ))}
      </nav>
    </div>
  )
}
