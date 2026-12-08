# Módulo: Programación académica (horarios)

Fecha de verificación: 2026-11-18. Cubre del M6 los pasos 6 a 12 (jornada y sede, aula, días, horas, vigencia, guardar, modificar o cancelar), las validaciones automáticas, la opción autorizada para excepciones y los horarios por grupo, docente y aula.

## Qué resuelve

| Proceso | Quién | Dónde |
|---|---|---|
| Programar las clases de cada asignatura del grupo (día, hora, aula) | Coordinación, Administración | **Horarios → Grupo** |
| Ver y ajustar el horario desde el docente o desde el aula | Coordinación, Administración | **Horarios → Docente / Aula** |
| Autorizar excepciones con motivo | Coordinación (permiso `schedules.override`) | Diálogo de la clase |
| Registrar la disponibilidad semanal del docente | Administración | **Docentes → perfil → Disponibilidad** |
| Administrar aulas y espacios, con su ocupación | Administración | **Aulas y espacios** |
| Consultar el horario propio | Docente | **Mi horario** |

## Modelo de datos

```
subject_offerings ─< schedules >─ classrooms >─ campuses
                        │  weekday · start_time · end_time · valid_from · valid_to
                        │  status (active | cancelled) · is_override · override_reason · override_by
teachers ─< teacher_availabilities (weekday, start_time, end_time)
academic_groups.classroom_id → aula habitual (valor sugerido al programar)
institution_settings['schedule.class_minutes'] = 55 → duración de una hora clase
```

- **El horario cuelga de la asignatura en el grupo, no del docente.** Si cambia el docente, el horario se conserva y el sistema verifica que el nuevo docente no tenga clases a esas horas (`teacher_schedule_conflict`).
- Un bloque es una **programación recurrente** (todos los lunes de 7:25 a 8:20 durante su vigencia). Las sesiones concretas por fecha, a las que se asociará la asistencia, son el siguiente paso.
- Cancelar una clase la marca `cancelled`; no se borra y queda en la auditoría.
- `CHECK` en base de datos: día entre 1 y 7, fin posterior al inicio, vigencia ordenada y capacidad positiva.

## Validaciones automáticas

| Conflicto | Tipo | Regla |
|---|---|---|
| Docente con dos clases a la vez | **Duro** | Nunca se autoriza |
| Grupo con dos clases a la vez | **Duro** | Nunca se autoriza |
| Vigencia fuera del periodo académico | **Duro** | Nunca se autoriza |
| Aula ocupada | Excepcionable | p. ej. el polideportivo compartido por dos grupos |
| Fuera de la disponibilidad del docente | Excepcionable | Si el docente no registra disponibilidad, no hay restricción |
| Fuera de la jornada del grupo | Excepcionable | Mañana 6:30–12:30, tarde 12:45–18:40 en la demo |
| Aula con menos puestos que el cupo del grupo | Excepcionable | |

- Dos franjas contiguas (una termina a las 8:20 y otra empieza a las 8:20) **no** chocan.
- Una excepción exige el permiso `schedules.override` y un motivo de al menos 10 caracteres. El bloque queda marcado (escudo ámbar en el horario) y la auditoría guarda qué conflictos se autorizaron, quién lo hizo y por qué.
- Las programaciones simultáneas se serializan con `SELECT … FOR UPDATE` sobre la oferta, el grupo, el docente y el aula.
- El diálogo verifica los conflictos **en vivo** (`POST schedules/check`) mientras se editan día, horas y aula; el servidor vuelve a validar al guardar.

## Endpoints (`/api/v1`)

