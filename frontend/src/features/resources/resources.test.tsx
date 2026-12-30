import { describe, expect, it } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { API, authUser, server } from '@/test/server'
import { renderRoute } from '@/test/render'
import { formatSize, isHttpUrl, parseTags } from './logic'
import type { BankQuestion, ResourceOptions, ResourceRow, StudentResourceGroup } from './types'

const TEACHER = authUser(['dashboard.view', 'resources.use', 'evaluation.manage'])
const STUDENT = authUser(['dashboard.view', 'resources.view_own'])

const options: ResourceOptions = {
  subjects: [{ id: 1, name: 'Matemáticas' }], levels: [{ id: 6, name: 'Sexto' }], offerings: [{ id: 10, label: 'Matemáticas · 601', subject_id: 1, level_id: 6 }],
  visibility: [{ value: 'private', label: 'Solo yo' }, { value: 'area', label: 'Mi área' }, { value: 'institution', label: 'Toda la institución' }],
  accept: ['pdf', 'png'], max_kb: 20480, can: { curate: false, contribute: true },
}

const row = (over: Partial<ResourceRow> = {}): ResourceRow => ({
  id: 1, title: 'Guía de fracciones', description: 'Taller con ejercicios.', kind: 'file', format: 'document', file_name: 'guia.pdf', size: 120000, url: null,
  tags: ['fracciones'], competence: null, dba: null, visibility: 'institution', visibility_label: 'Toda la institución', subject: { id: 1, name: 'Matemáticas' }, level: { id: 6, name: 'Sexto' },
  owner: 'Paula Restrepo', is_mine: false, uses: 7, rating_avg: 4.5, rating_count: 2, my_rating: null, featured: true, removed: null, created_at: '2027-02-01T10:00:00Z',
  can: { edit: false, rate: true, curate: false, share: true }, ...over,
})

describe('Recursos', () => {
  it('ayudas de formato y validación', () => {
    expect(parseTags('Fracciones, fracciones , decimales,,')).toEqual(['Fracciones', 'decimales'])
    expect(isHttpUrl('https://www.youtube.com/watch?v=1')).toBe(true)
    expect(isHttpUrl('javascript:alert(1)')).toBe(false)
    expect(formatSize(120000)).toBe('117 KB')
    expect(formatSize(5 * 1024 * 1024)).toBe('5,0 MB')
  })

  it('la biblioteca lista recursos y valida el aporte antes de enviarlo', { timeout: 20000 }, async () => {
    let posted = false
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/resources/options`, () => HttpResponse.json({ data: options })),
      http.get(`${API}/resources`, () => HttpResponse.json({ data: { rows: [row()], total: 1, page: 1, last_page: 1 } })),
      http.post(`${API}/resources`, () => { posted = true; return HttpResponse.json({ data: row({ id: 2 }) }, { status: 201 }) }),
    )
    renderRoute('/recursos')
    const card = (await screen.findByRole('link', { name: 'Guía de fracciones' })).closest('li')!
    expect(within(card).getByText('Destacado')).toBeInTheDocument()
    expect(within(card).getByRole('img', { name: /4,5 de 5/ })).toBeInTheDocument()
    await userEvent.click(screen.getAllByRole('button', { name: /Aportar recurso/ })[0])
    await userEvent.click(screen.getByRole('radio', { name: 'Enlace' }))
    await userEvent.type(screen.getByLabelText('Título'), 'Video')
    await userEvent.type(screen.getByLabelText('Enlace'), 'ftp://x')
    await userEvent.click(screen.getByRole('button', { name: 'Publicar' }))
    expect(await screen.findByText(/enlace válido/)).toBeInTheDocument()
    expect(posted).toBe(false)
    await userEvent.clear(screen.getByLabelText('Enlace'))
    await userEvent.type(screen.getByLabelText('Enlace'), 'https://www.youtube.com/watch?v=1')
    await userEvent.click(screen.getByRole('button', { name: 'Publicar' }))
    await waitFor(() => expect(posted).toBe(true))
  })

  it('el banco de preguntas muestra la respuesta correcta', async () => {
    const q: BankQuestion = {
      id: 5, type: 'single', type_label: 'Selección múltiple', prompt: '¿Cuánto es 1/2 + 1/4?', options: [{ text: '3/4', correct: true }, { text: '2/6', correct: false }], accepted_answers: null,
      points: 1, topic: 'Fracciones', difficulty: 'easy', difficulty_label: 'Básica', visibility: 'area', subject: { id: 1, name: 'Matemáticas' }, level: null, owner: 'Paula', is_mine: false, uses: 3, removed: null,
      can: { edit: false, curate: false },
    }
    server.use(
      http.get(`${API}/auth/me`, () => HttpResponse.json({ data: TEACHER })),
      http.get(`${API}/resources/options`, () => HttpResponse.json({ data: options })),
      http.get(`${API}/resources/questions`, () => HttpResponse.json({ data: { rows: [q], total: 1, page: 1, last_page: 1, topics: ['Fracciones'] } })),
    )
    renderRoute('/recursos?vista=banco')
    expect(await screen.findByText('¿Cuánto es 1/2 + 1/4?')).toBeInTheDocument()
    expect(screen.getByText(/3\/4 ✓/)).toBeInTheDocument()
    expect(screen.getByText(/3 usos/)).toBeInTheDocument()
  })

  it('el estudiante ve lo que publicó su docente', async () => {
    const groups: StudentResourceGroup[] = [{ subject: 'Matemáticas', items: [{ share_id: 3, title: 'Guía de fracciones', description: null, kind: 'file', format: 'document', file_name: 'guia.pdf', size: 1000, url: null, note: 'Resolver antes del viernes', teacher: 'Paula Restrepo', at: '2027-02-01T10:00:00Z' }] }]
    server.use(http.get(`${API}/auth/me`, () => HttpResponse.json({ data: STUDENT })), http.get(`${API}/my-resources`, () => HttpResponse.json({ data: groups })))
    renderRoute('/mis-recursos')
    const section = await screen.findByRole('region', { name: 'Matemáticas' })
    expect(within(section).getByText('Resolver antes del viernes')).toBeInTheDocument()
    expect(within(section).getByRole('button', { name: /Descargar/ })).toBeInTheDocument()
  })
})
