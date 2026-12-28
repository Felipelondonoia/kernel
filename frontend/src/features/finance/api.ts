import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { downloadPdf } from '@/features/documents/api'
import type { BankLineRow, BankStatementSummary, Concept, Configuration, Overview, PaymentRow, Portfolio, Schedule, Settings, Statement } from './types'

const get = async <T,>(url: string, params?: Record<string, unknown>) => (await http.get<{ data: T }>(url, { params })).data.data

export const useFinanceOverview = (periodId?: number) =>
  useQuery({ queryKey: ['finance', 'overview', periodId ?? null], queryFn: () => get<Overview>('/finance/overview', { academic_period_id: periodId }), placeholderData: keepPreviousData })

export const usePortfolio = (f: Record<string, unknown>) =>
  useQuery({ queryKey: ['finance', 'portfolio', f], queryFn: () => get<Portfolio>('/finance/portfolio', f), placeholderData: keepPreviousData })

export const usePayments = (f: Record<string, unknown>) =>
  useQuery({
    queryKey: ['finance', 'payments', f],
    queryFn: async () => (await http.get<{ data: PaymentRow[]; meta: { total: number; count: number; methods: Record<string, string> } }>('/finance/payments', { params: f })).data,
    placeholderData: keepPreviousData,
  })

export const useStudentSearch = (q: string) =>
  useQuery({ queryKey: ['finance', 'search', q], queryFn: () => get<{ id: number; name: string; code: string; group: string | null }[]>('/finance/students', { q }), enabled: q.trim().length >= 2 })

export const useAccount = (id: number) => useQuery({ queryKey: ['finance', 'account', id], queryFn: () => get<Statement>(`/finance/students/${id}`), enabled: id > 0 })

export const useFamilyAccounts = () => useQuery({ queryKey: ['finance', 'family'], queryFn: () => get<{ children: Statement[] }>('/finance/family') })

export const useConfiguration = (periodId?: number) =>
  useQuery({ queryKey: ['finance', 'configuration', periodId ?? null], queryFn: () => get<Configuration>('/finance/configuration', { academic_period_id: periodId }), placeholderData: keepPreviousData })

export const useStatements = () => useQuery({ queryKey: ['finance', 'statements'], queryFn: () => get<BankStatementSummary[]>('/finance/statements') })

export const useBankStatement = (id: number | null) =>
  useQuery({ queryKey: ['finance', 'statement', id], queryFn: () => get<{ id: number; file_name: string; created_at: string; lines: BankLineRow[] }>(`/finance/statements/${id}`), enabled: !!id })

/** Mutación que refresca todo lo de finanzas (y los avisos) al terminar. */
export function useFinanceAction<TIn, TOut = { message?: string }>(fn: (input: TIn) => Promise<TOut>) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => void qc.invalidateQueries({ queryKey: ['finance'] }) })
}

type Msg = { message: string }
const post = async <T = Msg,>(url: string, body?: unknown) => (await http.post<T>(url, body)).data
const put = async <T = Msg,>(url: string, body?: unknown) => (await http.put<T>(url, body)).data

export const financeApi = {
  pay: ({ studentId, ...d }: { studentId: number; paid_on: string; amount: number; method: string; bank_reference?: string | null; notes?: string | null; charge_ids?: number[] }) =>
    post<{ data: { id: number; number: string }; message: string }>(`/finance/students/${studentId}/payments`, d),
  voidPayment: ({ id, reason }: { id: number; reason: string }) => post(`/finance/payments/${id}/void`, { reason }),
  addCharge: ({ studentId, ...d }: { studentId: number; academic_period_id: number; fee_concept_id: number | null; description: string; amount: number; due_on: string }) =>
    post(`/finance/students/${studentId}/charges`, d),
  voidCharge: ({ id, reason }: { id: number; reason: string }) => post(`/finance/charges/${id}/void`, { reason }),
  addBenefit: ({ studentId, ...d }: { studentId: number; academic_period_id: number; fee_concept_id: number | null; kind: string; value: number; reason: string }) =>
    post(`/finance/students/${studentId}/benefits`, d),
  removeBenefit: (id: number) => http.delete<Msg>(`/finance/benefits/${id}`).then((r) => r.data),
  subscriptions: ({ studentId, ...d }: { studentId: number; academic_period_id: number; fee_concept_ids: number[] }) => put(`/finance/students/${studentId}/subscriptions`, d),
  createPlan: ({ studentId, ...d }: { studentId: number; charge_ids: number[]; installments: number; first_due_on: string; notes?: string | null }) =>
    post(`/finance/students/${studentId}/plans`, d),
  cancelPlan: ({ id, reason }: { id: number; reason: string }) => post(`/finance/plans/${id}/cancel`, { reason }),
  clearance: (studentId: number) => post<{ data: { id: number; number: string }; message: string }>(`/finance/students/${studentId}/clearance`),
  remind: (studentIds?: number[]) => post<{ data: { students: number }; message: string }>('/finance/reminders', { student_ids: studentIds }),
  importStatement: (file: File) => {
    const fd = new FormData()
    fd.append('file', file)
    return post<{ data: { id: number }; message: string }>('/finance/statements', fd)
  },
  matchLine: ({ id, studentId }: { id: number; studentId: number }) => post(`/finance/bank-lines/${id}/match`, { student_id: studentId }),
  ignoreLine: ({ id, ignore }: { id: number; ignore: boolean }) => post(`/finance/bank-lines/${id}/ignore`, { ignore }),
  matchSuggested: (statementId: number) => post<{ data: { matched: number }; message: string }>(`/finance/statements/${statementId}/match-suggested`),
  saveConcepts: (concepts: Concept[]) => put<{ data: Concept[]; message: string }>('/finance/concepts', { concepts }),
  saveSchedules: (d: { academic_period_id: number; schedules: Schedule[] }) => put<{ data: Schedule[]; message: string }>('/finance/schedules', d),
  generate: (periodId: number) => post<{ data: { students: number; created: number }; message: string }>('/finance/generate', { academic_period_id: periodId }),
  saveSettings: (s: Settings) => put<{ data: Settings; message: string }>('/finance/settings', s),
  lateFees: () => post<{ data: { updated: number }; message: string }>('/finance/late-fees'),
}

export const downloadReceipt = (id: number, number: string) => downloadPdf(`/finance/payments/${id}/receipt`, `recibo-${number}.pdf`)
export const downloadPortfolio = () => downloadPdf('/finance/portfolio/excel', `cartera-${new Date().toISOString().slice(0, 10)}.xlsx`)
export const downloadPayments = (from: string, to: string) => downloadPdf('/finance/payments/excel', `recaudo-${from}-${to}.xlsx`, { from, to })
export const downloadClearance = (docId: number, number: string) => downloadPdf(`/documents/${docId}/pdf`, `${number}.pdf`)