| Método y ruta | Permiso | Descripción |
|---|---|---|
| `GET schedules?view=group\|teacher\|classroom&id=&academic_period_id=` | `schedules.view` (docente: `view_own`, solo su horario) | Bloques del periodo y `meta` con la entidad, la ventana horaria, la disponibilidad (vista docente), `offerings` con las horas programadas frente a las requeridas, `class_minutes`, `can_edit` y `can_override` |
| `POST schedules` | `schedules.create` | `{subject_offering_id, weekday, start_time, end_time, classroom_id?, valid_from?, valid_to?, override?, override_reason?}` → 201 o **409** `schedule_conflict` con `conflicts[]` |
| `PUT schedules/{id}` | `schedules.update` | Mover o cambiar el aula (ignora su propia franja anterior) |
| `DELETE schedules/{id}` | `schedules.delete` | Retirar del horario (queda `cancelled`) |
| `POST schedules/check` | crear o actualizar | Igual que guardar, sin persistir. Acepta `schedule_id` para verificar el movimiento de una clase existente |
| `GET/POST classrooms`, `PUT classrooms/{id}`, `PATCH classrooms/{id}/status` | `academic_structure.*` | Aulas con `weekly_minutes` (uso en el periodo vigente). No se inactiva un aula con clases programadas en periodos abiertos |
| `GET/PUT teachers/{id}/availability` | ver / `teachers.update` | `{blocks: [{weekday, start_time, end_time}]}`. Rechaza franjas superpuestas y devuelve `outside_availability`: las clases ya programadas que quedan por fuera |

Formato del conflicto: `{ "type": "teacher", "message": "Andrea Morales Ruiz ya dicta Matemáticas en 602 el lunes 07:25–08:20.", "overridable": false, "schedule_id": 41 }`.

## Interfaz

- **Horario semanal a escala**: la altura de cada bloque es proporcional a su duración y el descanso se ve como un espacio vacío. Las clases que se superponen por una excepción se muestran lado a lado. En la vista docente, las horas fuera de su disponibilidad aparecen rayadas.
- Clic en un espacio libre programa una clase en esa hora; clic en una clase la edita o la retira.
- **Panel de intensidad horaria**: horas programadas frente a las requeridas por asignatura. Las pendientes se marcan en ámbar y abren el diálogo con esa asignatura seleccionada.
- El detalle del grupo muestra la columna "En horario" y un acceso al horario; el perfil del docente muestra su disponibilidad y un acceso a su horario.
- Nuevo indicador del dashboard: **Asignaturas con horario incompleto**.

## Datos de demostración

12 espacios en dos sedes (aulas, laboratorio, sala de sistemas, polideportivo y patio cubierto) y bloques de 55 minutos con descanso. Los 7 grupos tienen su horario completo: 25 a 28 horas clase cada uno, calculadas con las mismas reglas del sistema. Una consulta SQL independiente confirma **cero choques de docente y cero choques de aula**. La docente de hora cátedra (Lucía Montoya) no trabaja los viernes.

## Verificación

| Suite | Resultado |
|---|---|
| Backend (`php artisan test`, MySQL) | **88 pruebas, 479 aserciones**: 16 nuevas de horarios y 1 de orden de grupos |
| Frontend (`npm test`) | **13 pruebas**: 4 nuevas (diálogo de programación, excepciones y carriles superpuestos) |
| Navegador real (`node e2e/horarios.cjs`) | **14/14**, capturas `docs/evidencias/21` a `27` |
| Regresión (`fase1.cjs`, `academico.cjs`) | **17/17** y **15/15** |

Defectos encontrados y corregidos durante la verificación:
1. La vista de horario por grupo fallaba con más de una asignatura (carga diferida bloqueada por el modo estricto). Se corrigió y la prueba ahora usa varias asignaturas.
2. La verificación en vivo al mover una clase existente era rechazada por la validación, así que el diálogo no mostraba conflictos. Se corrigió, se agregó prueba y el diálogo ahora informa si la verificación falla.
3. Las clases superpuestas por una excepción autorizada se dibujaban una encima de otra; ahora se ubican en carriles.
4. Los grupos se ordenaban alfabéticamente ("1001" antes de "601"); ahora el orden es natural.
5. Mensajes "es obligatorio" con concordancia incorrecta en atributos femeninos.
6. Al cambiar de grupo, docente o aula, el horario anterior seguía visible sin aviso mientras cargaba; ahora se atenúa.

