import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { Category, ClosingIssue, GradeChangeRequest, Gradebook, GradebookOfferings, GradebookSummary, GradingConfig } from './types'

const invalidateGrades = (qc: ReturnType<typeof useQueryClient>) => qc.invalidateQueries({ queryKey: ['grades'] })

export function useGradingConfig() {
  return useQuery({ queryKey: ['grades', 'config'], queryFn: async () => (await http.get<{ data: GradingConfig }>('/grading/config')).data.data })
}

export function useGradebookOfferings() {
  return useQuery({ queryKey: ['grades', 'offerings'], queryFn: async () => (await http.get<{ data: GradebookOfferings }>('/gradebook/offerings')).data.data })
}

export const gradebookKey = (offeringId: number, periodId?: number) => ['grades', 'gradebook', offeringId, periodId ?? 'current'] as const

export function useGradebook(offeringId: number, periodId?: number) {
  return useQuery({
    queryKey: gradebookKey(offeringId, periodId),
    queryFn: async () =>
      (await http.get<{ data: Gradebook }>(`/gradebook/offerings/${offeringId}`, { params: periodId ? { assessment_period_id: periodId } : {} })).data.data,
    placeholderData: keepPreviousData,
  })
}

export function useGradebookSummary(offeringId: number, enabled = true) {
  return useQuery({
    queryKey: ['grades', 'summary', offeringId],
    queryFn: async () => (await http.get<{ data: GradebookSummary }>(`/gradebook/offerings/${offeringId}/summary`)).data.data,
    enabled,
  })
}

export interface GradeInput {
  assessment_id: number
  student_subject_enrollment_id: number
  score: number | null
  comment?: string | null
}

export function useSaveGrades(offeringId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (payload: { assessment_period_id: number; grades: GradeInput[] }) =>
      (await http.put<{ data: Gradebook }>(`/gradebook/offerings/${offeringId}/grades`, payload)).data.data,
    onSuccess: (data) => {
      qc.setQueryData(gradebookKey(offeringId, data.assessment_period.id), data)
      invalidateGrades(qc)
    },
  })
}

export interface AssessmentInput {
  title: string
  category: Category | null
  weight: number
  due_date: string | null
  description?: string | null
  accepts_submissions?: boolean
}

export function useAssessmentMutations() {
  const qc = useQueryClient()
  const onSettled = () => invalidateGrades(qc)
  const create = useMutation({
    mutationFn: async (p: AssessmentInput & { subject_offering_id: number; assessment_period_id: number }) => (await http.post('/assessments', p)).data.data,
    onSettled,
  })
  const update = useMutation({ mutationFn: async ({ id, ...p }: AssessmentInput & { id: number }) => (await http.put(`/assessments/${id}`, p)).data.data, onSettled })
  const remove = useMutation({ mutationFn: async (id: number) => http.delete(`/assessments/${id}`), onSettled })
  return { create, update, remove }
}

export function useConfigurePeriods() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (p: { academic_period_id: number; periods: { id?: number; name: string; weight: number; starts_on: string; ends_on: string }[] }) =>
      (await http.put<{ data: GradingConfig }>('/grading/assessment-periods', p)).data.data,
    onSuccess: (data) => {
      qc.setQueryData(['grades', 'config'], data)
      invalidateGrades(qc)
    },
  })
}

export function useClosingIssues(periodId: number | null) {
  return useQuery({
    queryKey: ['grades', 'issues', periodId],
    queryFn: async () => (await http.get<{ data: { issues: ClosingIssue[] } }>(`/grading/assessment-periods/${periodId}/issues`)).data.data.issues,
    enabled: periodId !== null,
  })
}

export function useClosePeriod() {
  const qc = useQueryClient()
  return useMutation({ mutationFn: async (id: number) => (await http.post(`/grading/assessment-periods/${id}/close`)).data.data, onSettled: () => invalidateGrades(qc) })
}

export function useChangeRequests(status: 'pending' | 'all') {
  return useQuery({
    queryKey: ['grades', 'change-requests', status],
    queryFn: async () => (await http.get<{ data: GradeChangeRequest[] }>('/grade-change-requests', { params: { status } })).data.data,
  })
}

export function useChangeRequestMutations() {
  const qc = useQueryClient()
  const onSettled = () => {
    invalidateGrades(qc)
    qc.invalidateQueries({ queryKey: ['dashboard'] })
  }
  const create = useMutation({
    mutationFn: async (p: { assessment_id: number; student_subject_enrollment_id: number; requested_score: number; reason: string }) =>
      (await http.post('/grade-change-requests', p)).data.data,
    onSettled,
  })
  const review = useMutation({
    mutationFn: async ({ id, approve, notes }: { id: number; approve: boolean; notes?: string }) =>
      (await http.post(`/grade-change-requests/${id}/${approve ? 'approve' : 'reject'}`, { notes: notes || null })).data.data,
    onSettled,
  })
  return { create, review }
}
