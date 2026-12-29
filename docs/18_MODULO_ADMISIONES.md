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

## 3. Aspirantes nuevos: la ruta de admisión

Cada aspirante avanza por siete pasos. La ficha del aspirante los muestra arriba, con quién es responsable de cada uno, y la plataforma no deja saltarse ninguno.

| Paso | Quién | Qué hace |
|---|---|---|
| 0. Enlace de inscripción | Secretaría | Cuando la familia contacta al colegio, secretaría le envía por correo un enlace personal (*Admisiones → Invitaciones*). |
| 1. Documentos | Familia y secretaría | La familia carga la información básica y los documentos; secretaría los valida. |
| 2. Citas | Secretaría | Agenda la entrevista con psicología y la cita con coordinación académica. La familia recibe las dos por correo. |
| 3. Entrevista | Psicología | Diligencia el test de la entrevista en la plataforma y da un concepto. |
| 4. Validación | Coordinación académica | Valida al aspirante y registra los compromisos de la familia. |
| 5. Estado | Coordinación académica | Cambia el estado: en proceso, admitido, lista de espera o no admitido. |
| 6. Pago | Secretaría | Verifica los soportes de pago de la matrícula que sube la familia. |
| 7. Matrícula | Coordinación académica | Asigna el grupo y crea la ficha del estudiante y la cuenta de la familia. |

**0. Enlace de inscripción**
- El enlace es personal, sirve una sola vez y vence en 30 días. Se puede reenviar: el enlace anterior deja de servir.
- Si el correo no sale, la pantalla muestra el enlace para copiarlo y enviarlo por otro medio.
- El formulario llega con el correo del acudiente y, si secretaría lo indicó, el grado prellenados.
- Sin enlace, el formulario público dice que la inscripción se hace con el enlace que envía secretaría. En *Configuración* se puede volver a abrir la inscripción para cualquiera con el enlace público.
- El formulario exige la **autorización de tratamiento de datos (Ley 1581)**, rechaza duplicados y a quien ya es estudiante, y tiene protección contra bots.
- Al enviarlo, la familia recibe por correo su **código de seguimiento y un enlace con una clave secreta** (guardada solo como huella SHA-256). Desde ese enlace consulta el estado, carga documentos, ve sus citas y compromisos y sube el soporte de pago.

**1. Documentos.** La lista viene con los documentos habituales (registro civil, identidad del aspirante y del acudiente, certificado de notas, EPS; opcionales: **certificado de comportamiento**, paz y salvo y foto) y se ajusta por grado en *Configuración → Documentos que se piden*. PDF, JPG o PNG hasta 5 MB, en almacenamiento privado. Secretaría aprueba o rechaza cada uno; el rechazo exige un motivo que la familia ve. Secretaría puede cargar los que la familia lleve en físico.

**2. Citas.** Secretaría elige fecha, hora, lugar y quién atiende (psicología u orientación; coordinación académica). Al agendar, el aspirante pasa a *En proceso*.

**3. Entrevista con psicología.**
- El test tiene preguntas abiertas y de escala de 1 a 5. Psicología puede editarlas en *Configuración → Test de la entrevista*.
- Solo se guarda con todas las preguntas respondidas y un concepto: *favorable*, *favorable con recomendaciones* o *no favorable*. Las recomendaciones son obligatorias si el concepto no es favorable.
- **Las respuestas y las notas son reservadas de psicología** y se guardan cifradas. Coordinación solo ve el concepto y las recomendaciones. La familia no ve nada del test.

**4. Validación y compromisos.** Coordinación registra el resultado (*cumple*, *cumple con compromisos* o *no cumple*) y los compromisos, y marca si la familia los aceptó en la cita. La familia ve los compromisos en su seguimiento.

**5. Estado.** Para admitir se exigen los documentos obligatorios aprobados, el test de psicología, la validación (que no sea *no cumple*), los compromisos aceptados y cupo libre en el grado. Si falta algo, la ficha dice qué. Coordinación puede devolver a *En proceso* mientras no haya un pago verificado. Al admitir, la familia recibe un correo con el valor de la matrícula y las instrucciones de pago.

