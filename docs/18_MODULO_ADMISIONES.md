# Módulo Admisiones y matrícula

Matrícula del **año lectivo siguiente**: los estudiantes antiguos renuevan y los aspirantes nuevos se pre-inscriben en línea. El año en curso no cambia mientras dura el proceso: el año siguiente se mantiene en estado *planeación* hasta que el colegio lo inicie.

Menú: **Admisiones y matrícula** (`/matricula`) para secretaría, coordinación, rectoría y orientación; **Renovar matrícula** (`/renovar-matricula`) para las familias. El formulario público es `/inscripciones/{código de la institución}` (en la demo, `/inscripciones/DEMO`).

## 1. Preparar el año siguiente

En *Configuración → Preparar el año*, coordinación o rectoría copian del año en curso:

- los grupos, con su grado, sede, jornada y cupo;
- las asignaturas de cada grupo, con su intensidad horaria;
- opcionalmente, los docentes y los directores de grupo;
- los cortes de evaluación, corridos al mismo día de la semana del año nuevo.

La copia no duplica lo que ya existe: se puede repetir para completar lo que falte. Después se ajusta en Estructura académica (por ejemplo, abrir un grupo más).

## 2. Renovación de antiguos

1. **Generar la renovación** (secretaría o coordinación) después de la comisión de evaluación. Para cada estudiante, toma la decisión de la comisión (módulo Analítica):
   - *Promovido*: pasa al grado siguiente.
   - *No promovido*: repite el grado.
   - *Pendiente de nivelación*: coordinación debe resolverlo (promovido o no) antes de matricular.
   - *Bachiller*: los de undécimo promovidos se gradúan y no renuevan.
   
   Se puede volver a generar: actualiza lo que no esté resuelto ni matriculado. Las familias reciben un aviso en la campana.
2. **La familia responde** desde el celular, en *Renovar matrícula*: confirma que continúa y actualiza la dirección, la EPS y sus datos de contacto, o informa que no continúa y por qué. Solo ve a sus hijos.
3. Si la familia responde por otro medio, **secretaría registra la respuesta** en su nombre.
4. **Secretaría matricula por lotes**: selecciona los confirmados y matricula. El grupo se asigna automáticamente (el mismo grupo del año anterior en el grado siguiente, por ejemplo 601 → 701, si tiene cupo; si no, el de más cupo), o secretaría elige uno. La matrícula del año en curso no se toca.

## 3. Aspirantes nuevos

1. **Pre-inscripción pública**, sin crear cuenta. Coordinación la abre o cierra en *Configuración* y puede escribir un mensaje para las familias. El formulario:
   - muestra solo si el grado tiene cupo o va a lista de espera (no publica cuántos cupos hay);
   - pide los datos del aspirante y del acudiente;
   - exige la **autorización de tratamiento de datos (Ley 1581)**;
   - rechaza duplicados y a quien ya es estudiante del colegio;
   - tiene protección contra bots (campo trampa y límite de envíos por dirección).
2. Al enviar, la familia recibe un **código de seguimiento y un enlace con una clave secreta**. La clave se guarda cifrada (solo su huella SHA-256): si se pierde, no se puede recuperar.
3. **Documentos**: la lista se configura por grado (*Configuración → Documentos que se piden*). La familia los carga desde el enlace (PDF, JPG o PNG, hasta 5 MB). Secretaría puede cargar los que la familia lleve en físico. Los archivos se guardan en almacenamiento privado del servidor.
4. **Revisión**: secretaría aprueba o rechaza cada documento; el rechazo exige un motivo que la familia ve.
5. **Entrevista**: se programa con fecha, hora y lugar; la familia la ve en su seguimiento. Las notas de la entrevista son reservadas y se guardan cifradas.
6. **Decisión** (coordinación o rectoría):
   - *Admitido*: exige todos los documentos obligatorios aprobados y cupo libre en el grado.
   - *Lista de espera*: la familia ve su puesto.
   - *No admitido*: exige una nota.
   - *Desistió*: si la familia retira la solicitud.
7. **Matrícula** (secretaría): elige el grupo y la plataforma crea la ficha del estudiante, su acudiente y la matrícula. Si el correo del acudiente no tiene cuenta, crea la **cuenta de la familia con una contraseña temporal** que se muestra **una sola vez**. Al entrar por primera vez, la familia debe crear una contraseña propia: hasta hacerlo, la plataforma no le deja usar nada más. Si ya tenía cuenta (por ejemplo, un hermano en el colegio), la familia ve al nuevo estudiante con su cuenta de siempre.

## Cupos

Por grado: cupo de los grupos del año siguiente − antiguos que renuevan o no han respondido − nuevos admitidos o matriculados − otras matrículas manuales. El *Resumen* muestra los cupos libres por grado, el avance de las renovaciones y el embudo de aspirantes.

## Hoja de matrícula

PDF con los datos del estudiante, el grado y grupo, la sede y jornada, el director de grupo, los acudientes, los compromisos de la familia, la autorización de la Ley 1581 y las firmas. La descargan secretaría y la familia de ese estudiante.

## Permisos

| Acción | Rectoría | Coordinación | Secretaría | Orientación | Familia |
|---|---|---|---|---|---|
| Ver admisiones | ✓ | ✓ | ✓ | ✓ | |
| Preparar el año, abrir inscripciones, documentos | ✓ | ✓ | | | |
| Generar renovación, revisar documentos, matricular | | ✓ | ✓ | | |
| Programar entrevista y escribir notas | | ✓ | ✓ | ✓ | |
| Decidir (admitir, lista de espera, no admitir) y resolver promociones | ✓ | ✓ | | | |
| Renovar la matrícula de sus hijos | | | | | ✓ |

Cada acción queda en la auditoría, sin el contenido de las notas ni de los datos personales actualizados (solo los nombres de los campos que cambiaron).

## Datos de demostración

`php artisan migrate:fresh --seed` deja el año 2027 preparado (con un grupo 702 adicional), la pre-inscripción abierta y:

- 210 renovaciones: la mayoría confirmadas, 23 sin respuesta (incluidos los dos hijos de `acudiente@sige.test`), 3 que no continúan, 19 que se gradúan y los de sexto ya matriculados;
- 9 aspirantes en distintas etapas (pre-inscritos, con documentos rechazados, en entrevista, admitido, en lista de espera, no admitido y matriculado).

Cuentas: `secretaria@sige.test`, `coordinacion@sige.test`, `acudiente@sige.test` (contraseña demo).

## Pruebas

- Backend: `tests/Feature/Api/V1/AdmissionsTest.php` (copia del año, renovación con respuesta de la familia y matrícula por lotes, pre-inscripción pública con documentos, decisión y matrícula con creación de la cuenta, permisos).
- Frontend: `src/features/admissions/admissions.test.tsx`.
- Navegador: `frontend/e2e/admisiones.cjs` (37 verificaciones). Capturas en `docs/evidencias/admisiones-*.png`.

## Pendiente

- Firma digital del contrato de matrícula.
- ~~Cobro de la matrícula~~: hecho en Finanzas (las cuotas se generan al matricular y se puede exigir paz y salvo para renovar).
- Aviso por correo o WhatsApp a las familias (hoy el aviso es en la campana de la plataforma).
