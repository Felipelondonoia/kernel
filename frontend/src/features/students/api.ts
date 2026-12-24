import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http, toParams } from '@/lib/api'
import type { GroupOption, ImportResult, Observation, Student, StudentGrades, StudentListMeta, TimelineItem } from './types'

export interface StudentListParams {
  page?: number
  per_page?: number
  search?: string
  sort?: string
  filter?: { status?: string; group_id?: number; level_id?: number; enrollment?: string }
}

export function useStudents(params: StudentListParams) {
  return useQuery({
    queryKey: ['students', 'list', params],
    queryFn: async () => (await http.get<{ data: Student[]; meta: StudentListMeta }>('/students', { params: toParams({ ...params }) })).data,
    placeholderData: keepPreviousData,
  })
}

export function useStudent(id: number) {
  return useQuery({
    queryKey: ['students', 'detail', id],
    queryFn: async () => (await http.get<{ data: Student }>(`/students/${id}`)).data.data,
    enabled: Number.isFinite(id) && id > 0,
  })
}

export function useGroupOptions(enabled = true) {
  return useQuery({
    queryKey: ['students', 'group-options'],
    queryFn: async () => (await http.get<{ data: { academic_period: { id: number; name: string; is_closed: boolean } | null; groups: GroupOption[] } }>('/students/group-options')).data.data,
    enabled,
    staleTime: 30_000,
  })
}

const useInvalidate = () => {
  const qc = useQueryClient()
  return (id?: number) => {
    qc.invalidateQueries({ queryKey: ['students'] })
    qc.invalidateQueries({ queryKey: ['grades'] })
    qc.invalidateQueries({ queryKey: ['groups'] })
    if (id) qc.invalidateQueries({ queryKey: ['students', 'detail', id] })
  }
}

export type StudentPayload = Record<string, unknown>

export function useSaveStudent() {
  const invalidate = useInvalidate()
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: StudentPayload }) =>
      (id ? await http.put<{ data: Student }>(`/students/${id}`, payload) : await http.post<{ data: Student }>('/students', payload)).data.data,
    onSuccess: (s) => {
      qc.setQueryData(['students', 'detail', s.id], s)
      invalidate()
    },
  })
}

export type StudentAction =
  | { action: 'status'; body: { status: string } }
  | { action: 'enroll'; body: { academic_group_id: number; enrolled_at?: string } }
  | { action: 'transfer'; enrollmentId: number; body: { academic_group_id: number; reason: string } }
  | { action: 'withdraw'; enrollmentId: number; body: { withdrawn_at: string; reason: string } }
  | { action: 'addGuardian'; body: Record<string, unknown> }
  | { action: 'updateGuardian'; guardianId: number; body: Record<string, unknown> }
  | { action: 'removeGuardian'; guardianId: number }

/** Acciones de la ficha; todas devuelven el estudiante actualizado. */
export function useStudentAction(id: number) {
  const qc = useQueryClient()
  const invalidate = useInvalidate()
  return useMutation({
    mutationFn: async (a: StudentAction) => {
      const base = `/students/${id}`
      const res = await (() => {
        switch (a.action) {
          case 'status': return http.patch<{ data: Student }>(`${base}/status`, a.body)
          case 'enroll': return http.post<{ data: Student }>(`${base}/enrollments`, a.body)
          case 'transfer': return http.post<{ data: Student }>(`${base}/enrollments/${a.enrollmentId}/transfer`, a.body)
          case 'withdraw': return http.post<{ data: Student }>(`${base}/enrollments/${a.enrollmentId}/withdraw`, a.body)
          case 'addGuardian': return http.post<{ data: Student }>(`${base}/guardians`, a.body)
          case 'updateGuardian': return http.put<{ data: Student }>(`${base}/guardians/${a.guardianId}`, a.body)
          case 'removeGuardian': return http.delete<{ data: Student }>(`${base}/guardians/${a.guardianId}`)
        }
      })()
      return res.data.data
    },
    onSuccess: (s) => {
      qc.setQueryData(['students', 'detail', id], s)
      invalidate()
    },
  })
}

export async function lookupGuardian(documentType: string, documentNumber: string) {
  return (await http.get<{ data: null | { first_name: string; middle_name: string | null; last_name: string; second_last_name: string | null; mobile: string | null; phone: string | null; email: string | null; address: string | null; city: string | null; students: string[] } }>('/students/guardian-lookup', { params: { document_type: documentType, document_number: documentNumber } })).data.data
}

export function useObservations(id: number, enabled: boolean) {
  return useQuery({
    queryKey: ['students', 'observations', id],
    queryFn: async () => (await http.get<{ data: Observation[] }>(`/students/${id}/observations`)).data.data,
    enabled,
  })
}

export function useSaveObservation(studentId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: Record<string, unknown> }) =>
      (id ? await http.put<{ data: Observation }>(`/students/${studentId}/observations/${id}`, payload) : await http.post<{ data: Observation }>(`/students/${studentId}/observations`, payload)).data.data,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['students', 'observations', studentId] })
      qc.invalidateQueries({ queryKey: ['students', 'timeline', studentId] })
    },
  })
}

export function useTimeline(id: number, enabled: boolean) {
  return useQuery({ queryKey: ['students', 'timeline', id], queryFn: async () => (await http.get<{ data: TimelineItem[] }>(`/students/${id}/timeline`)).data.data, enabled })
}

export function useStudentGrades(id: number, periodId: number | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['students', 'grades', id, periodId ?? 'current'],
    queryFn: async () => (await http.get<{ data: StudentGrades }>(`/students/${id}/grades`, { params: periodId ? { academic_period_id: periodId } : {} })).data.data,
    enabled,
    placeholderData: keepPreviousData,
  })
}

export function useImportStudents() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ file, dryRun }: { file: File; dryRun: boolean }) => {
      const form = new FormData()
      form.append('file', file)
      form.append('dry_run', dryRun ? '1' : '0')
      try {
        return (await http.post<{ data: ImportResult }>('/students/import', form)).data.data
      } catch (e) {
        // Un 422 con resultado de validación por filas no es un fallo de red: se devuelve para mostrarlo.
        const body = (e as { body?: { data?: ImportResult } }).body
        if (body?.data) return body.data
        throw e
      }
    },
    onSuccess: (r) => {
      if (r.created > 0) {
        qc.invalidateQueries({ queryKey: ['students'] })
        qc.invalidateQueries({ queryKey: ['grades'] })
      }
    },
  })
}
