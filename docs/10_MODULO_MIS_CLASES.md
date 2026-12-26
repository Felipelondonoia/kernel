# Módulo Mis clases (modo clase)

Corresponde al módulo **Mis clases (Modo clase)** de la propuesta (Aula día a día, etapa 4, MVP). Es la pantalla del docente en el aula: «Mi día» arma las clases de hoy a partir del horario aprobado y, en una sola pantalla por clase, reúne asistencia, novedades, diario de campo y tarea.

## Qué incluye

| Función | Detalle |
|---|---|
| Mi día | Clases del día del docente titular, tomadas del horario aprobado: hora, grupo, aula y número de estudiantes. Estado de cada clase: pendiente, asistencia tomada, por sincronizar o sin registro. Navegación por fechas. Si no hay clases (fin de semana, vacaciones), ofrece ir al día con clases más cercano. |
| Clases sin asistencia | Lista de clases ya dictadas, en cortes abiertos, sin asistencia tomada, con acceso directo para tomarla. |
| Asistencia en un toque | Todos empiezan **presentes**. Un toque sobre el estudiante cambia el estado: ausente → tarde → excusado → presente. Botón «Todos presentes». Contadores en vivo. |
| Novedades | Por estudiante: no trajo la tarea, sin materiales, sin uniforme, interrumpe la clase, salió de clase, buena participación u otra (con descripción). Opción de registrarla también en el **observador** de la ficha. |
| Novedades por frase o por voz | Se escribe o se dicta «Valentina llegó tarde y sin tarea». El sistema reconoce al estudiante, marca la llegada tarde y registra la novedad. Si el nombre coincide con varios estudiantes, pregunta a cuál se refiere. El dictado usa el reconocimiento de voz del navegador (Chrome, Edge, Safari); en otros navegadores la frase se escribe. |
| Diario y tarea | Tema de la clase, diario de campo, tarea y fecha de entrega. La tarea puede crearse como **actividad en la planilla** del corte, con su porcentaje. La pantalla muestra cuánto porcentaje queda libre en el corte. |
| Sin conexión | La asistencia y las novedades se guardan en el dispositivo si no hay red y se envían solas al volver la conexión. Se ve un aviso con lo pendiente y un botón «Sincronizar ahora». La última versión de cada clase abierta queda en el dispositivo, para seguir trabajando sin red. |
| Asistencia (coordinación) | Todas las clases del día en la institución: cuántas tienen asistencia, ausencias y llegadas tarde, con el docente de cada clase. |
| Corrección | Coordinación corrige una asistencia ya tomada, incluso en cortes cerrados, escribiendo el motivo. Queda en la auditoría con el detalle de cada cambio. |
| Ficha del estudiante | Nueva pestaña **Asistencia**: porcentaje de asistencia, ausencias, llegadas tarde y excusas por asignatura, lista de ausencias y novedades de clase. Las ausencias y novedades también aparecen en la línea de tiempo. |

## Reglas

- Solo el **docente titular** de la asignatura registra su clase (permiso `attendance.create`).
- La clase debe estar en el horario de esa fecha (día de la semana y vigencia del horario).
- **No se registran fechas futuras.** Las clases pasadas se pueden registrar mientras su **corte siga abierto**. Con el corte cerrado, el docente solo consulta; la corrección la hace coordinación (`attendance.correct`), con motivo obligatorio de al menos 10 caracteres.
- La asistencia se guarda completa (idempotente): quien no aparezca en el envío queda presente. Reenviarla no duplica nada.
- Cada novedad lleva un identificador generado en el dispositivo (`client_uuid`); si llega dos veces (por ejemplo, al sincronizar), el servidor no la duplica.
- La actividad creada desde la tarea respeta el límite de 100 % del corte; si no cabe, no se guarda nada de ese envío.
- Auditoría: `attendance.taken`, `attendance.updated` (con los cambios), `attendance.corrected` (con el motivo), `class_session.journal_saved`, `class_session.note_added` y `class_session.note_deleted`.

## Integración con otros módulos

- **Horarios:** «Mi día» sale del horario aprobado. Si cambia el horario, cambian las clases de «Mi día».
- **Estudiantes:** la lista de la clase son los estudiantes inscritos en la asignatura. En clases pasadas se conservan quienes ya tenían asistencia, aunque luego se hayan retirado. Las novedades pueden pasar al observador.
- **Calificaciones:** la tarea puede crear una actividad en la planilla del corte, con enlace directo para calificarla.
- **Familias:** el acudiente y el estudiante ven la asistencia y las novedades en la ficha. El aviso inmediato a la familia (notificación o mensaje) llega con el módulo *Comunicar*.

