export const TEMPLATE_COLUMNS = [
  'tipo_documento', 'numero_documento', 'primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido', 'fecha_nacimiento', 'sexo', 'codigo', 'grupo',
  'direccion', 'ciudad', 'acudiente_tipo_documento', 'acudiente_documento', 'acudiente_nombres', 'acudiente_apellidos', 'acudiente_parentesco', 'acudiente_celular', 'acudiente_correo',
]

/** Plantilla con una fila de ejemplo ficticia; `;` para que Excel en español la abra en columnas. */
export function buildTemplate(): string {
  const example = ['TI', '1000000001', 'Nombre', '', 'Apellido', 'Ejemplo', '15/03/2014', 'F', '', '601', 'Calle 1 # 2-3', 'Ciudad', 'CC', '1000000002', 'Nombre Acudiente', 'Apellido', 'madre', '3000000000', 'acudiente@correo.test']
  return '\uFEFF' + TEMPLATE_COLUMNS.join(';') + '\n' + example.join(';') + '\n'
}

