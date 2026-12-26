import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { useMessageSettings, useSaveMessageSettings } from './api'
import { DAYS } from './format'
import type { MessageSettings } from './types'

/** Horario de atención del funcionario: la familia lo ve al escribirle. */
export function OfficeHoursDialog({ onClose }: { onClose: () => void }) {
  const settings = useMessageSettings(true)
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Horario de atención</DialogTitle>
          <DialogDescription>Las familias ven este horario al escribirle. Los mensajes llegan a cualquier hora, pero se espera respuesta dentro del horario.</DialogDescription>
        </DialogHeader>
        {settings.data ? <OfficeHoursForm initial={settings.data} onClose={onClose} /> : <p className="text-muted-foreground text-sm">Cargando…</p>}
      </DialogContent>
    </Dialog>
  )
}

function OfficeHoursForm({ initial, onClose }: { initial: MessageSettings; onClose: () => void }) {
  const save = useSaveMessageSettings()
  const byDay = new Map(initial.office_hours.map((h) => [h.day, h]))
  const [rows, setRows] = useState(() => [1, 2, 3, 4, 5, 6].map((d) => ({ day: d, on: byDay.has(d), start: byDay.get(d)?.start ?? '12:00', end: byDay.get(d)?.end ?? '14:00' })))
  const [away, setAway] = useState(initial.away_message ?? '')
  const [error, setError] = useState<string>()
  const update = (day: number, patch: Partial<(typeof rows)[number]>) => setRows((r) => r.map((x) => (x.day === day ? { ...x, ...patch } : x)))

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    try {
      const r = await save.mutateAsync({ office_hours: rows.filter((r) => r.on).map(({ day, start, end }) => ({ day, start, end })), away_message: away.trim() || null })
      toast.success(r.message)
      onClose()
    } catch (err) {
      setError(errorText(err))
    }
  }

  return (
    <form onSubmit={submit} className="grid gap-4" noValidate>
      <ul className="grid gap-2">
        {rows.map((r) => (
          <li key={r.day} className="grid grid-cols-[7rem_1fr_auto_1fr] items-center gap-2">
            <label className="flex items-center gap-2 text-sm">
              <Checkbox checked={r.on} onCheckedChange={(v) => update(r.day, { on: v === true })} aria-label={`Atiende el ${DAYS[r.day].toLowerCase()}`} />
              {DAYS[r.day]}
            </label>
            <Input type="time" aria-label={`Desde (${DAYS[r.day]})`} value={r.start} disabled={!r.on} onChange={(e) => update(r.day, { start: e.target.value })} />
            <span className="text-muted-foreground text-sm">a</span>
            <Input type="time" aria-label={`Hasta (${DAYS[r.day]})`} value={r.end} disabled={!r.on} onChange={(e) => update(r.day, { end: e.target.value })} />
          </li>
        ))}
      </ul>
      <div className="grid gap-1.5">
        <label htmlFor="away" className="text-sm font-medium">Mensaje fuera del horario (opcional)</label>
        <Textarea id="away" rows={2} maxLength={300} value={away} onChange={(e) => setAway(e.target.value)} placeholder="Gracias por escribir. Respondo en mi horario de atención." />
      </div>
      {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
      <DialogFooter>
        <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
        <Button type="submit" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
      </DialogFooter>
    </form>
  )
}
