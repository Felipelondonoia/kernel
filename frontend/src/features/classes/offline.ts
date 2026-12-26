import { ApiError, http } from '@/lib/api'
import type { ClassSessionDetail, NoteInput } from './types'

/**
 * Modo sin conexión de «Mis clases».
 *
 *  - Bandeja de salida en localStorage: asistencia (una por clase, la última gana) y novedades
 *    (cada una con su client_uuid, así el servidor no las duplica al reenviarlas).
 *  - Copia local de la última versión de cada clase abierta, para poder seguir trabajando sin red.
 *  - La bandeja se asocia al usuario: solo se envía con la misma cuenta.
 */
const OUTBOX = 'kernel.classes.outbox'
const CACHE = 'kernel.classes.session.'

export interface AttendanceBody {
  records: { sse_id: number; status: string; note?: string | null }[]
  reason?: string | null
}

export type OutboxItem =
  | { id: string; userId: number; kind: 'attendance'; sessionId: number; body: AttendanceBody; queuedAt: string }
  | { id: string; userId: number; kind: 'note'; sessionId: number; body: NoteInput; queuedAt: string }

/** UUID v4; crypto.randomUUID solo existe en contextos seguros (https o localhost). */
export function uuid(): string {
  const c: Crypto = globalThis.crypto
  if (typeof c.randomUUID === 'function' && globalThis.isSecureContext !== false) return c.randomUUID()
  const b = c.getRandomValues(new Uint8Array(16))
  b[6] = (b[6] & 0x0f) | 0x40
  b[8] = (b[8] & 0x3f) | 0x80
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`
}

const listeners = new Set<() => void>()
let snapshot: OutboxItem[] | null = null

function read(): OutboxItem[] {
  if (snapshot) return snapshot
  try {
    snapshot = JSON.parse(localStorage.getItem(OUTBOX) ?? '[]') as OutboxItem[]
  } catch {
    snapshot = []
  }
  return snapshot
}

function write(items: OutboxItem[]) {
  snapshot = items
  localStorage.setItem(OUTBOX, JSON.stringify(items))
  listeners.forEach((l) => l())
}

export const outbox = {
  subscribe(l: () => void) {
    listeners.add(l)
    return () => {
      listeners.delete(l)
    }
  },
  items: read,
  forSession: (sessionId: number) => read().filter((i) => i.sessionId === sessionId),
  queueAttendance(userId: number, sessionId: number, body: AttendanceBody) {
    const rest = read().filter((i) => !(i.kind === 'attendance' && i.sessionId === sessionId))
    write([...rest, { id: uuid(), userId, kind: 'attendance', sessionId, body, queuedAt: new Date().toISOString() }])
  },
  queueNote(userId: number, sessionId: number, body: NoteInput) {
    write([...read(), { id: body.client_uuid, userId, kind: 'note', sessionId, body, queuedAt: new Date().toISOString() }])
  },
  remove(id: string) {
    write(read().filter((i) => i.id !== id))
  },
  clear() {
    write([])
  },
}

// Otra pestaña modificó la bandeja: se vuelve a leer.
if (typeof window !== 'undefined') {
  window.addEventListener('storage', (e) => {
    if (e.key === OUTBOX || e.key === null) {
      snapshot = null
      listeners.forEach((l) => l())
    }
  })
}

export const isNetworkError = (e: unknown) => e instanceof ApiError && e.status === 0

export interface FlushResult {
  sent: number
  failed: { item: OutboxItem; message: string }[]
  remaining: number
}

let flushing: Promise<FlushResult> | null = null

/** Envía en orden lo pendiente del usuario. Se detiene al primer error de red. */
export function flushOutbox(userId: number): Promise<FlushResult> {
  flushing ??= (async () => {
    const result: FlushResult = { sent: 0, failed: [], remaining: 0 }
    for (const item of read().filter((i) => i.userId === userId)) {
      try {
        if (item.kind === 'attendance') await http.put(`/class-sessions/${item.sessionId}/attendance`, item.body)
        else await http.post(`/class-sessions/${item.sessionId}/notes`, item.body)
        outbox.remove(item.id)
        result.sent++
      } catch (e) {
        if (isNetworkError(e)) break
        // Rechazo del servidor (p. ej. el corte se cerró): no se reintenta, se informa.
        outbox.remove(item.id)
        result.failed.push({ item, message: e instanceof Error ? e.message : 'Error al sincronizar.' })
      }
    }
    result.remaining = read().filter((i) => i.userId === userId).length
    return result
  })().finally(() => {
    flushing = null
  })
  return flushing
}

export function cacheSession(detail: ClassSessionDetail) {
  try {
    localStorage.setItem(CACHE + detail.id, JSON.stringify({ savedAt: Date.now(), detail }))
  } catch {
    // Almacenamiento lleno: la copia local es opcional.
  }
}

export function cachedSession(id: number): ClassSessionDetail | undefined {
  try {
    const raw = localStorage.getItem(CACHE + id)
    return raw ? (JSON.parse(raw) as { detail: ClassSessionDetail }).detail : undefined
  } catch {
    return undefined
  }
}

/** Al cerrar sesión se borran las copias locales con datos de estudiantes (Ley 1581). */
export function clearSessionCache() {
  Object.keys(localStorage)
    .filter((k) => k.startsWith(CACHE))
    .forEach((k) => localStorage.removeItem(k))
}
