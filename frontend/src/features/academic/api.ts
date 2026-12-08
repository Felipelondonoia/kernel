import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http, toParams } from '@/lib/api'
import type { AcademicCatalog, Group, Offering, Paginated, Subject, Teacher, TeacherCandidate } from '@/types/api'

/* Catálogo de referencia (periodos, programas, sedes, jornadas, áreas, listas de valores). */
export function useAcademicCatalog() {
  return useQuery({
    queryKey: ['academic-catalog'],
    queryFn: async () => (await http.get<{ data: AcademicCatalog }>('/academic-catalog')).data.data,
    staleTime: 10 * 60_000,
  })
}

/* Invalida todo lo que depende de docentes, grupos y asignaciones. */
export function useInvalidateAcademic() {
  const qc = useQueryClient()
  return () => {
    for (const key of ['subjects', 'teachers', 'groups', 'candidates', 'dashboard']) {
      qc.invalidateQueries({ queryKey: [key] })
    }
  }
}

/* ---------- Asignaturas ---------- */

export interface SubjectListParams {
  page?: number
  per_page?: number
  search?: string
  sort?: string
  filter?: { knowledge_area_id?: number; is_active?: '1' | '0' }
}

export function useSubjects(params: SubjectListParams, enabled = true) {
  return useQuery({
    queryKey: ['subjects', params],
    queryFn: async () => (await http.get<Paginated<Subject>>('/subjects', { params: toParams({ ...params }) })).data,
    placeholderData: keepPreviousData,
    enabled,
  })
}

/** Todas las asignaturas activas (para selectores). */
export function useActiveSubjects(enabled = true) {
  return useSubjects({ per_page: 100, sort: 'name', filter: { is_active: '1' } }, enabled)
}

export type SubjectPayload = {
  code: string
  name: string
  knowledge_area_id: number | null
  default_weekly_hours: number
  default_credits: number | null
  description: string | null
}

export function useSaveSubject() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: SubjectPayload }) =>
      (id ? await http.put<{ data: Subject }>(`/subjects/${id}`, payload) : await http.post<{ data: Subject }>('/subjects', payload)).data.data,
    onSuccess: invalidate,
  })
}

export function useSubjectStatus() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ id, is_active }: { id: number; is_active: boolean }) => (await http.patch<{ data: Subject }>(`/subjects/${id}/status`, { is_active })).data.data,
    onSuccess: invalidate,
  })
}

/* ---------- Docentes ---------- */

export interface TeacherListParams {
  page?: number
  per_page?: number
  search?: string
  sort?: string
  filter?: { status?: string; subject_id?: number; campus_id?: number }
}

export function useTeachers(params: TeacherListParams, enabled = true) {
  return useQuery({
    queryKey: ['teachers', 'list', params],
    queryFn: async () => (await http.get<Paginated<Teacher>>('/teachers', { params: toParams({ ...params }) })).data,
    placeholderData: keepPreviousData,
    enabled,
  })
}

export function useTeacher(id: number | undefined) {
  return useQuery({
    queryKey: ['teachers', 'detail', id],
    queryFn: async () => (await http.get<{ data: Teacher }>(`/teachers/${id}`)).data.data,
    enabled: id !== undefined && !Number.isNaN(id),
  })
}

export type TeacherPayload = {
  person: Partial<Teacher['person']> & { document_type: string; document_number: string; first_name: string; last_name: string }
  employee_code: string
  contract_type: string
  hire_date: string | null
  specialty: string | null
  education_level: string | null
  max_weekly_hours: number | null
  main_campus_id: number | null
  subject_ids: number[]
  account?: { email: string; password: string; password_confirmation: string } | null
}

export function useSaveTeacher() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: TeacherPayload }) =>
      (id ? await http.put<{ data: Teacher }>(`/teachers/${id}`, payload) : await http.post<{ data: Teacher }>('/teachers', payload)).data.data,
    onSuccess: invalidate,
  })
}

export function useTeacherStatus() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ id, status }: { id: number; status: string }) => (await http.patch<{ data: Teacher }>(`/teachers/${id}/status`, { status })).data.data,
    onSuccess: invalidate,
  })
}

/* ---------- Grupos y asignación docente ---------- */

export interface GroupListParams {
  page?: number
  per_page?: number
  search?: string
  sort?: string
  filter?: { academic_period_id?: number; campus_id?: number; shift_id?: number; pending_teachers?: '1' }
}

export function useGroups(params: GroupListParams) {
  return useQuery({
    queryKey: ['groups', 'list', params],
    queryFn: async () => (await http.get<Paginated<Group> & { meta: { academic_period_id: number | null } }>('/groups', { params: toParams({ ...params }) })).data,
    placeholderData: keepPreviousData,
  })
}

export function useGroup(id: number | undefined) {
  return useQuery({
    queryKey: ['groups', 'detail', id],
    queryFn: async () => (await http.get<{ data: Group }>(`/groups/${id}`)).data.data,
    enabled: id !== undefined && !Number.isNaN(id),
  })
}

export type GroupPayload = {
  academic_period_id: number
  academic_level_id: number
  campus_id: number
  shift_id: number
  code: string
  name: string
  capacity: number
  homeroom_teacher_id: number | null
  classroom_id?: number | null
  subject_ids?: number[]
}

export function useSaveGroup() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: GroupPayload }) =>
      (id ? await http.put<{ data: Group }>(`/groups/${id}`, payload) : await http.post<{ data: Group }>('/groups', payload)).data.data,
    onSuccess: invalidate,
  })
}

export function useGroupStatus() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ id, is_active }: { id: number; is_active: boolean }) => (await http.patch<{ data: Group }>(`/groups/${id}/status`, { is_active })).data.data,
    onSuccess: invalidate,
  })
}

export function useAddGroupSubjects() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ groupId, subjects }: { groupId: number; subjects: { subject_id: number; weekly_hours?: number }[] }) =>
      (await http.post<{ data: Group }>(`/groups/${groupId}/subjects`, { subjects })).data.data,
    onSuccess: invalidate,
  })
}

export function useCandidates(offeringId: number, enabled: boolean) {
  return useQuery({
    queryKey: ['candidates', offeringId],
    queryFn: async () => (await http.get<{ data: TeacherCandidate[] }>(`/subject-offerings/${offeringId}/candidates`)).data.data,
    enabled,
    staleTime: 0,
  })
}

export function useAssignTeacher() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ offeringId, teacherId }: { offeringId: number; teacherId: number | null }) =>
      teacherId === null
        ? (await http.delete<{ data: Offering }>(`/subject-offerings/${offeringId}/teacher`)).data.data
        : (await http.put<{ data: Offering }>(`/subject-offerings/${offeringId}/teacher`, { teacher_id: teacherId })).data.data,
    onSuccess: invalidate,
  })
}

export function useUpdateOfferingHours() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async ({ offeringId, weekly_hours }: { offeringId: number; weekly_hours: number }) =>
      (await http.patch<{ data: Offering }>(`/subject-offerings/${offeringId}`, { weekly_hours })).data.data,
    onSuccess: invalidate,
  })
}

export function useRemoveOffering() {
  const invalidate = useInvalidateAcademic()
  return useMutation({
    mutationFn: async (offeringId: number) => http.delete(`/subject-offerings/${offeringId}`),
    onSuccess: invalidate,
  })
}
