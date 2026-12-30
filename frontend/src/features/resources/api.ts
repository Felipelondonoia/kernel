import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import type { QuizQuestion } from '@/features/evaluation/types'
import type { BankQuestion, Page, ResourceDetail, ResourceOptions, ResourceRow, StudentResourceGroup } from './types'

export type LibraryFilters = { search?: string; subject_id?: string; level_id?: string; kind?: string; sort?: string; scope?: string; page?: number }
export type BankFilters = { search?: string; subject_id?: string; level_id?: string; type?: string; difficulty?: string; scope?: string; page?: number }

const clean = (f: Record<string, unknown>) => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== undefined && v !== null && v !== 'all'))

export function useResourceOptions(enabled = true) {
  return useQuery({
    queryKey: ['resources', 'options'],
    queryFn: async () => (await http.get<{ data: ResourceOptions }>('/resources/options')).data.data,
    staleTime: 5 * 60_000,
    enabled,
  })
}

export function useLibrary(filters: LibraryFilters, enabled = true) {
  return useQuery({
    queryKey: ['resources', 'library', filters],
    queryFn: async () => (await http.get<{ data: Page<ResourceRow> }>('/resources', { params: clean({ ...filters, scope: filters.scope === 'all' ? undefined : filters.scope }) })).data.data,
    placeholderData: keepPreviousData,
    enabled,
  })
}

export function useResource(id: number) {
  return useQuery({
    queryKey: ['resources', 'detail', id],
    queryFn: async () => (await http.get<{ data: ResourceDetail }>(`/resources/${id}`)).data.data,
    enabled: id > 0,
  })
}

export function useResourceActions() {
  const qc = useQueryClient()
  const refresh = (d?: ResourceDetail) => {
    if (d) qc.setQueryData(['resources', 'detail', d.id], d)
    qc.invalidateQueries({ queryKey: ['resources', 'library'] })
    qc.invalidateQueries({ queryKey: ['resources', 'suggestions'] })
  }
  const post = (url: string) => async (body?: unknown) => (await http.post<{ data: ResourceDetail }>(url, body)).data.data
  return {
    create: useMutation({ mutationFn: async (form: FormData) => (await http.post<{ data: ResourceDetail }>('/resources', form)).data.data, onSuccess: refresh }),
    update: useMutation({ mutationFn: async ({ id, form }: { id: number; form: FormData }) => (await http.post<{ data: ResourceDetail }>(`/resources/${id}`, form)).data.data, onSuccess: refresh }),
    remove: useMutation({ mutationFn: async (id: number) => http.delete(`/resources/${id}`), onSuccess: () => refresh() }),
    rate: useMutation({ mutationFn: ({ id, stars, comment }: { id: number; stars: number; comment: string | null }) => post(`/resources/${id}/rate`)({ stars, comment }), onSuccess: refresh }),
    feature: useMutation({ mutationFn: ({ id, featured }: { id: number; featured: boolean }) => post(`/resources/${id}/feature`)({ featured }), onSuccess: refresh }),
    retire: useMutation({ mutationFn: ({ id, reason }: { id: number; reason: string }) => post(`/resources/${id}/remove`)({ reason }), onSuccess: refresh }),
    restore: useMutation({ mutationFn: (id: number) => post(`/resources/${id}/restore`)(), onSuccess: refresh }),
    share: useMutation({ mutationFn: ({ id, offering, note }: { id: number; offering: number; note: string | null }) => post(`/resources/${id}/share`)({ subject_offering_id: offering, note }), onSuccess: refresh }),
    unshare: useMutation({
      mutationFn: async ({ shareId }: { shareId: number; resourceId: number }) => http.delete(`/resources/shares/${shareId}`),
      onSuccess: (_r, v) => qc.invalidateQueries({ queryKey: ['resources', 'detail', v.resourceId] }),
    }),
  }
}

export async function openResource(r: Pick<ResourceRow, 'id' | 'kind' | 'file_name'>) {
  if (r.kind === 'link') {
    const win = window.open('', '_blank', 'noopener')
    const url = (await http.post<{ data: { url: string } }>(`/resources/${r.id}/open`)).data.data.url
    if (win) win.location.href = url
    else window.open(url, '_blank', 'noopener')
    return
  }
  await download(`/resources/${r.id}/download`, r.file_name ?? 'recurso')
}

