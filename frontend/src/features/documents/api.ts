import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import axios from 'axios'
import { ApiError, http } from '@/lib/api'
import type { DocumentOptions, IssuedDocument, ReportCardStatus, Verification } from './types'

export function useDocumentOptions(academicPeriodId?: number) {
  return useQuery({
    queryKey: ['documents', 'options', academicPeriodId ?? 'current'],
    queryFn: async () => (await http.get<{ data: DocumentOptions }>('/documents/options', { params: academicPeriodId ? { academic_period_id: academicPeriodId } : {} })).data.data,
    placeholderData: keepPreviousData,
  })
}

export function useReportCards(groupId?: number, periodId?: number) {
  return useQuery({
    queryKey: ['documents', 'report-cards', groupId, periodId],
    queryFn: async () => (await http.get<{ data: ReportCardStatus }>('/documents/report-cards', { params: { group_id: groupId, assessment_period_id: periodId } })).data.data,
    enabled: !!groupId && !!periodId,
    placeholderData: keepPreviousData,
  })
}

export function useSaveComment() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { enrollment_id: number; assessment_period_id: number; comment: string | null }) =>
      (await http.put<{ data: { comment: string | null; updated_at: string | null }; message: string }>('/documents/report-cards/comments', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['documents', 'report-cards'] }),
  })
}

export function useIssueReportCards() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { group_id: number; assessment_period_id: number; student_ids?: number[] }) =>
      (await http.post<{ data: { batch_id: string; count: number; numbers: string[] }; message: string }>('/documents/report-cards', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['documents'] }),
  })
}

export interface RegistryFilters {
  page?: number
  type?: string
  status?: string
  search?: string
}

export function useDocuments(f: RegistryFilters, enabled = true) {
  return useQuery({
    queryKey: ['documents', 'registry', f],
    queryFn: async () => {
      const params = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== undefined && v !== ''))
      return (await http.get<{ data: IssuedDocument[]; meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null } }>('/documents', { params })).data
    },
    enabled,
    placeholderData: keepPreviousData,
  })
}

export function useIssueCertificate() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { student_id: number; type: string; academic_period_id?: number; purpose?: string | null }) =>
      (await http.post<{ data: IssuedDocument; message: string }>('/documents/certificates', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['documents'] }),
  })
}

export function useRevokeDocument() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, reason }: { id: number; reason: string }) => (await http.post<{ data: IssuedDocument; message: string }>(`/documents/${id}/revoke`, { reason })).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['documents'] }),
  })
}

export function useStudentDocuments(studentId: number) {
  return useQuery({
    queryKey: ['documents', 'student', studentId],
    queryFn: async () => (await http.get<{ data: IssuedDocument[] }>(`/students/${studentId}/documents`)).data.data,
  })
}

/** Verificación pública: sin sesión ni cookies. */
export function useVerification(code: string) {
  return useQuery({
    queryKey: ['public', 'verify', code],
    queryFn: async () => {
      const res = await axios.get<{ data: Verification }>(`${http.defaults.baseURL}/public/documents/${encodeURIComponent(code)}`, { validateStatus: (s) => s === 200 || s === 404 })
      return res.status === 404 ? null : res.data.data
    },
    enabled: code.replace(/[^A-Za-z0-9]/g, '').length === 12,
    retry: false,
  })
}

/** Descarga un PDF de la API. Si la API responde con error, lo convierte en ApiError legible. */
export async function fetchPdf(url: string, params?: Record<string, unknown>): Promise<Blob> {
  try {
    return (await http.get<Blob>(url, { params, responseType: 'blob' })).data
  } catch (err) {
    if (err instanceof ApiError && (err.body as unknown) instanceof Blob) {
      const text = await (err.body as unknown as Blob).text()
      let body: Record<string, unknown> = {}
      try {
        body = JSON.parse(text)
      } catch {
        body = { message: 'No fue posible generar el PDF.' }
      }
      throw new ApiError(err.status, body)
    }
    throw err
  }
}

export async function downloadPdf(url: string, filename: string, params?: Record<string, unknown>) {
  const blob = await fetchPdf(url, params)
  const href = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = href
  a.download = filename
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 60_000)
}

/** Abre el PDF en una pestaña nueva (la pestaña se abre antes de la descarga para que el navegador no la bloquee). */
export async function viewPdf(url: string, params?: Record<string, unknown>) {
  const win = window.open('', '_blank')
  try {
    const blob = await fetchPdf(url, params)
    const href = URL.createObjectURL(blob)
    if (win) win.location.href = href
    else window.location.assign(href)
  } catch (err) {
    win?.close()
    throw err
  }
}
