import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type {
  ActivityHeader, Attempt, HomologationRow, InboxActivity, QuizOverview, QuizQuestion, QuizSettings, RecoveriesOverview, Rubric, RubricInput, RubricLevel, RubricSheet,
  StudentActivities, StudentActivityDetail, StudentHomologations, SubmissionInfo, SubmissionsInbox,
} from './types'

const get = async <T,>(url: string, params?: Record<string, unknown>) => (await http.get<{ data: T }>(url, { params })).data.data

// ── Docente: actividad ────────────────────────────────────────────────

export const useActivity = (id: number) => useQuery({ queryKey: ['evaluation', 'activity', id], queryFn: () => get<ActivityHeader>(`/evaluation/assessments/${id}`), enabled: id > 0 })
export const useRubricSheet = (id: number, enabled = true) =>
  useQuery({ queryKey: ['evaluation', 'rubric', id], queryFn: () => get<RubricSheet>(`/evaluation/assessments/${id}/rubric`), enabled: id > 0 && enabled })
export const useSubmissions = (id: number, enabled = true) =>
  useQuery({ queryKey: ['evaluation', 'submissions', id], queryFn: () => get<SubmissionsInbox>(`/evaluation/assessments/${id}/submissions`), enabled: id > 0 && enabled })
export const useQuizOverview = (id: number, enabled = true) =>
  useQuery({ queryKey: ['evaluation', 'quiz', id], queryFn: () => get<QuizOverview>(`/evaluation/assessments/${id}/quiz`), enabled: id > 0 && enabled })
export const useAttempt = (id: number | null) =>
  useQuery({ queryKey: ['evaluation', 'attempt', id], queryFn: () => get<Attempt & { student: string }>(`/evaluation/quiz-attempts/${id}`), enabled: !!id })

/** Toda acción de evaluación cambia notas: se refrescan la actividad, la planilla y la bandeja. */
function useRefresh(id: number) {
  const qc = useQueryClient()
  return () => {
    void qc.invalidateQueries({ queryKey: ['evaluation'] })
    void qc.invalidateQueries({ queryKey: ['grades'] })
    void qc.invalidateQueries({ queryKey: ['planning'] })
    void id
  }
}

export function useRubricActions(id: number) {
  const qc = useQueryClient()
  const refresh = useRefresh(id)
  const set = (d: RubricSheet) => qc.setQueryData(['evaluation', 'rubric', id], d)
  return {
    attach: useMutation({ mutationFn: async (p: RubricInput | { from_rubric_id: number }) => (await http.put<{ data: RubricSheet }>(`/evaluation/assessments/${id}/rubric`, p)).data.data, onSuccess: (d) => { set(d); refresh() } }),
    detach: useMutation({ mutationFn: async () => (await http.delete<{ data: RubricSheet }>(`/evaluation/assessments/${id}/rubric`)).data.data, onSuccess: (d) => { set(d); refresh() } }),
    toLibrary: useMutation({ mutationFn: async () => (await http.post<{ data: Rubric }>(`/evaluation/assessments/${id}/rubric/library`)).data.data, onSuccess: () => qc.invalidateQueries({ queryKey: ['evaluation', 'library'] }) }),
    score: useMutation({
      mutationFn: async ({ sseId, levels }: { sseId: number; levels: Record<number, number> }) =>
        (await http.put<{ data: { sse_id: number; score: number } }>(`/evaluation/assessments/${id}/rubric/scores/${sseId}`, { levels })).data.data,
      onSuccess: refresh,
    }),
  }
}

export function useReviewSubmission(assessmentId: number) {
  const refresh = useRefresh(assessmentId)
  return useMutation({
    mutationFn: async ({ id, ...p }: { id: number; feedback: string | null; score?: number | null }) => (await http.put<{ data: SubmissionInfo }>(`/evaluation/submissions/${id}/review`, p)).data.data,
    onSuccess: refresh,
  })
}

export function useQuizActions(id: number) {
  const qc = useQueryClient()
  const refresh = useRefresh(id)
  const onSuccess = (d: QuizOverview) => {
    qc.setQueryData(['evaluation', 'quiz', id], d)
    refresh()
  }
  return {
    save: useMutation({ mutationFn: async (p: QuizSettings & { questions: QuizQuestion[] }) => (await http.put<{ data: QuizOverview }>(`/evaluation/assessments/${id}/quiz`, p)).data.data, onSuccess }),
    publish: useMutation({ mutationFn: async (publish: boolean) => (await http.post<{ data: QuizOverview }>(`/evaluation/assessments/${id}/quiz/publish`, { publish })).data.data, onSuccess }),
    remove: useMutation({ mutationFn: async () => (await http.delete<{ data: QuizOverview }>(`/evaluation/assessments/${id}/quiz`)).data.data, onSuccess }),
    adjust: useMutation({
      mutationFn: async ({ attemptId, points }: { attemptId: number; points: Record<number, number> }) => (await http.put<{ data: Attempt }>(`/evaluation/quiz-attempts/${attemptId}`, { points })).data.data,
      onSuccess: refresh,
    }),
  }
}

export async function downloadSubmission(id: number, filename: string) {
  const blob = (await http.get<Blob>(`/evaluation/submissions/${id}/file`, { responseType: 'blob' })).data
  const href = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = href
  a.download = filename
  a.click()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}