## Siguiente paso

- **Sesiones de clase**: generar a partir del horario una sesión por fecha (descontando festivos y vacaciones del calendario), con su identificador propio, para registrar asistencia y ejecución docente, reprogramar o cancelar una sesión puntual y asignar sustitutos.
- Calendario mensual institucional y festivos de Colombia.
- Reporte de carga académica exportable (Excel/PDF).

---

## Horario general (vista maestra con arrastrar y soltar)

Fecha: 2026-11-26. Ruta: **Horarios → Horario general** (`/horarios/general`), permiso `schedules.view`; editar requiere `schedules.create` y `schedules.update`.

**Qué muestra.** Todo el colegio en una sola tabla por jornada:
- Arriba, una fila por **docente**, con el código del grupo en cada hora (color por grupo). Las horas fuera de su disponibilidad aparecen rayadas.
- Abajo, una fila por **grupo**, con la asignatura en cada hora (color por asignatura). Las asignaturas sin docente tienen borde punteado.
- Columnas: día × hora clase, tomadas de la tabla `class_periods` (horas clase de cada jornada).
- Filtros de periodo y jornada, y vista de docentes, grupos o ambos.

**Arrastrar y soltar** (mouse, pantalla táctil o teclado: espacio, flechas, espacio):

| Acción | Resultado |
|---|---|
| Soltar en una celda **verde** | Mueve la clase a esa hora |
| Soltar sobre otra clase de la misma fila (borde **azul**) | **Intercambia** las dos clases en una sola operación |
| Celda **roja** o clase atenuada | Bloqueada: el docente o el grupo ya tienen clase a esa hora; no se envía |
| Celda **ámbar** | Fuera de la disponibilidad del docente: el servidor pide autorizar la excepción con motivo |
| Arrastrar desde la bandeja **"horas clase sin programar"** | Crea la clase en el aula habitual del grupo |
| **Deshacer** en el aviso | Revierte el último movimiento, intercambio o creación |

Mientras se arrastra, la fila del docente de la clase se resalta. Los colores son una guía calculada en el navegador; **la validación definitiva es la del servidor**, con las mismas reglas de conflicto del módulo. El cambio se ve al instante y se revierte si el servidor lo rechaza.

**API nueva**
- `GET schedules/master?academic_period_id=&shift_id=&campus_id=`: jornadas, días, horas clase, docentes con disponibilidad, grupos, bloques, pendientes por asignatura, `can_edit` y `can_override`.
- `POST schedules/swap {first_id, second_id, override?, override_reason?}`: intercambia día y hora (cada clase conserva su aula). Las dos posiciones nuevas se validan como si ambas clases ya hubieran salido de su franja. Auditoría: `schedule.swapped`.
- Tabla `class_periods` (jornada, secuencia, inicio, fin), sembrada con las 6 horas de 55 minutos de cada jornada.

**Verificación**
- Backend: **93 pruebas, 499 aserciones**; 5 nuevas (vista maestra, permiso, intercambio, intercambio bloqueado por docente ocupado, intercambio entre grupos del mismo docente).
- Frontend: **18 pruebas**; 5 nuevas para la lógica de colores al arrastrar.
- Navegador real con mouse (`node e2e/horario-general.cjs`): **13/13**. Cubre mover y deshacer, intercambiar, destino bloqueado, programar desde la bandeja, excepción autorizada, jornada de la tarde y Rectoría en solo lectura. Capturas `docs/evidencias/28` a `30`.
- Regresión: `horarios` 14/14, `academico` 15/15, `fase1` 17/17.

Corregido durante la verificación: la página estaba limitada al ancho estándar y ocultaba los últimos días; ahora el horario general usa todo el ancho de la pantalla. En el menú, "Horarios" ya no queda resaltado al estar en "Horario general".
