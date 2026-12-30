import { AudioLines, FileSpreadsheet, FileText, Image, Link2, Presentation, Video, type LucideIcon } from 'lucide-react'
import type { Difficulty, QuestionType, ResourceFormat, Visibility } from './types'

export const FORMAT: Record<ResourceFormat, { label: string; icon: LucideIcon }> = {
  document: { label: 'Documento', icon: FileText },
  presentation: { label: 'Presentación', icon: Presentation },
  spreadsheet: { label: 'Hoja de cálculo', icon: FileSpreadsheet },
  image: { label: 'Imagen', icon: Image },
  audio: { label: 'Audio', icon: AudioLines },
  video: { label: 'Video', icon: Video },
  link: { label: 'Enlace', icon: Link2 },
}

export const VISIBILITY: Record<Visibility, { label: string; hint: string }> = {
  private: { label: 'Solo yo', hint: 'Nadie más lo ve en la biblioteca.' },
  area: { label: 'Mi área', hint: 'Lo ven los docentes de la misma área de la asignatura.' },
  institution: { label: 'Toda la institución', hint: 'Lo ven todos los docentes del colegio.' },
}

export const QUESTION_TYPE: Record<QuestionType, string> = { single: 'Selección múltiple', true_false: 'Verdadero o falso', short: 'Respuesta corta' }
export const DIFFICULTY: Record<Difficulty, string> = { easy: 'Básica', medium: 'Media', hard: 'Avanzada' }

export function formatSize(bytes: number | null): string {
  if (!bytes) return ''
  if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`
  return `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB`
}

/** Lista de temas a partir de un texto separado por comas. */
export function parseTags(text: string): string[] {
  const seen = new Set<string>()
  return text.split(',').map((t) => t.trim().slice(0, 40)).filter((t) => {
    const k = t.toLowerCase()
    if (!t || seen.has(k)) return false
    seen.add(k)
    return true
  }).slice(0, 8)
}

export function isHttpUrl(url: string): boolean {
  try {
    const u = new URL(url.trim())
    return u.protocol === 'https:' || u.protocol === 'http:'
  } catch {
    return false
  }
}

export function formatDay(iso: string | null): string {
  return iso ? new Date(iso).toLocaleDateString('es-CO', { day: 'numeric', month: 'short', year: 'numeric' }) : ''
}
