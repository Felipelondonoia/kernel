import { ChevronLeft, ChevronRight, CloudOff, RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { longDate, shiftDate } from './labels'

export function DateNavigator({ date, today, onChange }: { date: string; today: string; onChange: (d: string | undefined) => void }) {
  return (
    <div className="flex flex-wrap items-center gap-2">
      <Button variant="outline" size="icon" aria-label="Día anterior" onClick={() => onChange(shiftDate(date, -1))}>
        <ChevronLeft />
      </Button>
      <Input type="date" aria-label="Fecha" value={date} onChange={(e) => e.target.value && onChange(e.target.value)} className="w-40" />
      <Button variant="outline" size="icon" aria-label="Día siguiente" onClick={() => onChange(shiftDate(date, 1))}>
        <ChevronRight />
      </Button>
      {date !== today && (
        <Button variant="ghost" onClick={() => onChange(undefined)}>
          Hoy
        </Button>
      )}
      <span className="text-muted-foreground text-sm first-letter:uppercase">{longDate(date, true)}</span>
    </div>
  )
}

export function OfflineBanner({ online, pending, syncing, onSync }: { online: boolean; pending: number; syncing: boolean; onSync: () => void }) {
  if (online && pending === 0) return null
  return (
    <div role="status" className="flex flex-wrap items-center gap-3 rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-200">
      <CloudOff className="size-4 shrink-0" />
      <span className="flex-1">
        {online ? '' : 'Sin conexión. '}
        {pending > 0
          ? `${pending === 1 ? 'Hay 1 registro guardado' : `Hay ${pending} registros guardados`} en este dispositivo; se enviarán al recuperar la conexión.`
          : 'Puede seguir tomando asistencia: se guardará en este dispositivo.'}
      </span>
      {online && pending > 0 && (
        <Button size="sm" variant="outline" onClick={onSync} disabled={syncing}>
          <RefreshCw className={syncing ? 'animate-spin' : ''} /> Sincronizar ahora
        </Button>
      )}
    </div>
  )
}
