import { fetchCsrfCookie, http } from '@/lib/api'
import type { AuthUser } from '@/types/api'

export async function login(credentials: { email: string; password: string }): Promise<AuthUser> {
  await fetchCsrfCookie()
  const { data } = await http.post<{ data: { user: AuthUser } }>('/auth/login', credentials)
  return data.data.user
}

export async function logout(): Promise<void> {
  await http.post('/auth/logout')
}

export async function fetchMe(): Promise<AuthUser> {
  const { data } = await http.get<{ data: AuthUser }>('/auth/me')
  return data.data
}

export async function changePassword(values: { current_password: string; password: string; password_confirmation: string }): Promise<AuthUser> {
  const { data } = await http.put<{ data: AuthUser }>('/auth/password', values)
  return data.data
}
