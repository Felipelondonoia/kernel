import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { AvailabilityBlock, Classroom, ScheduleBlock, ScheduleConflict, ScheduleResponse, ScheduleView } from '@/types/api'

export function useSchedule(view: ScheduleView | undefined, id: number | undefined, periodId?: number) {
  return useQuery({
    queryKey: ['schedules', view, id, periodId],
    queryFn: async () => (await http.get<ScheduleResponse>('/schedules', { params: { view, id, academic_period_id: periodId } })).data,
    enabled: !!view && !!id,
    placeholderData: keepPreviousData,
  })
}

function useInvalidateSchedules() {
  const qc = useQueryClient()
  return () => {
    for (const key of ['schedules', 'groups', 'classrooms', 'teachers', 'availability', 'candidates', 'dashboard']) qc.invalidateQueries({ queryKey: [key] })
  }
}

export type SchedulePayload = {
  subject_offering_id?: number
  weekday: number
  start_time: string
  end_time: string
  classroom_id: number | null
  override?: boolean
  override_reason?: string | null
}

export function useSaveSchedule() {
  const invalidate = useInvalidateSchedules()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: SchedulePayload }) =>
      (id ? await http.put<{ data: ScheduleBlock }>(`/schedules/${id}`, payload) : await http.post<{ data: ScheduleBlock }>('/schedules', payload)).data.data,
    onSuccess: invalidate,
  })
}

export function useCancelSchedule() {
  const invalidate = useInvalidateSchedules()
  return useMutation({ mutationFn: async (id: number) => http.delete(`/schedules/${id}`), onSuccess: invalidate })
}

/** Verificación en vivo (sin guardar) de una franja. */
export function useScheduleCheck(payload: (SchedulePayload & { schedule_id?: number }) | null) {
  return useQuery({
    queryKey: ['schedule-check', payload],
    queryFn: async () => (await http.post<{ data: { conflicts: ScheduleConflict[]; can_override: boolean } }>('/schedules/check', payload)).data.data,
    enabled: !!payload,
    staleTime: 0,
    retry: false,
  })
}

export function useClassrooms(params: { campus_id?: number; only_active?: boolean } = {}) {
  return useQuery({
    queryKey: ['classrooms', params],
    queryFn: async () =>
      (await http.get<{ data: Classroom[]; meta: { types: { value: string; label: string }[] } }>('/classrooms', { params: { ...params, only_active: params.only_active ? 1 : undefined } })).data,
    staleTime: 60_000,
  })
}

export type ClassroomPayload = { campus_id: number; code: string; name: string; classroom_type: string; capacity: number }

export function useSaveClassroom() {
  const invalidate = useInvalidateSchedules()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: ClassroomPayload }) =>
      (id ? await http.put<{ data: Classroom }>(`/classrooms/${id}`, payload) : await http.post<{ data: Classroom }>('/classrooms', payload)).data.data,
    onSuccess: invalidate,
  })
}

export function useClassroomStatus() {
  const invalidate = useInvalidateSchedules()
  return useMutation({
    mutationFn: async ({ id, is_active }: { id: number; is_active: boolean }) => (await http.patch<{ data: Classroom }>(`/classrooms/${id}/status`, { is_active })).data.data,
    onSuccess: invalidate,
  })
}

export function useAvailability(teacherId: number) {
  return useQuery({
    queryKey: ['availability', teacherId],
    queryFn: async () => (await http.get<{ data: { blocks: AvailabilityBlock[]; outside_availability: { schedule_id: number; label: string }[] } }>(`/teachers/${teacherId}/availability`)).data.data,
  })
}

export function useSaveAvailability(teacherId: number) {
  const invalidate = useInvalidateSchedules()
  return useMutation({
    mutationFn: async (blocks: AvailabilityBlock[]) =>
      (await http.put<{ data: { blocks: AvailabilityBlock[]; outside_availability: { schedule_id: number; label: string }[] } }>(`/teachers/${teacherId}/availability`, { blocks })).data.data,
    onSuccess: invalidate,
  })
}
