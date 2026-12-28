import type { EasyRead, MinutesDraft } from './types'

/** Une el borrador del acta en un texto editable. */
export function minutesText(d: MinutesDraft, header: string): string {
  const parts = [header, '', d.introduction, '', 'Análisis general', d.general_analysis]
  if (d.cases.length) {
    parts.push('', 'Casos analizados')
    d.cases.forEach((c, i) => parts.push(`${i + 1}. ${c.student}. ${c.situation} Recomendación: ${c.recommendation}`))
  }
  if (d.commitments.length) {
    parts.push('', 'Compromisos')
    d.commitments.forEach((c) => parts.push(`- ${c}`))
  }
  parts.push('', d.closing)
  return parts.join('\n').replace(/\n{3,}/g, '\n\n').trim()
}

export const LISTS = [
  ['school_actions', 'Lo que hará el colegio'],
  ['family_actions', 'Lo que haremos en casa'],
  ['student_actions', 'Lo que haré yo'],
] as const

export type ListKey = (typeof LISTS)[number][0]

export function easyReadText(e: EasyRead): string {
  return [e.summary, ...LISTS.flatMap(([k, label]) => (e[k].length ? [`${label}: ${e[k].join('. ')}.`] : []))].join(' ')
}