// ── Docente y directivos: bandeja, biblioteca, recuperaciones, homologaciones ──

export const useInbox = (enabled: boolean) =>
  useQuery({ queryKey: ['evaluation', 'inbox'], queryFn: () => get<{ activities: InboxActivity[]; counts: { pending_review: number; activities: number } }>('/evaluation/inbox'), enabled })

export const useRubricLibrary = (enabled = true) =>
  useQuery({
    queryKey: ['evaluation', 'library'],
    queryFn: async () => {
      const res = (await http.get<{ data: Rubric[]; meta: { default_levels: RubricLevel[] } }>('/evaluation/rubrics')).data
      return { rubrics: res.data, defaultLevels: res.meta.default_levels }
    },
    enabled,
  })

export function useLibraryActions() {
  const qc = useQueryClient()
  const onSuccess = () => qc.invalidateQueries({ queryKey: ['evaluation', 'library'] })
  return {
    save: useMutation({
      mutationFn: async ({ id, ...p }: RubricInput & { id?: number }) => (id ? await http.put<{ data: Rubric }>(`/evaluation/rubrics/${id}`, p) : await http.post<{ data: Rubric }>('/evaluation/rubrics', p)).data.data,
      onSuccess,
    }),
    remove: useMutation({ mutationFn: async (id: number) => http.delete(`/evaluation/rubrics/${id}`), onSuccess }),
  }
}

export const useRecoveries = (f: { assessment_period_id?: number; status?: string; search?: string }) =>
  useQuery({ queryKey: ['evaluation', 'recoveries', f], queryFn: () => get<RecoveriesOverview>('/recoveries', { ...f, status: f.status || undefined, search: f.search || undefined }), placeholderData: keepPreviousData })

export function useRecoveryActions() {
  const qc = useQueryClient()
  const onSuccess = () => {
    void qc.invalidateQueries({ queryKey: ['evaluation', 'recoveries'] })
    void qc.invalidateQueries({ queryKey: ['grades'] })
  }
  return {
    assign: useMutation({ mutationFn: async (p: { student_subject_enrollment_id: number; assessment_period_id: number; activity: string; due_date: string | null }) => http.post('/recoveries', p), onSuccess }),
    update: useMutation({ mutationFn: async ({ id, ...p }: { id: number; activity: string; due_date: string | null }) => http.put(`/recoveries/${id}`, p), onSuccess }),
    remove: useMutation({ mutationFn: async (id: number) => http.delete(`/recoveries/${id}`), onSuccess }),
    grade: useMutation({ mutationFn: async ({ id, score }: { id: number; score: number }) => http.post(`/recoveries/${id}/grade`, { score }), onSuccess }),
    rule: useMutation({ mutationFn: async (recovery_cap: number | null) => http.put('/recoveries/rule', { recovery_cap }), onSuccess }),
  }
}

export const useHomologations = (search: string, enabled = true) =>
  useQuery({ queryKey: ['evaluation', 'homologations', search], queryFn: () => get<HomologationRow[]>('/homologations', { search: search || undefined }), placeholderData: keepPreviousData, enabled })
export const useStudentHomologations = (studentId: number) =>
  useQuery({ queryKey: ['evaluation', 'homologations', 'student', studentId], queryFn: () => get<StudentHomologations>(`/homologations/students/${studentId}`), enabled: studentId > 0 })

export function useSaveHomologations(studentId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (p: { origin_institution: string; support: string; items: { sse_id: number; assessment_period_id: number; score: number | null }[] }) =>
      (await http.put<{ data: StudentHomologations & { changed: number } }>(`/homologations/students/${studentId}`, p)).data.data,
    onSuccess: (d) => {
      qc.setQueryData(['evaluation', 'homologations', 'student', studentId], d)
      void qc.invalidateQueries({ queryKey: ['evaluation', 'homologations'] })
      void qc.invalidateQueries({ queryKey: ['grades'] })
    },
  })
}

// ── Estudiante ────────────────────────────────────────────────────────

export const useMyActivities = () => useQuery({ queryKey: ['my-activities'], queryFn: () => get<StudentActivities>('/my-activities') })
export const useMyActivity = (id: number) => useQuery({ queryKey: ['my-activities', id], queryFn: () => get<StudentActivityDetail>(`/my-activities/${id}`), enabled: id > 0 })

export function useStudentWork(id: number) {
  const qc = useQueryClient()
  const onSuccess = (d: StudentActivityDetail) => {
    qc.setQueryData(['my-activities', id], d)
    void qc.invalidateQueries({ queryKey: ['my-activities'], exact: true })
  }
  return {
    submit: useMutation({
      mutationFn: async ({ body, file }: { body: string; file: File | null }) => {
        const form = new FormData()
        form.append('body', body)
        if (file) form.append('file', file)
        return (await http.post<{ data: StudentActivityDetail }>(`/my-activities/${id}/submission`, form)).data.data
      },
      onSuccess,
    }),
    start: useMutation({ mutationFn: async () => (await http.post<{ data: StudentActivityDetail }>(`/my-activities/${id}/quiz/start`)).data.data, onSuccess }),
    answer: useMutation({
      mutationFn: async (p: { answers: Record<number, number | boolean | string | null>; submit?: boolean }) => (await http.put<{ data: StudentActivityDetail }>(`/my-activities/${id}/quiz`, p)).data.data,
      onSuccess,
    }),
  }
}
