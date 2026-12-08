import { describe, expect, it } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'

describe('autenticación y rutas protegidas', () => {
  it('redirige a /login cuando no hay sesión', async () => {
    server.use(http.get(`${API}/auth/me`, () => HttpResponse.json({ message: 'No autenticado.', code: 'unauthenticated' }, { status: 401 })))
    const { router } = renderRoute('/usuarios')
    expect(await screen.findByRole('button', { name: 'Ingresar' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/login')
  })

  it('valida el formulario en el cliente antes de llamar a la API', async () => {
    server.use(http.get(`${API}/auth/me`, () => HttpResponse.json({ code: 'unauthenticated' }, { status: 401 })))
    renderRoute('/login')
    await userEvent.click(await screen.findByRole('button', { name: 'Ingresar' }))
    expect(await screen.findByText('Ingrese un correo válido.')).toBeInTheDocument()
    expect(screen.getByText('Ingrese su contraseña.')).toBeInTheDocument()
  })

  it('muestra el error del backend ante credenciales inválidas', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ code: 'unauthenticated' }, { status: 401 })),
      http.post(`${API}/auth/login`, () =>
        HttpResponse.json({ message: 'Los datos enviados no son válidos.', code: 'validation_error', errors: { email: ['Las credenciales no son válidas.'] } }, { status: 422 }),
      ),
    )
    renderRoute('/login')
    await userEvent.type(await screen.findByLabelText('Correo electrónico'), 'docente@sige.test')
    await userEvent.type(screen.getByLabelText('Contraseña'), 'incorrecta')
    await userEvent.click(screen.getByRole('button', { name: 'Ingresar' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Las credenciales no son válidas.')
  })

  it('tras iniciar sesión navega al dashboard', async () => {
    const me = authUser(['dashboard.view'])
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ code: 'unauthenticated' }, { status: 401 })),
      http.post(`${API}/auth/login`, () => HttpResponse.json({ data: { user: me, token: null } })),
      http.get(`${API}/dashboard/summary`, () =>
        HttpResponse.json({ data: { filters: { from: '2026-11-04', to: '2026-11-17' }, generated_at: new Date().toISOString(), widgets: [{ key: 'my_account', type: 'list', title: 'Mi cuenta', items: [{ label: 'Roles', value: 'Docente' }] }] } }),
      ),
    )
    const { router } = renderRoute('/login')
    await userEvent.type(await screen.findByLabelText('Correo electrónico'), 'docente@sige.test')
    await userEvent.type(screen.getByLabelText('Contraseña'), 'Password1234')
    await userEvent.click(screen.getByRole('button', { name: 'Ingresar' }))
    expect(await screen.findByText('Mi cuenta')).toBeInTheDocument()
    await waitFor(() => expect(router.state.location.pathname).toBe('/dashboard'))
  })
})

describe('menú y autorización por permisos', () => {
  it('el docente no ve opciones administrativas y recibe 403 al forzar la URL', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'attendance.create']) })),
    )
    renderRoute('/usuarios')
    expect(await screen.findByText('Acceso no autorizado')).toBeInTheDocument()
    const nav = screen.getAllByRole('navigation', { name: 'Menú principal' })[0]
    expect(nav).toHaveTextContent('Dashboard')
    expect(nav).not.toHaveTextContent('Usuarios')
    expect(nav).not.toHaveTextContent('Auditoría')
  })

  it('el administrador ve la gestión de usuarios con datos de la API', async () => {
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view', 'users.view', 'users.create', 'roles.view'], { roles: [{ id: 2, name: 'administrador_institucional', display_name: 'Administrador institucional' }] }) })),
      http.get(`${API}/roles`, () => HttpResponse.json({ data: [] })),
      http.get(`${API}/users`, () =>
        HttpResponse.json({
          data: [{ id: 5, name: 'Docente Ficticio', email: 'ficticio@sige.test', is_active: true, must_change_password: false, institution_id: 1, person_id: null, last_login_at: null, created_at: '2026-11-01T00:00:00Z', roles: [{ id: 6, name: 'docente', display_name: 'Docente' }] }],
          meta: { current_page: 1, last_page: 1, per_page: 15, total: 1, from: 1, to: 1 },
        }),
      ),
    )
    renderRoute('/usuarios')
    expect(await screen.findByText('Docente Ficticio')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Nuevo usuario/ })).toBeInTheDocument()
    await waitFor(() => expect(screen.getAllByRole('navigation', { name: 'Menú principal' })[0]).toHaveTextContent('Usuarios'))
  })
})

describe('cierre de sesión', () => {
  it('vuelve al formulario de ingreso y no conserva datos del usuario anterior', async () => {
    let loggedIn = true
    server.use(
      http.get(`${API}/auth/me`, () =>
        loggedIn ? HttpResponse.json({ data: authUser(['dashboard.view'], { name: 'Persona Saliente' }) }) : HttpResponse.json({ code: 'unauthenticated' }, { status: 401 }),
      ),
      http.post(`${API}/auth/logout`, () => {
        loggedIn = false
        return HttpResponse.json({ data: { message: 'Sesión cerrada.' } })
      }),
      http.get(`${API}/dashboard/summary`, () =>
        HttpResponse.json({ data: { filters: { from: '2026-11-04', to: '2026-11-17' }, generated_at: new Date().toISOString(), widgets: [] } }),
      ),
    )
    const { router } = renderRoute('/dashboard')
    await screen.findByText('Persona Saliente')
    await userEvent.click(await screen.findByRole('button', { name: 'Menú de usuario' }))
    await userEvent.click(await screen.findByRole('menuitem', { name: 'Cerrar sesión' }))
    expect(await screen.findByRole('button', { name: 'Ingresar' })).toBeInTheDocument()
    await waitFor(() => expect(router.state.location.pathname).toBe('/login'))
    expect(screen.queryByText('Persona Saliente')).not.toBeInTheDocument()
    // Tras un cierre explícito no se conserva la ruta anterior para el siguiente usuario.
    expect((router.state.location.state as { from?: string } | null)?.from).toBeUndefined()
  })
})