export const downloadShared = (shareId: number, fileName: string) => download(`/my-resources/${shareId}/download`, fileName)

async function download(url: string, fileName: string) {
  const res = await http.get(url, { responseType: 'blob' })
  const href = URL.createObjectURL(res.data as Blob)
  const a = document.createElement('a')
  a.href = href
  a.download = fileName
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}

// ── Planeación ───────────────────────────────────────────────────────────

export function useSuggestions(offeringId: number, enabled: boolean) {
  return useQuery({
    queryKey: ['resources', 'suggestions', offeringId],
    queryFn: async () => (await http.get<{ data: ResourceRow[] }>(`/resources/suggestions/${offeringId}`)).data.data,
    enabled: enabled && offeringId > 0,
  })
}

export function useUnitResources() {
  const qc = useQueryClient()
  const done = () => qc.invalidateQueries({ queryKey: ['planning', 'plan'] })
  return {
    attach: useMutation({ mutationFn: ({ unitId, resourceId }: { unitId: number; resourceId: number }) => http.post(`/resources/units/${unitId}`, { resource_id: resourceId }), onSuccess: done }),
    detach: useMutation({ mutationFn: ({ unitId, resourceId }: { unitId: number; resourceId: number }) => http.delete(`/resources/units/${unitId}/${resourceId}`), onSuccess: done }),
  }
}

// ── Estudiantes ──────────────────────────────────────────────────────────

export function useMyResources() {
  return useQuery({ queryKey: ['my-resources'], queryFn: async () => (await http.get<{ data: StudentResourceGroup[] }>('/my-resources')).data.data })
}

// ── Banco de preguntas ───────────────────────────────────────────────────

export function useBank(filters: BankFilters, enabled = true) {
  return useQuery({
    queryKey: ['resources', 'bank', filters],
    queryFn: async () => (await http.get<{ data: Page<BankQuestion> & { topics: string[] } }>('/resources/questions', { params: clean({ ...filters, scope: filters.scope === 'all' ? undefined : filters.scope }) })).data.data,
    placeholderData: keepPreviousData,
    enabled,
  })
}

export type BankInput = Pick<BankQuestion, 'type' | 'prompt' | 'points' | 'options' | 'accepted_answers' | 'topic' | 'difficulty' | 'visibility'> & { subject_id: number | null; academic_level_id: number | null }

export function useBankActions() {
  const qc = useQueryClient()
  const refresh = () => qc.invalidateQueries({ queryKey: ['resources', 'bank'] })
  return {
    create: useMutation({ mutationFn: async (b: BankInput) => (await http.post<{ data: BankQuestion }>('/resources/questions', b)).data.data, onSuccess: refresh }),
    update: useMutation({ mutationFn: async ({ id, ...b }: BankInput & { id: number }) => (await http.put<{ data: BankQuestion }>(`/resources/questions/${id}`, b)).data.data, onSuccess: refresh }),
    remove: useMutation({ mutationFn: async (id: number) => http.delete(`/resources/questions/${id}`), onSuccess: refresh }),
    retire: useMutation({ mutationFn: async ({ id, reason }: { id: number; reason: string }) => http.post(`/resources/questions/${id}/remove`, { reason }), onSuccess: refresh }),
    restore: useMutation({ mutationFn: async (id: number) => http.post(`/resources/questions/${id}/restore`), onSuccess: refresh }),
    pick: useMutation({ mutationFn: async (ids: number[]) => (await http.post<{ data: QuizQuestion[] }>('/resources/questions/pick', { ids })).data.data, onSuccess: refresh }),
    importQuiz: useMutation({
      mutationFn: async ({ assessmentId, ...b }: { assessmentId: number; visibility: string; difficulty: string; topic: string | null }) =>
        (await http.post<{ data: { added: number; skipped: number } }>(`/resources/questions/from-quiz/${assessmentId}`, b)).data.data,
      onSuccess: refresh,
    }),
  }
}