## Privacidad (Ley 1581 de 2012)

| Rol | Ve |
|---|---|
| Docente | Sus clases y la asistencia de sus estudiantes. |
| Coordinación, rectoría, secretaría | La asistencia de toda la institución (`attendance.view`). Solo coordinación corrige. |
| Acudiente | La asistencia y las novedades de sus hijos. |
| Estudiante | Su propia asistencia. |

La copia local de la clase (nombres y códigos de los estudiantes) se borra del dispositivo al cerrar sesión. Lo pendiente de sincronizar queda asociado a la cuenta del docente y solo se envía con esa misma cuenta.

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/my-day?date=AAAA-MM-DD` | Clases del docente en la fecha (por defecto hoy), clases pendientes y días con clases más cercanos. |
| POST | `/api/v1/class-sessions` | Abre la clase `{schedule_id, date}`. Si ya existe, la devuelve (200); si la crea, 201. |
| GET | `/api/v1/class-sessions/{id}` | Detalle: estudiantes con su estado, novedades, diario, tarea, permisos. |
| PUT | `/api/v1/class-sessions/{id}/attendance` | `{records: [{sse_id, status, note?}], reason?}`. Estados: `present`, `absent`, `late`, `excused`. |
| PUT | `/api/v1/class-sessions/{id}/journal` | `{topic, diary, homework, homework_due_on, create_assessment?, assessment_weight?, assessment_title?}`. |
| POST | `/api/v1/class-sessions/{id}/notes` | `{student_id, type, description?, to_observer?, client_uuid?}`. |
| DELETE | `/api/v1/class-session-notes/{id}` | Borra una novedad propia mientras la clase siga editable. |
| GET | `/api/v1/attendance/overview?date=` | Coordinación: clases del día con el estado de su asistencia. |
| GET | `/api/v1/students/{id}/attendance` | Resumen de asistencia y novedades del estudiante en el periodo. |

## Tablas nuevas

`class_sessions` (la clase dictada en una fecha: tema, diario, tarea, actividad de la planilla y cuándo se tomó la asistencia), `attendance_records` (estado de cada estudiante) y `class_session_notes` (novedades). Migración: `2026_12_26_100000_create_class_sessions_tables.php`. Los permisos `attendance.*` ya existían desde la fase 1; no hay permisos nuevos.

## Datos de demostración

`DemoClassSessionsSeeder` crea las clases dictadas del 2 al 25 de noviembre de 2026 (652 clases), con asistencia ficticia (cerca de 4 % de ausencias, 3 % de llegadas tarde y 1 % de excusas), temas, algunas tareas y novedades. Las clases del 26 y 27 de noviembre quedan **sin asistencia** para que `docente@sige.test` vea pendientes.

El año lectivo demo termina el 27 de noviembre de 2026. Si hoy no hay clases, «Mi día» ofrece ir al último día con clases, o se puede abrir directamente `/mis-clases?fecha=2026-11-26`.

## Pruebas

- Backend: `tests/Feature/Api/V1/ClassSessionsTest.php` (12 pruebas). Total del proyecto: 136.
- Frontend: `src/features/classes/classes.test.tsx` (8 pruebas: intérprete de frases, Mi día, asistencia de un toque, sin conexión, frase con novedad y corte cerrado). Total: 35.
- Navegador: `frontend/e2e/mis-clases.cjs`, 26 de 26 verificaciones con docente (incluido el modo sin conexión), coordinación, rectoría y acudiente. Capturas en `docs/evidencias/mis-clases-*.png`.

## Pendiente para una segunda entrega

- Aviso inmediato a la familia por ausencia o novedad (módulo *Comunicar*).
- Semáforo de riesgo con inasistencias y novedades (módulo *Analítica y alerta temprana*).
- Abrir un caso de convivencia desde una novedad grave (módulo *Convivencia*).
- Instalación como aplicación (PWA) para abrir «Mi día» sin conexión desde cero. Hoy la clase funciona sin red si ya estaba abierta en el navegador.
- Calificar la tarea y la participación desde la misma pantalla de la clase.
