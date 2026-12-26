import type { AttendanceStatus, SessionStudent } from './types'

/** Resultado de interpretar una frase dictada o escrita: «Valentina llegó tarde y sin tarea». */
export interface ParsedPhrase {
  student: SessionStudent | null
  /** Estudiantes empatados cuando el nombre no basta para decidir. */
  candidates: SessionStudent[]
  status: AttendanceStatus | null
  noteTypes: string[]
}

export const normalize = (s: string) =>
  s
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^a-z0-9ñ\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

const STATUS_PATTERNS: [AttendanceStatus, RegExp][] = [
  ['absent', /\b(no vino|no asistio|no llego|ausente|falto|inasistencia)\b/],
  ['excused', /\b(excusa|excusado|excusada|incapacidad|permiso)\b/],
  ['late', /\b(llego tarde|tarde|retardo|retrasado|retrasada)\b/],
  ['present', /\b(presente|si vino|si llego)\b/],
]

const NOTE_PATTERNS: [string, RegExp][] = [
  ['sin_tarea', /\b(sin (la )?tarea|no (trajo|hizo|entrego) (la )?tarea)\b/],
  ['sin_materiales', /\b(sin (los )?materiales|no trajo (los )?materiales|sin (el )?cuaderno|no trajo (el )?cuaderno)\b/],
  ['sin_uniforme', /\b(sin (el )?uniforme|no trajo (el )?uniforme)\b/],
  ['participacion', /\b(participo|participacion|participando|excelente trabajo|muy bien)\b/],
  ['indisciplina', /\b(interrump\w*|indisciplina|celular|desorden|molest\w*|pelea\w*)\b/],
  ['salida', /\b(salio|enfermeria|bano|coordinacion)\b/],
]

/** Palabras del nombre (sin conectores) para buscar al estudiante en la frase. */
function nameTokens(s: SessionStudent): string[] {
  const [last, first] = s.student.name.split(',')
  return normalize(`${first ?? ''} ${last ?? ''}`)
    .split(' ')
    .filter((t) => t.length > 2 && !['del', 'las', 'los'].includes(t))
}

export function parsePhrase(text: string, roster: SessionStudent[]): ParsedPhrase {
  const t = normalize(text)
  const words = new Set(t.split(' '))
  let best = 0
  let candidates: SessionStudent[] = []
  for (const s of roster) {
    const tokens = nameTokens(s)
    const score = tokens.filter((tok) => words.has(tok)).length
    if (score === 0) continue
    if (score > best) {
      best = score
      candidates = [s]
    } else if (score === best) {
      candidates.push(s)
    }
  }
  const status = STATUS_PATTERNS.find(([, re]) => re.test(t))?.[0] ?? null
  const noteTypes = NOTE_PATTERNS.filter(([, re]) => re.test(t)).map(([k]) => k)
  return { student: candidates.length === 1 ? candidates[0] : null, candidates: candidates.length > 1 ? candidates : [], status, noteTypes }
}

// ------------------------------------------------------------- Dictado del navegador

interface RecognitionLike {
  lang: string
  interimResults: boolean
  maxAlternatives: number
  start: () => void
  stop: () => void
  onresult: ((e: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void) | null
  onerror: ((e: { error: string }) => void) | null
  onend: (() => void) | null
}

type RecognitionCtor = new () => RecognitionLike

/** Reconocimiento de voz del navegador (Chrome, Edge, Safari). Devuelve null si no existe. */
export function speechRecognition(): RecognitionCtor | null {
  if (typeof window === 'undefined') return null
  const w = window as unknown as { SpeechRecognition?: RecognitionCtor; webkitSpeechRecognition?: RecognitionCtor }
  return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null
}
