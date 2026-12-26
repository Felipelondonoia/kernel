import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Bell, CheckCheck } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { cn } from '@/lib/utils'
import { useCounters, useNotifications, useReadAllNotifications, useReadNotification } from './api'
import { relative } from './format'
import { NotificationIcon } from './notification-icon'

/** Campana de la barra superior: avisos sin leer y los más recientes. */
export function NotificationsBell() {
  const [open, setOpen] = useState(false)
  const counters = useCounters()
  const list = useNotifications({ per_page: 8 }, open)
  const read = useReadNotification()
  const readAll = useReadAllNotifications()
  const navigate = useNavigate()
  const unread = counters.data?.notifications ?? 0

  return (
    <DropdownMenu open={open} onOpenChange={setOpen}>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" className="relative" aria-label={unread ? `Avisos: ${unread} sin leer` : 'Avisos'}>
          <Bell />
          {unread > 0 && (
            <span className="bg-destructive absolute top-1 right-1 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] leading-none font-semibold text-white">
              {unread > 99 ? '99+' : unread}
            </span>
          )}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-[min(24rem,calc(100vw-1rem))] p-0">
        <div className="flex items-center justify-between border-b px-3 py-2">
          <p className="text-sm font-semibold">Avisos</p>
          {unread > 0 && (
            <Button variant="ghost" size="sm" className="h-7 text-xs" disabled={readAll.isPending} onClick={() => readAll.mutate()}>
              <CheckCheck /> Marcar todo como leído
            </Button>
          )}
        </div>
        <ul aria-label="Avisos recientes" className="max-h-96 overflow-y-auto">
          {list.data?.data.length === 0 && <li className="text-muted-foreground px-3 py-8 text-center text-sm">No tiene avisos.</li>}
          {!list.data && <li className="text-muted-foreground px-3 py-8 text-center text-sm">Cargando…</li>}
          {list.data?.data.map((n) => (
            <li key={n.id}>
              <button
                type="button"
                className={cn('hover:bg-muted flex w-full gap-3 px-3 py-2.5 text-left', !n.read && 'bg-primary/5')}
                onClick={() => {
                  if (!n.read) read.mutate(n.id)
                  setOpen(false)
                  if (n.url) navigate(n.url)
                }}
              >
                <NotificationIcon type={n.type} />
                <span className="min-w-0 flex-1">
                  <span className={cn('block text-sm leading-snug', !n.read && 'font-semibold')}>{n.title}</span>
                  {n.body && <span className="text-muted-foreground line-clamp-2 block text-xs">{n.body}</span>}
                  <span className="text-muted-foreground mt-0.5 block text-[11px]">{relative(n.at)}</span>
                </span>
                {!n.read && <span className="bg-primary mt-1.5 size-2 shrink-0 rounded-full" aria-label="Sin leer" />}
              </button>
            </li>
          ))}
        </ul>
        <div className="border-t p-1">
          <Button asChild variant="ghost" size="sm" className="w-full">
            <Link to="/avisos" onClick={() => setOpen(false)}>Ver todos los avisos</Link>
          </Button>
        </div>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}
