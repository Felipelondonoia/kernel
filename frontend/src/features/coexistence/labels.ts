export const TYPE_SHORT: Record<number, string> = { 1: 'Tipo I', 2: 'Tipo II', 3: 'Tipo III' }

export const TYPE_HELP: Record<number, string> = {
  1: 'Conflictos manejados inadecuadamente y situaciones esporádicas que no generan daños al cuerpo o a la salud.',
  2: 'Agresión escolar, acoso escolar (bullying) o ciberacoso repetido o sistemático, o que causa daños al cuerpo o a la salud sin incapacidad.',
  3: 'Agresiones que sean presuntos delitos contra la libertad, integridad y formación sexual, u otros delitos de la ley penal colombiana.',
}

export function formatDate(iso: string, withTime = false) {
  const d = new Date(iso.length === 10 ? `${iso}T12:00:00` : iso)
  return d.toLocaleString('es-CO', withTime ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' })
}
