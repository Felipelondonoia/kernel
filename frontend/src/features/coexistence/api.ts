import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { CaseDetail, CaseListMeta, CaseSummary, CoexistenceOptions, Referral } from './types'

export interface CaseFilters {
  page?: number
  status?: string
  situation_type?: string
  search?: string
  mine?: boolean
  overdue?: boolean
}

export function useCases(f: CaseFilters) {
  return useQuery({
    queryKey: ['coexistence', 'cases', f],
    queryFn: async () => {
      const params = Object.fromEntries(Object.entries({ ...f, mine: f.mine ? 1 : undefined, overdue: f.overdue ? 1 : undefined }).filter(([, v]) => v !== undefined && v !== ''))
      return (await http.get<{ data: CaseSummary[]; meta: CaseListMeta }>('/coexistence/cases', { params })).data
    },
    placeholderData: keepPreviousData,
  })
}

export function useCoexistenceOptions() {
  return useQuery({ queryKey: ['coexistence', 'options'], queryFn: async () => (await http.get<{ data: CoexistenceOptions }>('/coexistence/options')).data.data, staleTime: 300_000 })
}

export const caseKey = (id: number) => ['coexistence', 'case', id] as const

export function useCase(id: number) {
  return useQuery({ queryKey: caseKey(id), queryFn: async () => (await http.get<{ data: CaseDetail }>(`/coexistence/cases/${id}`)).data.data })
}

export function useOpenCase() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: Record<string, unknown>) => (await http.post<{ data: CaseDetail; message: string }>('/coexistence/cases', body)).data,
    onSuccess: (r) => {
      qc.setQueryData(caseKey(r.data.id), r.data)
      qc.invalidateQueries({ queryKey: ['coexistence', 'cases'] })
      qc.invalidateQueries({ queryKey: ['classes'] })
    },
  })
}

/** Acciones sobre un caso: todas devuelven el caso actualizado. */
export function useCaseAction(caseId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ method, url, body }: { method: 'post' | 'patch'; url: string; body: Record<string, unknown> }) =>
      (await http.request<{ data: CaseDetail; message: string }>({ method, url, data: body })).data,
    onSuccess: (r) => {
      if (r.data && 'steps' in r.data) qc.setQueryData(caseKey(caseId), r.data)
      else qc.invalidateQueries({ queryKey: caseKey(caseId) })
      qc.invalidateQueries({ queryKey: ['coexistence', 'cases'] })
      qc.invalidateQueries({ queryKey: ['coexistence', 'referrals'] })
    },
  })
}

export function useReferralInbox(open: boolean) {
  return useQuery({
    queryKey: ['coexistence', 'referrals', open],
    queryFn: async () => (await http.get<{ data: Referral[] }>('/coexistence/referrals', { params: open ? { status: 'open' } : {} })).data.data,
    placeholderData: keepPreviousData,
  })
}

export function useRespondReferral() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, ...body }: { id: number; status: string; response?: string | null }) => (await http.patch<{ data: Referral; message: string }>(`/coexistence/referrals/${id}`, body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['coexistence'] }),
  })
}

export function useStudentCases(studentId: number) {
  return useQuery({ queryKey: ['coexistence', 'student', studentId], queryFn: async () => (await http.get<{ data: CaseSummary[] }>(`/students/${studentId}/coexistence`)).data.data })
}

export function useStudentSearch(term: string) {
  return useQuery({
    queryKey: ['coexistence', 'student-search', term],
    queryFn: async () =>
      (await http.get<{ data: { id: number; full_name: string; student_code: string; enrollment: { group: { code: string } | null } | null }[] }>('/students', { params: { search: term, per_page: 8 } })).data.data,
    enabled: term.trim().length >= 2,
    placeholderData: keepPreviousData,
  })
}
