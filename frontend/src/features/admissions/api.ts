import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { downloadPdf } from '@/features/documents/api'
import type { ApplicantDetail, ApplicantList, EnrollResult, FamilyRenewals, Overview, PreregistrationInput, PublicOptions, RenewalList, RenewalRow, Requirement, Tracking } from './types'

const get = async <T,>(url: string, params?: Record<string, unknown>) => (await http.get<{ data: T }>(url, { params })).data.data

// ── Público ──
export const usePublicOptions = (inst: string) => useQuery({ queryKey: ['public', 'admissions', inst], queryFn: () => get<PublicOptions>(`/public/admissions/${inst}`), retry: false })

export const submitPreregistration = async (inst: string, data: PreregistrationInput) =>
  (await http.post<{ data: { code: string; token: string } }>(`/public/admissions/${inst}`, data)).data.data

export const useTracking = (inst: string, code: string, token: string) =>
  useQuery({ queryKey: ['public', 'admissions', inst, code, token], queryFn: () => get<Tracking>(`/public/admissions/${inst}/${code}`, { token }), enabled: !!code && !!token, retry: false })

export function usePublicUpload(inst: string, code: string, token: string) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ requirementId, file }: { requirementId: number; file: File }) => {
      const fd = new FormData()
      fd.append('token', token)
      fd.append('requirement_id', String(requirementId))
      fd.append('file', file)
      return (await http.post<{ data: Tracking }>(`/public/admissions/${inst}/${code}/documents`, fd)).data.data
    },
    onSuccess: (d) => qc.setQueryData(['public', 'admissions', inst, code, token], d),
  })
}

// ── Personal ──
export const useAdmissionsOverview = () => useQuery({ queryKey: ['admissions', 'overview'], queryFn: () => get<Overview>('/admissions/overview') })

export const useRenewals = (f: Record<string, unknown>) =>
  useQuery({ queryKey: ['admissions', 'renewals', f], queryFn: () => get<RenewalList>('/admissions/renewals', f), placeholderData: keepPreviousData })

export const useApplicants = (f: Record<string, unknown>) =>
  useQuery({ queryKey: ['admissions', 'applicants', f], queryFn: () => get<ApplicantList>('/admissions/applicants', f), placeholderData: keepPreviousData })

export const useApplicant = (id: number) => useQuery({ queryKey: ['admissions', 'applicant', id], queryFn: () => get<ApplicantDetail>(`/admissions/applicants/${id}`), enabled: id > 0 })

function useInvalidate() {
  const qc = useQueryClient()
  return () => qc.invalidateQueries({ queryKey: ['admissions'] })
}

export function useAdmissionAction<TIn, TOut = unknown>(fn: (input: TIn) => Promise<TOut>) {
  const invalidate = useInvalidate()
  return useMutation({ mutationFn: fn, onSuccess: () => void invalidate() })
}

export const api = {
  prepareYear: async (withTeachers: boolean) => (await http.post<{ data: Record<string, number> }>('/admissions/prepare-year', { with_teachers: withTeachers })).data.data,
  saveSettings: async (d: { open: boolean; message: string | null }) => (await http.put('/admissions/settings', d)).data,
  saveRequirements: async (items: Omit<Requirement, 'id' | 'required'>[] | unknown[]) => (await http.put<{ data: Requirement[] }>('/admissions/requirements', { items })).data.data,
  generateRenewals: async () => (await http.post<{ data: { created: number; updated: number } }>('/admissions/renewals/generate')).data.data,
  updateRenewal: async ({ id, ...d }: { id: number; promotion?: string; status?: string; reason?: string }) => (await http.patch<{ data: RenewalRow }>(`/admissions/renewals/${id}`, d)).data.data,
  enrollRenewals: async (d: { renewal_ids: number[]; group_id?: number }) =>
    (await http.post<{ data: { enrolled: { renewal_id: number; student: string; group: string; enrollment_id: number }[]; errors: { renewal_id: number; student: string; message: string }[] } }>('/admissions/renewals/enroll', d)).data.data,
  reviewDocument: async ({ applicantId, documentId, status, comment }: { applicantId: number; documentId: number; status: 'approved' | 'rejected'; comment?: string }) =>
    (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${applicantId}/documents/${documentId}/review`, { status, comment })).data.data,
  interview: async ({ id, ...d }: { id: number; interview_at?: string; place?: string; notes?: string }) => (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/interview`, d)).data.data,
  decide: async ({ id, ...d }: { id: number; decision: 'admitted' | 'waitlisted' | 'rejected'; note?: string }) => (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/decision`, d)).data.data,
  withdraw: async ({ id, reason }: { id: number; reason?: string }) => (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/withdraw`, { reason })).data.data,
  enroll: async ({ id, groupId }: { id: number; groupId: number }) => (await http.post<{ data: EnrollResult }>(`/admissions/applicants/${id}/enroll`, { group_id: groupId })).data.data,
  staffUpload: async ({ id, requirementId, file }: { id: number; requirementId: number; file: File }) => {
    const fd = new FormData()
    fd.append('requirement_id', String(requirementId))
    fd.append('file', file)
    return (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/documents`, fd)).data.data
  },
}

export async function downloadApplicantDocument(applicantId: number, documentId: number, fileName: string) {
  const res = await http.get(`/admissions/applicants/${applicantId}/documents/${documentId}`, { responseType: 'blob' })
  const href = URL.createObjectURL(res.data as Blob)
  const a = document.createElement('a')
  a.href = href
  a.download = fileName
  document.body.appendChild(a)
  a.click()
  a.remove()
  URL.revokeObjectURL(href)
}

export const downloadSheet = (enrollmentId: number, name: string) => downloadPdf(`/admissions/enrollments/${enrollmentId}/sheet`, `Hoja de matrícula ${name}.pdf`)

// ── Familia ──
export const useFamilyRenewals = () => useQuery({ queryKey: ['admissions', 'family'], queryFn: () => get<FamilyRenewals>('/admissions/family') })

export function useAnswerRenewal() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, ...d }: { id: number; continue: boolean; reason?: string; address?: string; health_insurer?: string; guardian_mobile?: string; guardian_email?: string }) =>
      (await http.post<{ data: FamilyRenewals }>(`/admissions/renewals/${id}/answer`, d)).data.data,
    onSuccess: (d) => qc.setQueryData(['admissions', 'family'], d),
  })
}
