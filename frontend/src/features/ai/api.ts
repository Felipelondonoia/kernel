import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { http } from '@/lib/api'
import { useAuth } from '@/features/auth/use-auth'
import type { AiDraft, AiFeature, AiSettings, AiStatus, AiTemplateInfo, AiUsage, EasyRead } from './types'

const get = async <T,>(url: string, params?: Record<string, unknown>) => (await http.get<{ data: T }>(url, { params })).data.data

/** Estado del motor de IA (solo para quien puede usarlo o administrarlo). */
export function useAiStatus() {
  const { canAny } = useAuth()
  return useQuery({ queryKey: ['ai', 'status'], queryFn: () => get<AiStatus>('/ai/status'), enabled: canAny(['ai.use', 'ai.usage']), staleTime: 60_000 })
}

/** Si la función está disponible para el usuario y, si no, por qué. `null` = sin permiso (no mostrar nada). */
export function useAiFeature(feature: AiFeature) {
  const { can } = useAuth()
  const status = useAiStatus()
  if (!can('ai.use')) return null
  const f = status.data?.features[feature]
  return { loading: status.isPending, available: !!f?.available, message: f?.message ?? null, simulated: !!status.data?.simulated }
}

/** Genera un borrador. Al terminar, refresca el consumo mensual. */
export function useAiGenerate<TIn, TOut>(url: (input: TIn) => string, body?: (input: TIn) => unknown) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (input: TIn) => (await http.post<{ data: AiDraft<TOut> }>(url(input), body ? body(input) : {})).data.data,
    onSettled: () => void qc.invalidateQueries({ queryKey: ['ai'] }),
  })
}

/** Registra si la persona usó o descartó el borrador (aprobación humana). No bloquea la interfaz. */
export function decideDraft(generationId: number, decision: 'accepted' | 'discarded') {
  void http.post(`/ai/generations/${generationId}/decision`, { decision }).catch(() => undefined)
}

export const saveEasyRead = async (piarId: number, data: EasyRead & { generation_id?: number | null }) =>
  (await http.put<{ message: string; data: { easy_read: EasyRead } }>(`/ai/piars/${piarId}/easy-read`, data)).data

export const useAiUsage = (f: { month?: string; feature?: string; page?: number }) =>
  useQuery({ queryKey: ['ai', 'usage', f], queryFn: () => get<AiUsage>('/ai/usage', f), placeholderData: keepPreviousData })

export const useAiSettings = () =>
  useQuery({ queryKey: ['ai', 'settings'], queryFn: () => get<{ settings: AiSettings; templates: AiTemplateInfo[]; status: AiStatus; can_manage: boolean }>('/ai/settings') })

export function useSaveAiSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (s: AiSettings) => (await http.put<{ message: string }>('/ai/settings', s)).data,
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['ai'] }),
  })
}
