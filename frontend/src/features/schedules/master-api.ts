import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { MasterSchedule, ScheduleBlock } from '@/types/api'

export const masterKey = (periodId?: number, shiftId?: number) => ['schedules', 'master', periodId, shiftId] as const

export function useMasterSchedule(periodId?: number, shiftId?: number) {
  return useQuery({
    queryKey: masterKey(periodId, shiftId),
    queryFn: async () => (await http.get<{ data: MasterSchedule }>('/schedules/master', { params: { academic_period_id: periodId, shift_id: shiftId } })).data.data,
    placeholderData: keepPreviousData,
  })
}

type Override = { override?: boolean; override_reason?: string }
export type Slot = { weekday: number; start_time: string; end_time: string }

/**
 * Mutaciones del horario general. Mover e intercambiar aplican el cambio en pantalla de inmediato
 * (actualización optimista) y lo revierten si el servidor lo rechaza.
 */
export function useMasterMutations(key: ReturnType<typeof masterKey>) {
  const qc = useQueryClient()
  const patch = (fn: (blocks: ScheduleBlock[]) => ScheduleBlock[]) => {
    const previous = qc.getQueryData<MasterSchedule>(key)
    if (previous) qc.setQueryData<MasterSchedule>(key, { ...previous, blocks: fn(previous.blocks) })
    return { previous }
  }
  const settle = () => {
    for (const k of [['schedules'], ['groups'], ['dashboard'], ['classrooms']]) qc.invalidateQueries({ queryKey: k })
  }
  const rollback = (_e: unknown, _v: unknown, ctx: { previous?: MasterSchedule } | undefined) => {
    if (ctx?.previous) qc.setQueryData(key, ctx.previous)
  }

  const move = useMutation({
    mutationFn: async ({ id, slot, ...o }: { id: number; slot: Slot } & Override) => (await http.put<{ data: ScheduleBlock }>(`/schedules/${id}`, { ...slot, ...o })).data.data,
    onMutate: ({ id, slot }) => patch((blocks) => blocks.map((b) => (b.id === id ? { ...b, ...slot } : b))),
    onError: rollback,
    onSettled: settle,
  })

  const swap = useMutation({
    mutationFn: async ({ firstId, secondId, ...o }: { firstId: number; secondId: number } & Override) =>
      (await http.post<{ data: ScheduleBlock[] }>('/schedules/swap', { first_id: firstId, second_id: secondId, ...o })).data.data,
    onMutate: ({ firstId, secondId }) =>
      patch((blocks) => {
        const a = blocks.find((b) => b.id === firstId)
        const b = blocks.find((x) => x.id === secondId)
        if (!a || !b) return blocks
        const slotOf = (s: ScheduleBlock) => ({ weekday: s.weekday, start_time: s.start_time, end_time: s.end_time })
        return blocks.map((x) => (x.id === a.id ? { ...x, ...slotOf(b) } : x.id === b.id ? { ...x, ...slotOf(a) } : x))
      }),
    onError: rollback,
    onSettled: settle,
  })

  const create = useMutation({
    mutationFn: async (payload: { subject_offering_id: number; classroom_id: number | null } & Slot & Override) =>
      (await http.post<{ data: ScheduleBlock }>('/schedules', payload)).data.data,
    onSettled: settle,
  })

  const remove = useMutation({ mutationFn: async (id: number) => http.delete(`/schedules/${id}`), onSettled: settle })

  return { move, swap, create, remove }
}
