import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { AssessmentInput } from '@/features/grades/api'
import type { CopySource, PlanContent, PlanDetail, PlanningOverview } from './types'

type Filters = { assessment_period_id?: number | null; status?: string; search?: string }

export function usePlanningOverview(filters: Filters) {
  return useQuery({
    queryKey: ['planning', 'overview', filters],
    queryFn: async () =>
      (await http.get<{ data: PlanningOverview }>('/planning', {
        params: { assessment_period_id: filters.assessment_period_id ?? undefined, status: filters.status || undefined, search: filters.search || undefined },
      })).data.data,
    placeholderData: keepPreviousData,
  })
}

const planKey = (offeringId: number, periodId: number) => ['planning', 'plan', offeringId, periodId] as const

export function usePlan(offeringId: number, periodId: number) {
  return useQuery({
    queryKey: planKey(offeringId, periodId),
    queryFn: async () => (await http.get<{ data: PlanDetail }>(`/planning/${offeringId}/${periodId}`)).data.data,
    enabled: offeringId > 0 && periodId > 0,
  })
}

export function useCopySources(offeringId: number, periodId: number, enabled: boolean) {
  return useQuery({
    queryKey: ['planning', 'sources', offeringId, periodId],
    queryFn: async () => (await http.get<{ data: CopySource[] }>(`/planning/${offeringId}/${periodId}/sources`)).data.data,
    enabled,
  })
}

/** Todas las acciones devuelven el detalle actualizado; se guarda en caché y se refresca el tablero. */
export function usePlanActions(offeringId: number, periodId: number) {
  const qc = useQueryClient()
  const onSuccess = (data: { data: PlanDetail }) => {
    qc.setQueryData(planKey(offeringId, periodId), data.data)
    void qc.invalidateQueries({ queryKey: ['planning', 'overview'] })
  }
  const create = useMutation({
    mutationFn: async (p: { copy_from_id?: number; with_activities?: boolean }) => (await http.post<{ data: PlanDetail }>(`/planning/${offeringId}/${periodId}`, p)).data,
    onSuccess: (d) => {
      onSuccess(d)
      void qc.invalidateQueries({ queryKey: ['grades'] })
    },
  })
  const save = useMutation({ mutationFn: async ({ id, ...p }: PlanContent & { id: number }) => (await http.put<{ data: PlanDetail }>(`/lesson-plans/${id}`, p)).data, onSuccess })
  const submit = useMutation({ mutationFn: async (id: number) => (await http.post<{ data: PlanDetail }>(`/lesson-plans/${id}/submit`)).data, onSuccess })
  const withdraw = useMutation({ mutationFn: async (id: number) => (await http.post<{ data: PlanDetail }>(`/lesson-plans/${id}/withdraw`)).data, onSuccess })
  const review = useMutation({
    mutationFn: async ({ id, approve, comment }: { id: number; approve: boolean; comment?: string }) =>
      (await http.post<{ data: PlanDetail }>(`/lesson-plans/${id}/review`, { approve, comment })).data,
    onSuccess,
  })
  return { create, save, submit, withdraw, review }
}

export type PlanActivityInput = AssessmentInput & { description: string | null; lesson_plan_unit_id: number | null }

/** Las actividades del plan son las de la planilla: se guardan en /assessments y se refrescan ambos módulos. */
export function usePlanActivityMutations(offeringId: number, periodId: number) {
  const qc = useQueryClient()
  const onSettled = () => {
    void qc.invalidateQueries({ queryKey: planKey(offeringId, periodId) })
    void qc.invalidateQueries({ queryKey: ['planning', 'overview'] })
    void qc.invalidateQueries({ queryKey: ['grades'] })
  }
  const create = useMutation({
    mutationFn: async (p: PlanActivityInput) => (await http.post('/assessments', { ...p, subject_offering_id: offeringId, assessment_period_id: periodId })).data.data,
    onSettled,
  })
  const update = useMutation({ mutationFn: async ({ id, ...p }: PlanActivityInput & { id: number }) => (await http.put(`/assessments/${id}`, p)).data.data, onSettled })
  const remove = useMutation({ mutationFn: async (id: number) => http.delete(`/assessments/${id}`), onSettled })
  return { create, update, remove }
}
