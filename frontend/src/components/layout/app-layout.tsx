import { useEffect, useState } from 'react'
import { Outlet, useMatch, useNavigate } from 'react-router'
import { NotificationsBell } from '@/features/communication/notifications-bell'
import { KeyRound, LogOut, Menu, Moon, PanelLeftClose, PanelLeftOpen, Sun } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { cn, initials } from '@/lib/utils'
import { Avatar, AvatarFallback } from '@/components/ui/avatar'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet'
import { BreadcrumbProvider } from './breadcrumb-context'
import { Breadcrumbs } from './breadcrumbs'
import { ModuleSearch } from './module-search'
import { SidebarNav } from './sidebar'
import { applyTheme, getInitialTheme, type Theme } from './theme'

const COLLAPSE_KEY = 'sige.sidebar.collapsed'

export function AppLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [mobileOpen, setMobileOpen] = useState(false)
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return localStorage.getItem(COLLAPSE_KEY) === '1'
    } catch {
      return false
    }
  })
  const [theme, setTheme] = useState<Theme>(getInitialTheme)
  // El horario general usa todo el ancho de la pantalla (muchas columnas).
  const fullWidth = !!useMatch('/horarios/general')

  useEffect(() => applyTheme(theme), [theme])
  useEffect(() => {
    try {
      localStorage.setItem(COLLAPSE_KEY, collapsed ? '1' : '0')
    } catch {
      /* sin persistencia */
    }
  }, [collapsed])

  const handleLogout = async () => {
    await logout()
    toast.success('Sesión cerrada')
    navigate('/login', { replace: true, state: null })
  }

  return (
    <div className="flex min-h-dvh">
      <aside className={cn('bg-sidebar sticky top-0 hidden h-dvh shrink-0 border-r transition-[width] duration-200 lg:block', collapsed ? 'w-16' : 'w-64')}>
        <SidebarNav collapsed={collapsed} />
      </aside>

      <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
        <SheetContent side="left" className="bg-sidebar w-64 p-0">
          <SheetTitle>Menú</SheetTitle>
          <SheetDescription>Navegación principal</SheetDescription>
          <SidebarNav onNavigate={() => setMobileOpen(false)} />
        </SheetContent>
      </Sheet>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="bg-background/90 sticky top-0 z-30 flex h-14 items-center gap-2 border-b px-4 backdrop-blur">
          <Button variant="ghost" size="icon" className="lg:hidden" onClick={() => setMobileOpen(true)} aria-label="Abrir menú">
            <Menu />
          </Button>
          <Button variant="ghost" size="icon" className="hidden lg:inline-flex" onClick={() => setCollapsed((c) => !c)} aria-label={collapsed ? 'Expandir menú' : 'Plegar menú'}>
            {collapsed ? <PanelLeftOpen /> : <PanelLeftClose />}
          </Button>
          <div className="flex flex-1 justify-center sm:justify-start">
            <ModuleSearch />
          </div>
          <NotificationsBell />
          <Button variant="ghost" size="icon" onClick={() => setTheme((t) => (t === 'dark' ? 'light' : 'dark'))} aria-label="Cambiar tema">
            {theme === 'dark' ? <Sun /> : <Moon />}
          </Button>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" className="gap-2 px-2" aria-label="Menú de usuario">
                <Avatar>
                  <AvatarFallback>{initials(user?.name ?? '?')}</AvatarFallback>
                </Avatar>
                <span className="hidden max-w-36 truncate text-sm md:inline">{user?.name}</span>
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-60">
              <DropdownMenuLabel>
                <p className="truncate">{user?.name}</p>
                <p className="text-muted-foreground truncate text-xs font-normal">{user?.email}</p>
                <p className="text-muted-foreground mt-1 text-xs font-normal">{user?.roles.map((r) => r.display_name).join(', ')}</p>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem onSelect={() => navigate('/cambiar-contrasena')}>
                <KeyRound /> Cambiar contraseña
              </DropdownMenuItem>
              <DropdownMenuItem variant="destructive" onSelect={handleLogout}>
                <LogOut /> Cerrar sesión
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </header>

        <main className={cn('mx-auto w-full flex-1 space-y-6 p-4 md:p-6', fullWidth ? 'max-w-none' : 'max-w-7xl')}>
          <BreadcrumbProvider>
            <Breadcrumbs />
            <Outlet />
          </BreadcrumbProvider>
        </main>
      </div>
    </div>
  )
}
