import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { cacheSession, cachedSession, isNetworkError, outbox, type AttendanceBody } from './offline'
import type { AttendanceOverview, ClassSessionDetail, MyDay, NoteInput, SessionNote, StudentAttendance } from './types'

export function useMyDay(date?: string) {
  return useQuery({
    queryKey: ['classes', 'my-day', date ?? 'today'],
    queryFn: async () => (await http.get<{ data: MyDay }>('/my-day', { params: date ? { date } : {} })).data.data,
    placeholderData: keepPreviousData,
  })
}

export function useAttendanceOverview(date?: string) {
  return useQuery({
    queryKey: ['classes', 'overview', date ?? 'today'],
    queryFn: async () => (await http.get<{ data: AttendanceOverview }>('/attendance/overview', { params: date ? { date } : {} })).data.data,
    placeholderData: keepPreviousData,
  })
}

export const sessionKey = (id: number) => ['classes', 'session', id] as const

export function useClassSession(id: number) {
  return useQuery({
    queryKey: sessionKey(id),
    queryFn: async () => {
      const detail = (await http.get<{ data: ClassSessionDetail }>(`/class-sessions/${id}`)).data.data
      if (detail.can_record) cacheSession(detail)
      return detail
    },
    // Sin conexión se muestra la última copia local de la clase.
    initialData: () => cachedSession(id),
    initialDataUpdatedAt: 0,
    networkMode: 'offlineFirst',
    retry: (count, e) => !isNetworkError(e) && count < 2,
  })
}

export function useOpenSession() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (p: { schedule_id: number; date: string }) => (await http.post<{ data: ClassSessionDetail }>('/class-sessions', p)).data.data,
    onSuccess: (d) => {
      qc.setQueryData(sessionKey(d.id), d)
      if (d.can_record) cacheSession(d)
    },
  })
}

/** Guarda la asistencia; sin conexión la deja en la bandeja de salida y devuelve `queued`. */
export function useSaveAttendance(sessionId: number, userId: number) {
  const qc = useQueryClient()
  return useMutation({
    // Sin red, React Query pausaría la mutación; aquí se intenta y, si falla, va a la bandeja local.
    networkMode: 'always',
    mutationFn: async (body: AttendanceBody): Promise<{ queued: boolean; message?: string }> => {
      try {
        const res = (await http.put<{ message: string }>(`/class-sessions/${sessionId}/attendance`, body)).data
        outbox.forSession(sessionId).filter((i) => i.kind === 'attendance').forEach((i) => outbox.remove(i.id))
        return { queued: false, message: res.message }
      } catch (e) {
        if (!isNetworkError(e)) throw e
        outbox.queueAttendance(userId, sessionId, body)
        return { queued: true }
      }
    },
    onSuccess: (r) => {
      if (!r.queued) qc.invalidateQueries({ queryKey: ['classes'] })
    },
  })
}

export function useSaveJournal(sessionId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: Record<string, unknown>) => (await http.put<{ data: ClassSessionDetail }>(`/class-sessions/${sessionId}/journal`, body)).data.data,
    onSuccess: (d) => {
      qc.setQueryData(sessionKey(sessionId), d)
      cacheSession(d)
      qc.invalidateQueries({ queryKey: ['classes', 'my-day'] })
      qc.invalidateQueries({ queryKey: ['grades'] })
    },
  })
}

export function useAddNote(sessionId: number, userId: number) {
  const qc = useQueryClient()
  return useMutation({
    networkMode: 'always',
    mutationFn: async (body: NoteInput): Promise<{ queued: boolean; note?: SessionNote }> => {
      try {
        return { queued: false, note: (await http.post<{ data: SessionNote }>(`/class-sessions/${sessionId}/notes`, body)).data.data }
      } catch (e) {
        if (!isNetworkError(e)) throw e
        outbox.queueNote(userId, sessionId, body)
        return { queued: true }
      }
    },
    onSuccess: (r) => {
      if (!r.queued) qc.invalidateQueries({ queryKey: sessionKey(sessionId) })
    },
  })
}

export function useDeleteNote(sessionId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => http.delete(`/class-session-notes/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: sessionKey(sessionId) }),
  })
}

export function useStudentAttendance(studentId: number) {
  return useQuery({
    queryKey: ['classes', 'student', studentId],
    queryFn: async () => (await http.get<{ data: StudentAttendance }>(`/students/${studentId}/attendance`)).data.data,
  })
}
