import { useQuery } from '@tanstack/react-query'
import { http, toParams } from '@/lib/api'
import type { DashboardSummary } from '@/types/api'

export function useDashboardSummary(filters: { from?: string; to?: string }) {
  return useQuery({
    queryKey: ['dashboard', 'summary', filters],
    queryFn: async () => (await http.get<{ data: DashboardSummary }>('/dashboard/summary', { params: toParams(filters) })).data.data,
    staleTime: 60_000,
  })
}
