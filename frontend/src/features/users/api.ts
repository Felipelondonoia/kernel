import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http, toParams } from '@/lib/api'
import type { Paginated, Role, User } from '@/types/api'

export interface UserListParams {
  page: number
  per_page?: number
  search?: string
  sort?: string
  filter?: { role?: string; is_active?: '1' | '0' }
}

export function useUsers(params: UserListParams) {
  return useQuery({
    queryKey: ['users', params],
    queryFn: async () => (await http.get<Paginated<User>>('/users', { params: toParams({ ...params }) })).data,
    placeholderData: keepPreviousData,
  })
}

export function useRoleOptions(enabled = true) {
  return useQuery({
    queryKey: ['roles', 'options'],
    queryFn: async () => (await http.get<{ data: Role[] }>('/roles', { params: { only_active: 1 } })).data.data,
    staleTime: 5 * 60_000,
    enabled,
  })
}

function useInvalidateUsers() {
  const qc = useQueryClient()
  return () => {
    qc.invalidateQueries({ queryKey: ['users'] })
    qc.invalidateQueries({ queryKey: ['dashboard'] })
    qc.invalidateQueries({ queryKey: ['roles'] })
  }
}

export type UserPayload = {
  name: string
  email: string
  password?: string
  password_confirmation?: string
  must_change_password?: boolean
  roles?: string[]
}

export function useSaveUser() {
  const invalidate = useInvalidateUsers()
  return useMutation({
    mutationFn: async ({ id, payload }: { id?: number; payload: UserPayload }) => {
      const res = id ? await http.put<{ data: User }>(`/users/${id}`, payload) : await http.post<{ data: User }>('/users', payload)
      return res.data.data
    },
    onSuccess: invalidate,
  })
}

export function useUserStatus() {
  const invalidate = useInvalidateUsers()
  return useMutation({
    mutationFn: async ({ id, is_active }: { id: number; is_active: boolean }) => (await http.patch<{ data: User }>(`/users/${id}/status`, { is_active })).data.data,
    onSuccess: invalidate,
  })
}

export function useSyncUserRoles() {
  const invalidate = useInvalidateUsers()
  return useMutation({
    mutationFn: async ({ id, roles }: { id: number; roles: string[] }) => (await http.put<{ data: User }>(`/users/${id}/roles`, { roles })).data.data,
    onSuccess: invalidate,
  })
}
