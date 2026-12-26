# Módulo Convivencia escolar

Corresponde al módulo **Convivencia** de la propuesta (Seguimiento, etapa 5, V1). Lleva cada situación que afecta la convivencia como un **caso**, con la **ruta de atención integral** de la Ley 1620 de 2013 y el Decreto 1965 de 2013 (compilado en el Decreto 1075 de 2015): pasos con plazo, descargos, citaciones a acudientes, compromisos, remisiones y cierre.

## Qué incluye

| Función | Detalle |
|---|---|
| Reporte de situaciones | Coordinación, orientación y docentes reportan una situación: tipo (I, II o III), categoría, título, descripción de los hechos, fecha, lugar y estudiantes involucrados con su papel (afectado, presunto responsable, testigo, involucrado). Un docente solo puede reportar estudiantes de sus grupos. |
| Desde Mis clases | Las novedades negativas de una clase (por ejemplo, «Interrumpe la clase») tienen un acceso para **abrir un caso** con el estudiante precargado. La novedad queda enlazada al caso y ya no se puede borrar. |
| Ruta de atención | Al abrir el caso se crean los pasos del protocolo de su tipo, con plazo en días hábiles. Los pasos vencidos se marcan en rojo. Cada paso se marca **cumplido** (con constancia opcional) o **no aplica** (con justificación obligatoria). |
| Reclasificación | Si el caso cambia de tipo, se conservan los pasos ya cumplidos y se agregan los del nuevo protocolo que falten. |
| Bitácora | Registro cronológico de todo lo actuado: apertura, pasos, citaciones, compromisos y remisiones. Incluye **descargos** de los estudiantes involucrados (debido proceso) y notas de seguimiento. |
| Citaciones | Citación al acudiente de un estudiante involucrado, con fecha, lugar y motivo. Se registra si asistió, no asistió o se canceló; si asistió, hay que escribir lo tratado. |
| Compromisos | Del estudiante, del acudiente o de la institución, con fecha de revisión. Se revisan como cumplidos o incumplidos (con observación obligatoria si se incumplen). |
| Remisiones | A orientación escolar, psicología, EPS, ICBF, Comisaría de Familia, Policía de Infancia y Adolescencia u otra entidad. Las remisiones a orientación llegan a la **bandeja de orientación**; las externas se actualizan cuando la entidad responde. |
| Cierre | Requiere todos los pasos cumplidos o justificados, ninguna remisión sin respuesta y un resumen de cierre. Un caso cerrado se puede reabrir con motivo. |
| Lista de casos | Filtros: activos, con pasos vencidos, a mi cargo, cerrados y todos; por tipo y por búsqueda (código, título o estudiante). Aviso cuando hay casos con pasos vencidos. |
| Ficha del estudiante | Nueva pestaña **Convivencia** con los casos en que participa, según lo que el usuario puede ver. |
| Orientación escolar | Nuevo rol `orientador` y menú **Remisiones** con las remisiones pendientes y su respuesta reservada. |

## Protocolos (ruta de atención)

Plazos en días hábiles desde la apertura del caso.

| Tipo | Pasos |
|---|---|
| **Tipo I**: conflictos manejados inadecuadamente y situaciones esporádicas sin daño al cuerpo o a la salud | Reunir a las partes y mediar (1), acordar la solución y los compromisos (3), hacer seguimiento (15). |
| **Tipo II**: agresión, acoso o ciberacoso repetido, o con daño sin incapacidad | Atención en salud si hubo daño (0), informar a los acudientes (0), medidas de protección (1), escuchar a las partes (descargos) (3), acciones restaurativas y consecuencias (5), informar al comité escolar de convivencia (5), seguimiento (30). |
| **Tipo III**: presuntos delitos | Atención en salud (0), informar a los acudientes (0), informar a la Policía de Infancia y Adolescencia (0), citar al comité (1), medidas de protección (1), reportar en el SIUCE (2), seguimiento (30). |

Los textos de cada paso explican qué hacer y están en `backend/app/Support/CoexistenceProtocol.php`; la institución puede ajustarlos a su manual de convivencia.

## Reglas

- Reportar: permiso `coexistence.create`. Gestionar (ruta, bitácora, citaciones, compromisos, remisiones, cierre): `coexistence.manage`.
- El responsable del caso debe tener `coexistence.manage`. Si coordinación reporta sin elegir responsable, el caso queda a su cargo. Si reporta un docente, queda **sin asignar** hasta que coordinación lo asigne.
- La fecha de los hechos no puede ser futura. La descripción exige al menos 20 caracteres.
- Los descargos solo se registran para estudiantes involucrados en el caso. El acudiente citado debe ser acudiente de ese estudiante.
- Con el caso cerrado no se registran actuaciones; hay que reabrirlo.
- Auditoría: `coexistence.case_opened`, `case_updated`, `step_updated`, `entry_added`, `citation_created`, `citation_updated`, `commitment_created`, `commitment_reviewed`, `referral_sent`, `referral_updated`, `case_closed` y `case_reopened`. La auditoría **no guarda** la descripción, los descargos ni las respuestas, solo qué se hizo y quién.

