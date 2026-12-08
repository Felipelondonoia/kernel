import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { useAssignTeacher, useCandidates } from '@/features/academic/api'
import { formatHours } from '@/lib/utils'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Offering } from '@/types/api'

const NONE = '__none__'

/**
 * Selector de docente para una asignatura del grupo. Los candidatos y su elegibilidad
 * (habilitación, estado y carga) los calcula el backend; la asignación se vuelve a validar al guardar.
 */
export function TeacherAssignCell({ offering, disabled }: { offering: Offering; disabled?: boolean }) {
  const [open, setOpen] = useState(false)
  const candidates = useCandidates(offering.id, open)
  const assign = useAssignTeacher()
  const current = offering.teacher ? String(offering.teacher.id) : NONE

  const onChange = async (value: string) => {
    if (value === current) return
    const teacherId = value === NONE ? null : Number(value)
    try {
      await assign.mutateAsync({ offeringId: offering.id, teacherId })
      const name = candidates.data?.find((c) => c.id === teacherId)?.name
      toast.success(teacherId === null ? `${offering.subject.name} quedó sin docente` : `${name ?? 'Docente'} asignado a ${offering.subject.name}`)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible asignar el docente.')
    }
  }

  return (
    <Select value={current} onValueChange={onChange} open={open} onOpenChange={setOpen} disabled={disabled || assign.isPending}>
      <SelectTrigger className="w-full min-w-52 sm:w-72" aria-label={`Docente de ${offering.subject.name}`}>
        {assign.isPending ? (
          <span className="flex items-center gap-2"><Loader2 className="size-4 animate-spin" /> Guardando…</span>
        ) : offering.teacher ? (
          <SelectValue>{offering.teacher.name}</SelectValue>
        ) : (
          <span className="text-foreground flex items-center gap-2 text-sm"><span className="bg-warning size-2 rounded-full" aria-hidden /> Sin docente</span>
        )}
      </SelectTrigger>
      <SelectContent className="max-w-[min(26rem,calc(100vw-2rem))]">
        {candidates.isLoading ? (
          <div className="text-muted-foreground flex items-center gap-2 p-3 text-sm"><Loader2 className="size-4 animate-spin" /> Buscando docentes habilitados…</div>
        ) : (
          <>
            <SelectItem value={NONE}>Sin docente</SelectItem>
            {candidates.data?.length === 0 && (
              <p className="text-muted-foreground px-2 py-2 text-xs">Ningún docente está habilitado para {offering.subject.name}. Habilítelo desde su perfil.</p>
            )}
            {candidates.data?.map((c) => (
              <SelectItem key={c.id} value={String(c.id)} disabled={!c.eligible && !c.is_current} className="items-start py-2">
                <span className="grid gap-0.5">
                  <span className="font-medium">{c.name}</span>
                  <span className="text-muted-foreground text-xs tabular-nums">
                    {formatHours(c.assigned_hours)}{c.max_weekly_hours ? ` de ${formatHours(c.max_weekly_hours)}` : ''} h asignadas
                    {c.eligible && !c.is_current ? ` · quedaría en ${formatHours(c.assigned_hours + offering.weekly_hours)} h` : ''}
                  </span>
                  {!c.eligible && c.reason && <span className="text-destructive text-xs whitespace-normal">{c.reason}</span>}
                </span>
              </SelectItem>
            ))}
          </>
        )}
      </SelectContent>
    </Select>
  )
}