**6. Pago.**
- El valor es la tarifa de **matrícula** del grado configurada en Finanzas. Las instrucciones de pago (cuenta, referencia) se escriben en *Configuración*.
- La familia sube el soporte con el valor, la fecha y la referencia. Puede haber varios soportes si paga por partes.
- Secretaría verifica o rechaza cada soporte; el rechazo exige un motivo y se avisa a la familia por correo.

**7. Matrícula.**
- Solo con el pago completo verificado.
- Crea la ficha del estudiante, su acudiente y la matrícula. Si el correo del acudiente no tiene cuenta, crea la **cuenta de la familia con una contraseña temporal** que se muestra **una sola vez**; al entrar, la familia debe crear una propia.
- **Los pagos verificados quedan registrados en Finanzas** como pagos por transferencia aplicados a la cuota de matrícula, con su recibo.

## Cupos

Por grado: cupo de los grupos del año siguiente − antiguos que renuevan o no han respondido − nuevos admitidos o matriculados − otras matrículas manuales. El *Resumen* muestra los cupos libres por grado, el avance de las renovaciones y el embudo de aspirantes.

## Hoja de matrícula

PDF con los datos del estudiante, el grado y grupo, la sede y jornada, el director de grupo, los acudientes, los compromisos de la familia, la autorización de la Ley 1581 y las firmas. La descargan secretaría y la familia de ese estudiante.

## Permisos

| Acción | Rectoría | Coordinación | Secretaría | Orientación | Familia |
|---|---|---|---|---|---|
| Ver admisiones | ✓ | ✓ | ✓ | ✓ | |
| Preparar el año, abrir inscripciones, documentos, instrucciones de pago | ✓ | ✓ | | | |
| Enviar enlaces, revisar documentos, agendar citas, verificar pagos, renovaciones | | ✓ | ✓ | | |
| Test de la entrevista (diligenciarlo y editar sus preguntas) | | | | ✓ | |
| Validar, fijar compromisos, cambiar el estado, matricular aspirantes, resolver promociones | ✓ | ✓ | | | |
| Cargar documentos y soportes de pago, renovar la matrícula de sus hijos | | | | | ✓ |

Cada acción queda en la auditoría, sin el contenido del test, de las notas ni de los datos personales actualizados.

## Datos de demostración

`php artisan migrate:fresh --seed` deja el año 2027 preparado (con un grupo 702 adicional), la pre-inscripción abierta y:

- 210 renovaciones: la mayoría confirmadas, 23 sin respuesta (incluidos los dos hijos de `acudiente@sige.test`), 3 que no continúan, 19 que se gradúan y los de sexto ya matriculados;
- 11 aspirantes, uno o más en cada paso de la ruta: pre-inscritos (uno con un documento rechazado), con citas agendadas, con el test hecho, con compromisos sin aceptar, admitidos (uno con el soporte de pago por verificar y otro con el soporte rechazado), en lista de espera, no admitido y matriculado con su pago registrado en Finanzas;
- 2 enlaces de inscripción enviados que la familia aún no usa.

La demo no envía correos aunque haya SMTP configurado.

Cuentas: `secretaria@sige.test`, `orientacion@sige.test` (psicología), `coordinacion@sige.test`, `acudiente@sige.test` (contraseña demo).

## Correo

Los enlaces, las citas, la admisión y el rechazo de soportes se envían por correo. Requiere el SMTP del `.env` (`MAIL_*`) y `FRONTEND_URL` con la dirección pública del sitio, porque con ella se arman los enlaces. Si el correo falla, la acción se guarda igual y la pantalla muestra el enlace para compartirlo por otro medio.

## Pruebas

- Backend: `tests/Feature/Api/V1/AdmissionsTest.php` (copia del año, renovación, la ruta completa de la invitación a la matrícula con los correos y el registro en Finanzas, acceso abierto y reenvío de enlaces, permisos).
- Frontend: `src/features/admissions/admissions.test.tsx`.
- Navegador: `frontend/e2e/admisiones.cjs` (60 verificaciones). Capturas en `docs/evidencias/admisiones-*.png`.

## Pendiente

- Firma digital del contrato de matrícula.
- ~~Cobro de la matrícula~~: hecho en Finanzas (las cuotas se generan al matricular y se puede exigir paz y salvo para renovar).
- Aviso por WhatsApp a las familias.
- Pago en línea del soporte (hoy la familia paga por fuera y carga el comprobante).