## Privacidad (Ley 1581 de 2012 y Ley 1620 de 2013)

La descripción de los hechos, los descargos, las notas, el resultado de las citaciones, el motivo y la respuesta de las remisiones y el resumen de cierre se **guardan cifrados**.

| Rol | Ve |
|---|---|
| Coordinación, rectoría | Todos los casos completos (`coexistence.view`). Coordinación los gestiona. De las remisiones a orientación solo ve el estado («Atendida»), no la respuesta. |
| Orientación escolar | Todos los casos; los gestiona y atiende las remisiones a orientación. Es el único rol que ve la respuesta de orientación (`coexistence.referrals`). |
| Docente | Solo los casos que él reportó, con la descripción y el avance de la ruta. No ve bitácora, descargos, citaciones ni remisiones. |
| Acudiente | Los casos de sus hijos: tipo, categoría (en lugar del título), estado, avance de la ruta, y las citaciones y compromisos **de su hijo**. No ve la descripción ni los nombres de los demás estudiantes, ni quién registró cada paso. |
| Estudiante, secretaría | No acceden al módulo. |

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/coexistence/cases` | Lista: `status` (`active`, `open`, `follow_up`, `closed`), `situation_type`, `search`, `mine`, `overdue`, `page`. Incluye conteos (activos, vencidos, a mi cargo, remisiones). |
| GET | `/api/v1/coexistence/options` | Catálogos del formulario: tipos, categorías, papeles, destinos, responsables posibles y fecha de hoy. |
| POST | `/api/v1/coexistence/cases` | Reporta `{situation_type, category, title, description, occurred_on, place?, students: [{student_id, role}], responsible_id?, class_session_note_id?}`. |
| GET | `/api/v1/coexistence/cases/{id}` | Detalle según el nivel de acceso (`full`, `reporter`, `family`). |
| PATCH | `/api/v1/coexistence/cases/{id}` | Reclasifica, cambia categoría, responsable, hechos o involucrados. |
| PATCH | `/api/v1/coexistence/steps/{id}` | `{status, notes?, due_on?, responsible_id?}`. |
| POST | `/api/v1/coexistence/cases/{id}/entries` | `{type: note|statement, body, student_id?}`. |
| POST / PATCH | `/api/v1/coexistence/cases/{id}/citations`, `/coexistence/citations/{id}` | Programar y registrar resultado. |
| POST / PATCH | `/api/v1/coexistence/cases/{id}/commitments`, `/coexistence/commitments/{id}` | Registrar y revisar. |
| POST / PATCH | `/api/v1/coexistence/cases/{id}/referrals`, `/coexistence/referrals/{id}` | Remitir y responder. |
| GET | `/api/v1/coexistence/referrals?status=open` | Bandeja de orientación. |
| POST | `/api/v1/coexistence/cases/{id}/close`, `/reopen` | `{summary}` / `{reason}`. |
| GET | `/api/v1/students/{id}/coexistence` | Casos del estudiante visibles para el usuario. |

## Tablas nuevas

`coexistence_cases`, `coexistence_case_students` (involucrados y su papel), `coexistence_case_steps` (ruta), `coexistence_case_actions` (bitácora y descargos), `coexistence_citations`, `coexistence_commitments` y `coexistence_referrals`. Migración: `2026_12_28_100000_create_coexistence_tables.php`.

Permisos nuevos: `coexistence.view`, `coexistence.view_own`, `coexistence.create`, `coexistence.manage` y `coexistence.referrals`. Rol nuevo: **Orientación escolar** (`orientador`), cuenta demo `orientacion@sige.test`.

## Datos de demostración

`DemoCoexistenceSeeder` crea cuatro casos ficticios de noviembre de 2026:

1. **Tipo I cerrado:** discusión por el turno en el computador (601), con compromiso cumplido.
2. **Tipo II en seguimiento:** burlas y exclusión en el descanso. La afectada es la hija de `acudiente@sige.test`. Tiene pasos vencidos, descargos, una citación, un compromiso de la institución y una remisión a orientación sin atender.
3. **Tipo I sin asignar:** reportado por `docente@sige.test` desde una novedad de clase.
4. **Tipo III en seguimiento:** porte de arma blanca (1001), a cargo de orientación, con reporte a la Policía recibido y el reporte en el SIUCE pendiente.

## Pruebas

- Backend: `tests/Feature/Api/V1/CoexistenceTest.php` (9 pruebas). Total del proyecto: 145.
- Frontend: `src/features/coexistence/coexistence.test.tsx` (5 pruebas: lista con vencidos, registro de un paso, cierre bloqueado, vista del acudiente y reporte desde una novedad). Total: 40.
- Navegador: `frontend/e2e/convivencia.cjs`, 25 de 25 verificaciones con coordinación, docente, orientación y acudiente. Capturas en `docs/evidencias/convivencia-*.png`.

## Pendiente para una segunda entrega

- Aviso a la familia de las citaciones por mensaje o notificación (módulo *Comunicar*).
- Actas del comité escolar de convivencia y exportación del expediente a PDF.
- Reporte estadístico para el SIUCE y alertas automáticas de plazos por correo.
