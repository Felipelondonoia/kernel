import type { Audience } from './types'

export type Scope = 'all' | 'levels' | 'groups'

export function scopeOf(a: Audience): Scope {
  return a.group_ids?.length ? 'groups' : a.level_ids?.length ? 'levels' : 'all'
}

/** Público listo para enviar según el alcance elegido. */
export function audienceFor(a: Audience, scope: Scope, full: boolean): Audience {
  const s = full ? scope : 'groups'
  return { targets: a.targets, level_ids: s === 'levels' ? a.level_ids ?? [] : [], group_ids: s === 'groups' ? a.group_ids ?? [] : [] }
}
