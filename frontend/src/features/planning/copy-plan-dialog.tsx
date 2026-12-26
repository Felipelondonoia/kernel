import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { useCopySources, usePlanActions } from './api'
import { StatusBadge } from './status-badge'
import type { PlanDetail } from './types'

export function CopyPlanDialog({ detail, onClose }: { detail: PlanDetail; onClose: () => void }) {
  const sources = useCopySources(detail.offering.id, detail.assessment_period.id, true)
  const { create } = usePlanActions(detail.offering.id, detail.assessment_period.id)
  const [selected, setSelected] = useState<number | null>(null)
  const [withActivities, setWithActivities] = useState(detail.activities.length === 0)

  const copy = async () => {
    if (!selected) return
    try {
      await create.mutateAsync({ copy_from_id: selected, with_activities: withActivities })
      toast.success('Plan copiado. Revise las fechas y ajústelo a este grupo.')
      onClose()
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>Copiar un plan de {detail.offering.subject.name}</DialogTitle>
          <DialogDescription>Planes de la misma asignatura en otros grupos, cortes o años. El plan copiado queda en borrador.</DialogDescription>
        </DialogHeader>
        <div role="radiogroup" aria-label="Plan de origen" className="grid max-h-80 gap-2 overflow-y-auto">
          {sources.isPending && <Skeleton className="h-16 w-full" />}
          {sources.isError && <p className="text-destructive text-sm">{errorText(sources.error, 'No fue posible cargar los planes.')}</p>}
          {sources.data?.length === 0 && <p className="text-muted-foreground rounded-lg border border-dashed p-4 text-center text-sm">Aún no hay otros planes de esta asignatura.</p>}
          {sources.data?.map((s) => (
            <button
              key={s.id}
              type="button"
              role="radio"
              aria-checked={selected === s.id}
              onClick={() => setSelected(s.id)}
              className={cn('hover:border-primary/50 flex items-center justify-between gap-3 rounded-lg border p-3 text-left', selected === s.id && 'border-primary ring-primary/30 ring-2')}
            >
              <span>
                <span className="block text-sm font-medium">{s.group} · {s.period}{s.year && <span className="text-muted-foreground font-normal"> · {s.year}</span>}</span>
                <span className="text-muted-foreground block text-xs">{s.teacher ?? 'Sin docente'} · {s.units} unidades · {s.activities} actividades{s.same_group && ' · este grupo'}</span>
              </span>
              <StatusBadge status={s.status} />
            </button>
          ))}
        </div>
        <div className="flex items-start gap-2">
          <Checkbox id="with-activities" checked={withActivities} onCheckedChange={(v) => setWithActivities(v === true)} />
          <div className="grid gap-0.5">
            <Label htmlFor="with-activities">Copiar también las actividades a la planilla</Label>
            <p className="text-muted-foreground text-xs">
              {detail.activities.length > 0 ? `La planilla ya tiene actividades que suman ${detail.weight_total} %; solo se copian si el total no pasa de 100 %.` : 'Se crean con sus porcentajes y fechas corridas a este corte.'}
            </p>
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button disabled={!selected || create.isPending} onClick={copy}>{create.isPending && <Loader2 className="animate-spin" />} Copiar plan</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
