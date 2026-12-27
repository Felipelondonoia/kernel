import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { downloadPdf } from '@/features/documents/api'
import type { Category, Detected, DiagnosisInput, PiarDetail, PiarList } from './types'

export const usePiars = (f: { search?: string; status?: string }) =>
  useQuery({ queryKey: ['inclusion', 'list', f], queryFn: async () => (await http.get<{ data: PiarList }>('/inclusion/piars', { params: f })).data.data, placeholderData: keepPreviousData })

export const usePiar = (studentId: number) =>
  useQuery({ queryKey: ['inclusion', 'student', studentId], queryFn: async () => (await http.get<{ data: PiarDetail }>(`/inclusion/students/${studentId}`)).data.data, enabled: studentId > 0 })

/** Vista previa de lo que la plataforma reconoce en el diagnóstico. */
export const useAnalyze = (text: string) =>
  useQuery({
    queryKey: ['inclusion', 'analyze', text],
    queryFn: async () => (await http.post<{ data: { detected: Detected[]; categories: Category[] } }>('/inclusion/analyze', { diagnosis: text })).data.data,
    enabled: text.trim().length >= 4,
    placeholderData: keepPreviousData,
    staleTime: 60_000,
  })

function useSetDetail(studentId: number) {
  const qc = useQueryClient()
  return (d: PiarDetail) => {
    qc.setQueryData(['inclusion', 'student', studentId], d)
    void qc.invalidateQueries({ queryKey: ['inclusion', 'list'] })
    void qc.invalidateQueries({ queryKey: ['notifications'] })
  }
}

export function useGeneratePiar(studentId: number) {
  const set = useSetDetail(studentId)
  return useMutation({ mutationFn: async (d: DiagnosisInput) => (await http.post<{ data: PiarDetail }>(`/inclusion/students/${studentId}`, d)).data.data, onSuccess: set })
}

export function useReviewPiar(studentId: number) {
  const set = useSetDetail(studentId)
  return useMutation({
    mutationFn: async ({ id, decision, comment }: { id: number; decision: 'approve' | 'return'; comment?: string }) =>
      (await http.post<{ data: PiarDetail }>(`/inclusion/piars/${id}/review`, { decision, comment })).data.data,
    onSuccess: set,
  })
}

export function useAcknowledgePiar(studentId: number) {
  const set = useSetDetail(studentId)
  return useMutation({ mutationFn: async (id: number) => (await http.post<{ data: PiarDetail }>(`/inclusion/piars/${id}/acknowledge`)).data.data, onSuccess: set })
}

export const downloadPiar = (studentId: number, name: string) => downloadPdf(`/inclusion/students/${studentId}/pdf`, `PIAR ${name}.pdf`)
