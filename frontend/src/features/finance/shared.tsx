import { useState, type ReactNode } from 'react'
import { useNavigate } from 'react-router'
import { Search } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { useDebounce } from '@/hooks/use-debounce'
import { cn } from '@/lib/utils'
import { useStudentSearch } from './api'

export function Stat({ label, value, hint, tone }: { label: string; value: ReactNode; hint?: ReactNode; tone?: string }) {
  return (
    <Card className="gap-1 py-4">
      <CardContent>
        <div className="text-muted-foreground text-xs">{label}</div>
        <div className={cn('text-2xl font-semibold tabular-nums', tone)}>{value}</div>
        {hint && <div className="text-muted-foreground text-xs">{hint}</div>}
      </CardContent>
    </Card>
  )
}

/** Diálogo que pide un motivo (mínimo 10 caracteres) antes de una acción que no se deshace. */
export function ReasonDialog({ open, onOpenChange, title, description, confirm, pending, onConfirm }: {
  open: boolean
  onOpenChange: (v: boolean) => void
  title: string
  description: string
  confirm: string
  pending?: boolean
  onConfirm: (reason: string) => void
}) {
  const [reason, setReason] = useState('')
  const ok = reason.trim().length >= 10
  return (
    <Dialog open={open} onOpenChange={(v) => { onOpenChange(v); if (!v) setReason('') }}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>
        <div className="space-y-1.5">
          <Label htmlFor="reason">Motivo</Label>
          <Textarea id="reason" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={300} rows={3} />
          <p className="text-muted-foreground text-xs">Mínimo 10 caracteres. Queda en la auditoría.</p>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
          <Button variant="destructive" disabled={!ok || pending} onClick={() => onConfirm(reason.trim())}>{confirm}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

/** Buscador de estudiantes que lleva a su estado de cuenta. */
export function StudentFinder() {
  const [q, setQ] = useState('')
  const debounced = useDebounce(q, 250)
  const { data, isFetching } = useStudentSearch(debounced)
  const navigate = useNavigate()
  return (
    <div className="relative w-full max-w-md">
      <Search className="text-muted-foreground pointer-events-none absolute top-2.5 left-2.5 size-4" />
      <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar estudiante por nombre, código o documento" aria-label="Buscar estudiante" className="pl-8" />
      {debounced.trim().length >= 2 && (
        <div className="bg-popover absolute z-20 mt-1 w-full rounded-md border shadow-md">
          {isFetching && !data && <div className="text-muted-foreground p-3 text-sm">Buscando…</div>}
          {data && data.length === 0 && <div className="text-muted-foreground p-3 text-sm">Sin resultados.</div>}
          {data?.map((s) => (
            <button key={s.id} type="button" onClick={() => navigate(`/finanzas/estudiantes/${s.id}`)}
              className="hover:bg-accent flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm">
              <span>{s.name}</span>
              <span className="text-muted-foreground text-xs tabular-nums">{s.code}{s.group ? ` · ${s.group}` : ''}</span>
            </button>
          ))}
        </div>
      )}
    </div>
  )
}
