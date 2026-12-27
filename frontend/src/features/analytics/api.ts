import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { downloadPdf } from '@/features/documents/api'
import type { AlertsResponse, AnalyticsOptions, Commission, Dane, Filters, Followup, Overview, Rules, RulesResponse, StudentAlertCard } from './types'

const get = async <T,>(url: string, params?: Record<string, unknown>) => (await http.get<{ data: T }>(url, { params })).data.data

export const useAnalyticsOptions = (academicPeriodId?: number) =>
  useQuery({ queryKey: ['analytics', 'options', academicPeriodId ?? null], queryFn: () => get<AnalyticsOptions>('/analytics/options', { academic_period_id: academicPeriodId }), placeholderData: keepPreviousData })

export const useOverview = (f: Filters, enabled = true) =>
  useQuery({ queryKey: ['analytics', 'overview', f], queryFn: () => get<Overview>('/analytics/overview', f), placeholderData: keepPreviousData, enabled })

export const useAlerts = (f: Filters & { risk?: string; search?: string }, enabled = true) =>
  useQuery({ queryKey: ['analytics', 'alerts', f], queryFn: () => get<AlertsResponse>('/analytics/alerts', f), placeholderData: keepPreviousData, enabled })

export const useStudentAlert = (studentId: number, corteId?: number, enabled = true) =>
  useQuery({ queryKey: ['analytics', 'student', studentId, corteId ?? null], queryFn: () => get<StudentAlertCard>(`/analytics/students/${studentId}`, { assessment_period_id: corteId }), enabled: enabled && studentId > 0 })

export const useCommission = (p: { group_id?: number; assessment_period_id: string; academic_period_id?: number }) =>
  useQuery({ queryKey: ['analytics', 'commission', p], queryFn: () => get<Commission>('/analytics/commission', p), enabled: !!p.group_id, placeholderData: keepPreviousData })

export const useDane = (academicPeriodId?: number, enabled = true) =>
  useQuery({ queryKey: ['analytics', 'dane', academicPeriodId ?? null], queryFn: () => get<Dane>('/analytics/dane', { academic_period_id: academicPeriodId }), enabled })

export const useRules = (enabled = true) => useQuery({ queryKey: ['analytics', 'rules'], queryFn: () => get<RulesResponse>('/analytics/rules'), enabled })

export function useSaveRules() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (r: Rules) => (await http.put<{ data: RulesResponse }>('/analytics/rules', r)).data.data,
    onSuccess: (d) => {
      qc.setQueryData(['analytics', 'rules'], d)
      void qc.invalidateQueries({ queryKey: ['analytics'] })
    },
  })
}

export function useAddFollowup(studentId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (p: { action: string; notes: string; due_on?: string; assessment_period_id?: number }) =>
      (await http.post<{ data: Followup }>(`/analytics/students/${studentId}/followups`, p)).data.data,
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['analytics'] })
      void qc.invalidateQueries({ queryKey: ['students', studentId] })
    },
  })
}

export const downloadCommission = (p: { group_id: number; assessment_period_id: string; academic_period_id?: number; format: 'xlsx' | 'pdf' }, filename: string) =>
  downloadPdf('/analytics/commission/export', filename, p)

export const downloadDane = (academicPeriodId: number | undefined, filename: string) => downloadPdf('/analytics/dane/export', filename, { academic_period_id: academicPeriodId })
