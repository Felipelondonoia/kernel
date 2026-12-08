import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { PermissionModule, Role } from '@/types/api'

export function useRoles() {
  return useQuery({ queryKey: ['roles', 'list'], queryFn: async () => (await http.get<{ data: Role[] }>('/roles')).data.data })
}

export function useRole(id: number | undefined) {
  return useQuery({
    queryKey: ['roles', 'detail', id],
    queryFn: async () => (await http.get<{ data: Role }>(`/roles/${id}`)).data.data,
    enabled: id !== undefined,
  })
}

export function usePermissionCatalog() {
  return useQuery({
    queryKey: ['permissions'],
    queryFn: async () => (await http.get<{ data: PermissionModule[] }>('/permissions')).data.data,
    staleTime: 30 * 60_000,
  })
}

export function useSaveRole() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: { display_name: string; description: string | null; permissions: string[] } }) =>
      (id ? await http.put<{ data: Role }>(`/roles/${id}`, payload) : await http.post<{ data: Role }>('/roles', payload)).data.data,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['roles'] })
      qc.invalidateQueries({ queryKey: ['auth', 'me'] })
    },
  })
}

export function useRoleStatus() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, is_active }: { id: number; is_active: boolean }) => (await http.patch<{ data: Role }>(`/roles/${id}/status`, { is_active })).data.data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['roles'] }),
  })
}
