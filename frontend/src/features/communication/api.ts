import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type {
  AnnouncementItem, AppNotification, Audience, CommunicationOptions, Contact, ConversationSummary, ChatMessage, Counters,
  MessageSettings, OfficeHour, PageMeta, RecipientRow, SchoolEvent, Thread, WeeklySummary,
} from './types'

const clean = (o: Record<string, unknown>) => Object.fromEntries(Object.entries(o).filter(([, v]) => v !== undefined && v !== ''))

/** Contadores de la campana y del menú. Se refrescan cada minuto. */
export function useCounters(enabled = true) {
  return useQuery({
    queryKey: ['communication', 'counters'],
    queryFn: async () => (await http.get<{ data: Counters }>('/communication/counters')).data.data,
    enabled,
    refetchInterval: 60_000,
    staleTime: 15_000,
  })
}

export function useCommunicationOptions() {
  return useQuery({
    queryKey: ['communication', 'options'],
    queryFn: async () => (await http.get<{ data: CommunicationOptions }>('/communication/options')).data.data,
    staleTime: 5 * 60_000,
  })
}

// ------------------------------------------------------------------ Avisos

export function useNotifications(params: { page?: number; unread?: boolean; per_page?: number }, enabled = true) {
  return useQuery({
    queryKey: ['communication', 'notifications', params],
    queryFn: async () => (await http.get<{ data: AppNotification[]; meta: PageMeta }>('/notifications', { params: clean({ ...params, unread: params.unread ? 1 : undefined }) })).data,
    enabled,
    placeholderData: keepPreviousData,
  })
}

export function useReadNotification() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => http.post(`/notifications/${id}/read`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication'] }),
  })
}

export function useReadAllNotifications() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async () => (await http.post<{ message: string }>('/notifications/read-all')).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication'] }),
  })
}

// ------------------------------------------------------------------ Mensajes

export function useConversations() {
  return useQuery({
    queryKey: ['communication', 'conversations'],
    queryFn: async () => (await http.get<{ data: ConversationSummary[] }>('/messages/conversations')).data.data,
    refetchInterval: 30_000,
  })
}

export function useThread(id: number | undefined) {
  const qc = useQueryClient()
  return useQuery({
    queryKey: ['communication', 'thread', id],
    queryFn: async () => {
      const data = (await http.get<{ data: Thread }>(`/messages/conversations/${id}`)).data.data
      // Abrir el hilo lo marca como leído: refrescar contadores y bandeja.
      void qc.invalidateQueries({ queryKey: ['communication', 'counters'] })
      void qc.invalidateQueries({ queryKey: ['communication', 'conversations'] })
      return data
    },
    enabled: !!id,
    refetchInterval: 20_000,
  })
}

export function useContacts(studentId: number | undefined) {
  return useQuery({
    queryKey: ['communication', 'contacts', studentId],
    queryFn: async () => (await http.get<{ data: { side: 'family' | 'staff'; contacts: Contact[] } }>('/messages/contacts', { params: { student_id: studentId } })).data.data,
    enabled: !!studentId,
  })
}

export function useStartConversation() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { student_id: number; recipient_id: number; body: string }) =>
      (await http.post<{ data: { id: number }; message: string }>('/messages/conversations', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication'] }),
  })
}

export function useSendMessage(conversationId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: string) => (await http.post<{ data: ChatMessage }>(`/messages/conversations/${conversationId}/messages`, { body })).data.data,
    onSuccess: (msg) => {
      qc.setQueryData<Thread>(['communication', 'thread', conversationId], (t) => (t ? { ...t, messages: [...t.messages, msg] } : t))
      void qc.invalidateQueries({ queryKey: ['communication', 'conversations'] })
    },
  })
}

export function useMessageSettings(enabled: boolean) {
  return useQuery({
    queryKey: ['communication', 'settings'],
    queryFn: async () => (await http.get<{ data: MessageSettings }>('/messages/settings')).data.data,
    enabled,
  })
}

