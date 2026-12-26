import { http, HttpResponse } from 'msw'
import { setupServer } from 'msw/node'
import type { AuthUser } from '@/types/api'

export const API = 'http://localhost:3000/api/v1'

export function authUser(permissions: string[], overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 1,
    name: 'Usuario Prueba',
    email: 'prueba@sige.test',
    must_change_password: false,
    last_login_at: null,
    institution: { id: 1, name: 'Institución Ficticia', institution_type: 'school', primary_color: null, secondary_color: null },
    person: null,
    teacher_id: null,
    roles: [{ id: 6, name: 'docente', display_name: 'Docente' }],
    permissions,
    ...overrides,
  }
}

export const server = setupServer(
  http.get('http://localhost:3000/sanctum/csrf-cookie', () => new HttpResponse(null, { status: 204 })),
  // La barra superior consulta los contadores de avisos en todas las pantallas.
  http.get(`${API}/communication/counters`, () => HttpResponse.json({ data: { notifications: 0, messages: 0, announcements: 0 } })),
)
