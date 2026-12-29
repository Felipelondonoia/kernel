import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { downloadPdf } from '@/features/documents/api'
import type { ApplicantDetail, ApplicantList, EnrollResult, FamilyRenewals, Invitation, InviteResult, Overview, PreregistrationInput, PublicOptions, RenewalList, RenewalRow, Requirement, TestQuestion, Tracking } from './types'

const get = async <T,>(url: string, params?: Record<string, unknown>) => (await http.get<{ data: T }>(url, { params })).data.data

// ── Público ──
export const usePublicOptions = (inst: string, invitation?: string) =>
  useQuery({ queryKey: ['public', 'admissions', inst, invitation ?? ''], queryFn: () => get<PublicOptions>(`/public/admissions/${inst}`, invitation ? { invitacion: invitation } : undefined), retry: false })

export const submitPreregistration = async (inst: string, data: PreregistrationInput) =>
  (await http.post<{ data: { code: string; token: string; mail_sent: boolean } }>(`/public/admissions/${inst}`, data)).data.data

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

export function usePublicPayment(inst: string, code: string, token: string) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ file, amount, paidOn, reference }: { file: File; amount: number; paidOn: string; reference?: string }) => {
      const fd = new FormData()
      fd.append('token', token)
      fd.append('amount', String(amount))
      fd.append('paid_on', paidOn)
      if (reference) fd.append('reference', reference)
      fd.append('file', file)
      return (await http.post<{ data: Tracking }>(`/public/admissions/${inst}/${code}/payments`, fd)).data.data
    },
    onSuccess: (d) => qc.setQueryData(['public', 'admissions', inst, code, token], d),
  })
}

// ── Personal ──
export const useInvitations = (enabled = true) => useQuery({ queryKey: ['admissions', 'invitations'], queryFn: () => get<Invitation[]>('/admissions/invitations'), enabled })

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
  saveSettings: async (d: { open: boolean; message: string | null; access?: 'invitation' | 'open'; payment_instructions?: string | null }) => (await http.put('/admissions/settings', d)).data,
  saveInterviewTest: async (questions: Omit<TestQuestion, 'key'>[] | TestQuestion[]) => (await http.put<{ data: TestQuestion[] }>('/admissions/interview-test', { questions })).data.data,
  invite: async (d: { guardian_name: string; email: string; academic_level_id?: number }) => (await http.post<{ data: InviteResult }>('/admissions/invitations', d)).data.data,
  resendInvitation: async (id: number) => (await http.post<{ data: InviteResult }>(`/admissions/invitations/${id}/resend`)).data.data,
  appointments: async ({ id, ...d }: { id: number; interview_at?: string; interview_place?: string; interviewer_id?: number; coord_at?: string; coord_place?: string; coordinator_id?: number }) =>
    (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/appointments`, d)).data.data,
  interviewTest: async ({ id, ...d }: { id: number; answers: Record<string, string | number | null>; concept: string; recommendations?: string; notes?: string }) =>
    (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/interview`, d)).data.data,
  validate: async ({ id, ...d }: { id: number; result: string; notes?: string; commitments: string[]; accepted: boolean }) =>
    (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/validation`, d)).data.data,
  reviewPayment: async ({ id, paymentId, status, comment }: { id: number; paymentId: number; status: 'verified' | 'rejected'; comment?: string }) =>
    (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/payments/${paymentId}/review`, { status, comment })).data.data,
  staffPayment: async ({ id, file, amount, paidOn, reference }: { id: number; file: File; amount: number; paidOn: string; reference?: string }) => {
    const fd = new FormData()
    fd.append('amount', String(amount))
    fd.append('paid_on', paidOn)
    if (reference) fd.append('reference', reference)
    fd.append('file', file)
    return (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/payments`, fd)).data.data
  },
  saveRequirements: async (items: Omit<Requirement, 'id' | 'required'>[] | unknown[]) => (await http.put<{ data: Requirement[] }>('/admissions/requirements', { items })).data.data,
  generateRenewals: async () => (await http.post<{ data: { created: number; updated: number } }>('/admissions/renewals/generate')).data.data,
  updateRenewal: async ({ id, ...d }: { id: number; promotion?: string; status?: string; reason?: string }) => (await http.patch<{ data: RenewalRow }>(`/admissions/renewals/${id}`, d)).data.data,
  enrollRenewals: async (d: { renewal_ids: number[]; group_id?: number }) =>
    (await http.post<{ data: { enrolled: { renewal_id: number; student: string; group: string; enrollment_id: number }[]; errors: { renewal_id: number; student: string; message: string }[] } }>('/admissions/renewals/enroll', d)).data.data,
  reviewDocument: async ({ applicantId, documentId, status, comment }: { applicantId: number; documentId: number; status: 'approved' | 'rejected'; comment?: string }) =>
    (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${applicantId}/documents/${documentId}/review`, { status, comment })).data.data,
  decide: async ({ id, ...d }: { id: number; decision: 'in_process' | 'admitted' | 'waitlisted' | 'rejected'; note?: string }) => (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/decision`, d)).data.data,
  withdraw: async ({ id, reason }: { id: number; reason?: string }) => (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/withdraw`, { reason })).data.data,
  enroll: async ({ id, groupId }: { id: number; groupId: number }) => (await http.post<{ data: EnrollResult }>(`/admissions/applicants/${id}/enroll`, { group_id: groupId })).data.data,
  staffUpload: async ({ id, requirementId, file }: { id: number; requirementId: number; file: File }) => {
    const fd = new FormData()
    fd.append('requirement_id', String(requirementId))
    fd.append('file', file)
    return (await http.post<{ data: ApplicantDetail }>(`/admissions/applicants/${id}/documents`, fd)).data.data
  },
}

export const downloadApplicantDocument = (applicantId: number, documentId: number, fileName: string) =>
  downloadFile(`/admissions/applicants/${applicantId}/documents/${documentId}`, fileName)

export const downloadApplicantPayment = (applicantId: number, paymentId: number, fileName: string) =>
  downloadFile(`/admissions/applicants/${applicantId}/payments/${paymentId}`, fileName)

async function downloadFile(url: string, fileName: string) {
  const res = await http.get(url, { responseType: 'blob' })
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