export function useSaveMessageSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { office_hours: OfficeHour[]; away_message: string | null }) =>
      (await http.put<{ data: MessageSettings; message: string }>('/messages/settings', body)).data,
    onSuccess: (r) => qc.setQueryData(['communication', 'settings'], r.data),
  })
}

// ------------------------------------------------------------------ Circulares

export function useAnnouncements(params: { box: string; page: number; search?: string }) {
  return useQuery({
    queryKey: ['communication', 'announcements', params],
    queryFn: async () => (await http.get<{ data: AnnouncementItem[]; meta: PageMeta }>('/announcements', { params: clean(params) })).data,
    placeholderData: keepPreviousData,
  })
}

export function useAnnouncement(id: number) {
  const qc = useQueryClient()
  return useQuery({
    queryKey: ['communication', 'announcement', id],
    queryFn: async () => {
      const data = (await http.get<{ data: AnnouncementItem }>(`/announcements/${id}`)).data.data
      void qc.invalidateQueries({ queryKey: ['communication', 'counters'] })
      return data
    },
    enabled: Number.isFinite(id) && id > 0,
  })
}

export function usePublishAnnouncement() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: { title: string; body: string; requires_ack: boolean; audience: Audience }) =>
      (await http.post<{ data: AnnouncementItem; message: string }>('/announcements', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication'] }),
  })
}

export function useAnnouncementAction(id: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (a: { action: 'acknowledge' } | { action: 'withdraw'; reason: string }) =>
      (await http.post<{ message: string }>(`/announcements/${id}/${a.action}`, a.action === 'withdraw' ? { reason: a.reason } : {})).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication'] }),
  })
}

export function useRecipients(id: number, params: { filter: string; page: number; search?: string }, enabled: boolean) {
  return useQuery({
    queryKey: ['communication', 'recipients', id, params],
    queryFn: async () => (await http.get<{ data: RecipientRow[]; meta: PageMeta }>(`/announcements/${id}/recipients`, { params: clean(params) })).data,
    enabled,
    placeholderData: keepPreviousData,
  })
}

// ------------------------------------------------------------------ Agenda

export function useEvents(from: string, to: string) {
  return useQuery({
    queryKey: ['communication', 'events', from, to],
    queryFn: async () => (await http.get<{ data: SchoolEvent[] }>('/events', { params: { from, to } })).data.data,
    placeholderData: keepPreviousData,
  })
}

export interface EventInput {
  title: string
  description: string | null
  type: string
  all_day: boolean
  starts_at: string
  ends_at: string | null
  location: string | null
  audience: Audience
}

export function useSaveEvent(id?: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: EventInput) =>
      (id ? await http.put<{ data: SchoolEvent; message: string }>(`/events/${id}`, body) : await http.post<{ data: SchoolEvent; message: string }>('/events', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication', 'events'] }),
  })
}

export function useCancelEvent() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => (await http.post<{ message: string }>(`/events/${id}/cancel`)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['communication', 'events'] }),
  })
}

// ------------------------------------------------------------------ Resumen semanal

export function useWeeklySummary(studentId: number | undefined, week: string | undefined) {
  return useQuery({
    queryKey: ['communication', 'summary', studentId, week ?? 'default'],
    queryFn: async () => (await http.get<{ data: WeeklySummary }>(`/students/${studentId}/weekly-summary`, { params: clean({ week }) })).data.data,
    enabled: !!studentId,
    placeholderData: keepPreviousData,
  })
}

/** Hijos (o el propio estudiante) del usuario con permiso de «propios». */
export function useMyStudents(enabled: boolean) {
  return useQuery({
    queryKey: ['communication', 'my-students'],
    queryFn: async () =>
      (await http.get<{ data: { id: number; full_name: string; enrollment: { group: { code: string } | null } | null }[] }>('/students', { params: { per_page: 20 } })).data.data,
    enabled,
  })
}
