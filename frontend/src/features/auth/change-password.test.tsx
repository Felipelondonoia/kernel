import { describe, expect, it } from 'vitest'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { changePasswordSchema } from './schemas'

const DASH = http.get(`${API}/dashboard/summary`, () => HttpResponse.json({ data: { filters: { from: '2026-11-04', to: '2026-11-17' }, generated_at: new Date().toISOString(), widgets: [] } }))

describe('Cambio de contraseña', () => {
  it('aplica la misma política que el servidor', () => {
    const base = { current_password: 'Temporal123' }
    expect(changePasswordSchema.safeParse({ ...base, password: 'corta1A', password_confirmation: 'corta1A' }).success).toBe(false)
    expect(changePasswordSchema.safeParse({ ...base, password: 'sinnumeroXyz', password_confirmation: 'sinnumeroXyz' }).success).toBe(false)
    expect(changePasswordSchema.safeParse({ ...base, password: 'NuevaClave2027', password_confirmation: 'Otra' }).success).toBe(false)
    expect(changePasswordSchema.safeParse({ ...base, password: 'Temporal123', password_confirmation: 'Temporal123' }).success).toBe(false)
    expect(changePasswordSchema.safeParse({ ...base, password: 'NuevaClave2027', password_confirmation: 'NuevaClave2027' }).success).toBe(true)
  })

  it('con contraseña temporal obliga a crear una propia antes de entrar', async () => {
    let me = authUser(['dashboard.view'], { name: 'Diana Villegas', must_change_password: true })
    let sent: Record<string, unknown> | null = null
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: me })),
      http.put(`${API}/auth/password`, async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>
        if (sent.current_password !== 'Temporal123') return HttpResponse.json({ message: 'Datos inválidos.', code: 'validation_error', errors: { current_password: ['La contraseña actual no es correcta.'] } }, { status: 422 })
        me = { ...me, must_change_password: false }
        return HttpResponse.json({ data: me })
      }),
      DASH,
    )
    const user = userEvent.setup()
    const { router } = renderRoute('/dashboard')
    expect(await screen.findByText('Cree su contraseña')).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/cambiar-contrasena')

    await user.type(screen.getByLabelText('Contraseña temporal'), 'Equivocada1')
    await user.type(screen.getByLabelText('Nueva contraseña'), 'NuevaClave2027')
    expect(screen.getByText('Al menos 10 caracteres').textContent).toContain('(cumple)')
    await user.type(screen.getByLabelText('Confirme la nueva contraseña'), 'NuevaClave2027')
    await user.click(screen.getByRole('button', { name: /Guardar la contraseña/ }))
    expect(await screen.findByText('La contraseña actual no es correcta.')).toBeInTheDocument()

    await user.clear(screen.getByLabelText('Contraseña temporal'))
    await user.type(screen.getByLabelText('Contraseña temporal'), 'Temporal123')
    await user.click(screen.getByRole('button', { name: /Guardar la contraseña/ }))
    await waitFor(() => expect(router.state.location.pathname).toBe('/dashboard'))
    expect(sent).toEqual({ current_password: 'Temporal123', password: 'NuevaClave2027', password_confirmation: 'NuevaClave2027' })
  }, 20000)

  it('se abre desde el menú de usuario', async () => {
    server.use(http.get(`${API}/auth/me`, () => HttpResponse.json({ data: authUser(['dashboard.view']) })), DASH)
    const user = userEvent.setup()
    const { router } = renderRoute('/dashboard')
    await user.click(await screen.findByRole('button', { name: 'Menú de usuario' }))
    await user.click(await screen.findByRole('menuitem', { name: 'Cambiar contraseña' }))
    expect(await screen.findByText('Cambiar contraseña', { selector: '[data-slot=card-title]' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/cambiar-contrasena')
    expect(screen.getByLabelText('Contraseña actual')).toBeInTheDocument()
  }, 20000)
})
