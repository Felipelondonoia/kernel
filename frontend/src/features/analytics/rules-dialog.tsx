import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { useRules, useSaveRules } from './api'
import type { Rules, RulesResponse } from './types'

const GROUPS: { title: string; keys: (keyof Rules)[] }[] = [
  { title: 'Riesgo alto (rojo)', keys: ['red_failing_subjects', 'red_absence_pct', 'red_coexistence_type'] },
  { title: 'En observación (amarillo)', keys: ['yellow_failing_subjects', 'yellow_absence_pct', 'yellow_coexistence_type', 'yellow_score_drop', 'yellow_missing_work'] },
  { title: 'Promoción (comisión y DANE)', keys: ['fail_year_subjects'] },
]

const label = (t: string) => t.replace(/^(Rojo|Amarillo|Promoción): /, '').replace(/^./, (c) => c.toUpperCase())

/** Umbrales del semáforo y regla de promoción, configurables por coordinación. */
export function RulesDialog({ open, onClose, canEdit }: { open: boolean; onClose: () => void; canEdit: boolean }) {
  const query = useRules(open)
  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>Reglas del semáforo</DialogTitle>
          <DialogDescription>Un estudiante queda en rojo o amarillo si cumple cualquiera de las condiciones. Las causas siempre se muestran.</DialogDescription>
        </DialogHeader>
        {query.data ? <RulesForm key={JSON.stringify(query.data.rules)} data={query.data} onClose={onClose} canEdit={canEdit} /> : <Skeleton className="h-72 w-full" />}
      </DialogContent>
    </Dialog>
  )
}

function RulesForm({ data, onClose, canEdit }: { data: RulesResponse; onClose: () => void; canEdit: boolean }) {
  const [values, setValues] = useState<Record<string, string>>(() => Object.fromEntries(Object.entries(data.rules).map(([k, v]) => [k, String(v).replace('.', ',')])))
  const save = useSaveRules()
  const [error, setError] = useState<string | null>(null)
  const submit = () => {
    const rules = Object.fromEntries(Object.entries(values).map(([k, v]) => [k, Number(v.replace(',', '.'))])) as Rules
    if (Object.values(rules).some((v) => !Number.isFinite(v))) {
      setError('Todos los valores deben ser números.')
      return
    }
    save.mutate(rules, {
      onSuccess: () => {
        toast.success('Reglas guardadas')
        onClose()
      },
      onError: (e) => setError(errorText(e)),
    })
  }
  return (
    <>
      <div className="max-h-[60vh] space-y-4 overflow-y-auto pr-1">
        {GROUPS.map((g) => (
          <fieldset key={g.title} className="space-y-2">
            <legend className="text-sm font-medium">{g.title}</legend>
            {g.keys.map((k) => (
              <div key={k} className="flex items-center justify-between gap-3">
                <Label htmlFor={`rule-${k}`} className="text-muted-foreground font-normal">{label(data.labels[k])}</Label>
                <Input id={`rule-${k}`} inputMode="decimal" className="w-20 text-right" value={values[k]} disabled={!canEdit} onChange={(e) => setValues((v) => ({ ...v, [k]: e.target.value }))} />
              </div>
            ))}
          </fieldset>
        ))}
        {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
      </div>
      <DialogFooter>
        {canEdit && (
          <Button variant="ghost" className="mr-auto" onClick={() => setValues(Object.fromEntries(Object.entries(data.defaults).map(([k, v]) => [k, String(v).replace('.', ',')])))}>Valores por defecto</Button>
        )}
        <Button variant="outline" onClick={onClose}>{canEdit ? 'Cancelar' : 'Cerrar'}</Button>
        {canEdit && <Button onClick={submit} disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>}
      </DialogFooter>
    </>
  )
}
