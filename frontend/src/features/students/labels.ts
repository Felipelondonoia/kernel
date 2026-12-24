export const DOCUMENT_TYPES: Record<string, string> = {
  TI: 'Tarjeta de identidad',
  RC: 'Registro civil',
  CC: 'Cédula de ciudadanía',
  CE: 'Cédula de extranjería',
  PA: 'Pasaporte',
  PPT: 'Permiso por protección temporal',
}

export const GUARDIAN_DOCUMENT_TYPES = ['CC', 'CE', 'PA', 'PPT', 'TI']

export const RELATIONSHIPS: Record<string, string> = {
  madre: 'Madre', padre: 'Padre', abuela: 'Abuela', abuelo: 'Abuelo', tia: 'Tía', tio: 'Tío',
  hermana: 'Hermana', hermano: 'Hermano', madrastra: 'Madrastra', padrastro: 'Padrastro', tutor_legal: 'Tutor legal', otro: 'Otro',
}

export const STATUS_LABELS: Record<string, string> = { active: 'Activo', withdrawn: 'Retirado', graduated: 'Graduado', inactive: 'Inactivo' }

export const SEX_LABELS: Record<string, string> = { F: 'Femenino', M: 'Masculino', X: 'No binario / otro' }

export const OBSERVATION_TYPES: Record<string, string> = { academica: 'Académica', convivencia: 'Convivencia', positiva: 'Positiva', general: 'General' }

export const ETHNIC_GROUPS: Record<string, string> = {
  ninguno: 'Ninguno', indigena: 'Indígena', afrocolombiano: 'Afrocolombiano', raizal: 'Raizal', palenquero: 'Palenquero', rrom: 'Rrom (gitano)',
}

export const BLOOD_TYPES = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-']

export function statusVariant(status: string): 'success' | 'secondary' | 'destructive' | 'outline' {
  return status === 'active' ? 'success' : status === 'withdrawn' ? 'destructive' : status === 'graduated' ? 'outline' : 'secondary'
}
