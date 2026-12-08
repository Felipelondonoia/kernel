import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { useActiveSubjects, useAddGroupSubjects } from '@/features/academic/api'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import type { Group } from '@/types/api'

export function AddSubjectsDialog({ group, open, onOpenChange }: { group: Group; open: boolean; onOpenChange: (o: boolean) => void }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-xl">{open && <AddSubjectsForm group={group} onDone={() => onOpenChange(false)} />}</DialogContent>
    </Dialog>
  )
}

function AddSubjectsForm({ group, onDone }: { group: Group; onDone: () => void }) {
  const subjects = useActiveSubjects()
  const add = useAddGroupSubjects()
  const existing = new Set(group.offerings?.map((o) => o.subject.id))
  const available = subjects.data?.data.filter((s) => !existing.has(s.id)) ?? []
  const [selected, setSelected] = useState<Record<number, string>>({})

  const submit = async () => {
    const items = Object.entries(selected).map(([id, hours]) => ({ subject_id: Number(id), weekly_hours: hours ? Number(hours) : undefined }))
    if (!items.length) return
    try {
      await add.mutateAsync({ groupId: group.id, subjects: items })
      toast.success(items.length === 1 ? 'Asignatura agregada' : `${items.length} asignaturas agregadas`)
      onDone()
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible agregar las asignaturas.')
    }
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>Agregar asignaturas a {group.code}</DialogTitle>
        <DialogDescription>Ajuste las horas semanales si este grado usa una intensidad distinta a la sugerida.</DialogDescription>
      </DialogHeader>
      {subjects.isLoading ? (
        <p className="text-muted-foreground text-sm">Cargando asignaturas…</p>
      ) : available.length === 0 ? (
        <p className="text-muted-foreground text-sm">El grupo ya tiene todas las asignaturas activas.</p>
      ) : (
        <ul className="grid max-h-[55vh] gap-1 overflow-y-auto pr-1">
          {available.map((s) => {
            const on = s.id in selected
            return (
              <li key={s.id} className="hover:bg-muted/50 flex items-center gap-3 rounded-md px-2 py-1.5">
                <Checkbox
                  id={`add-subject-${s.id}`}
                  checked={on}
                  onCheckedChange={(v) => setSelected((cur) => {
                    const next = { ...cur }
                    if (v) next[s.id] = String(s.default_weekly_hours)
                    else delete next[s.id]
                    return next
                  })}
                />
                <label htmlFor={`add-subject-${s.id}`} className="flex-1 text-sm">{s.name} <span className="text-muted-foreground text-xs">{s.code}</span></label>
                <Input
                  type="number" min="0.5" max="40" step="0.5" inputMode="decimal" aria-label={`Horas semanales de ${s.name}`}
                  className="h-8 w-20" disabled={!on}
                  value={on ? selected[s.id] : String(s.default_weekly_hours)}
                  onChange={(e) => setSelected((cur) => ({ ...cur, [s.id]: e.target.value }))}
                />
              </li>
            )
          })}
        </ul>
      )}
      <DialogFooter>
        <Button variant="outline" onClick={onDone}>Cancelar</Button>
        <Button onClick={submit} disabled={add.isPending || Object.keys(selected).length === 0}>
          {add.isPending && <Loader2 className="animate-spin" />}
          Agregar {Object.keys(selected).length || ''}
        </Button>
      </DialogFooter>
    </>
  )
}
