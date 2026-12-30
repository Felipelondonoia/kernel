import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { Agenda, Availability, BookingRow, Desk, InventoryItem, LoanItem, LoanOptions } from './types'

export function useLoanOptions() {
  return useQuery({ queryKey: ['loans', 'options'], queryFn: async () => (await http.get<{ data: LoanOptions }>('/loans/options')).data.data, staleTime: 5 * 60_000 })
}

export function useAvailability(slot: { date: string; start_time: string; end_time: string } | null) {
  return useQuery({
    queryKey: ['loans', 'availability', slot],
    queryFn: async () => (await http.get<{ data: Availability }>('/loans/availability', { params: slot })).data.data,
    enabled: !!slot,
    placeholderData: keepPreviousData,
  })
}

export function useAgenda(date: string) {
  return useQuery({ queryKey: ['loans', 'agenda', date], queryFn: async () => (await http.get<{ data: Agenda }>('/loans/agenda', { params: { date } })).data.data, placeholderData: keepPreviousData })
}

export function useMyBookings() {
  return useQuery({ queryKey: ['loans', 'mine'], queryFn: async () => (await http.get<{ data: { upcoming: BookingRow[]; past: BookingRow[] } }>('/loans/mine')).data.data })
}

export function useDesk(enabled: boolean) {
  return useQuery({ queryKey: ['loans', 'desk'], queryFn: async () => (await http.get<{ data: Desk }>('/loans/desk')).data.data, enabled, refetchInterval: 60_000 })
}

export function useInventory(enabled: boolean) {
  return useQuery({ queryKey: ['loans', 'items'], queryFn: async () => (await http.get<{ data: InventoryItem[] }>('/loans/items')).data.data, enabled })
}

export type BookingInput = { date: string; start_time: string; end_time: string; classroom_id: number | null; item_ids: number[]; subject_offering_id: number | null; purpose: string | null; requested_by: number | null }
export type ItemInput = { code: string; name: string; category: string; campus_id: number | null; serial: string | null; description: string | null; status: string; status_note: string | null }

export function useLoanActions() {
  const qc = useQueryClient()
  const refresh = () => qc.invalidateQueries({ queryKey: ['loans'] })
  const post = (url: string) => async (body?: unknown) => (await http.post<{ data: BookingRow }>(url, body)).data.data
  return {
    book: useMutation({ mutationFn: (b: BookingInput) => post('/loans/bookings')(b), onSuccess: refresh }),
    cancel: useMutation({ mutationFn: ({ id, reason }: { id: number; reason: string | null }) => post(`/loans/bookings/${id}/cancel`)({ reason }), onSuccess: refresh }),
    deliver: useMutation({ mutationFn: (id: number) => post(`/loans/bookings/${id}/deliver`)(), onSuccess: refresh }),
    receive: useMutation({
      mutationFn: ({ id, ...b }: { id: number; condition: 'ok' | 'issue'; notes: string | null; maintenance_item_ids: number[] }) => post(`/loans/bookings/${id}/receive`)(b),
      onSuccess: refresh,
    }),
    saveItem: useMutation({
      mutationFn: async ({ id, ...b }: ItemInput & { id?: number }) =>
        (id ? await http.put<{ data: LoanItem }>(`/loans/items/${id}`, b) : await http.post<{ data: LoanItem }>('/loans/items', b)).data.data,
      onSuccess: refresh,
    }),
  }
}
