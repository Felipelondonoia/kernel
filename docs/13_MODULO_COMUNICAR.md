# Módulo Comunicar

Corresponde al módulo **Comunicar (app de familias)** de la propuesta (etapa 7, V1). Reúne en la plataforma la comunicación entre la institución y las familias:

- mensajes uno a uno con confirmación de lectura;
- circulares con confirmación de lectura;
- agenda de eventos;
- avisos automáticos;
- un resumen semanal por hijo.

Todo funciona **dentro de la plataforma** y se puede usar desde el navegador del celular. Por ahora no envía correos, notificaciones push ni WhatsApp.

## Qué incluye

| Función | Detalle |
|---|---|
| Mensajes | Conversaciones uno a uno, siempre **sobre un estudiante**. La familia elige al hijo y a quién escribir: su director de grupo, los docentes de sus asignaturas o rectoría, coordinación, secretaría u orientación. El personal busca al estudiante y escribe a su acudiente principal. El texto de los mensajes se guarda cifrado. |
| Confirmación de lectura | Cada mensaje propio muestra «✓» cuando se envía y «✓✓ Leído» cuando la otra persona abre la conversación. |
| Número protegido | La familia ve solo el nombre y la asignatura o el cargo de cada persona. Nunca ve su correo, su celular ni su WhatsApp. |
| Horario de atención | Cada persona del personal define sus días y horas de atención y un mensaje de ausencia. Fuera de ese horario, la familia ve un aviso de que el mensaje llega y se responde en el horario indicado. El mensaje se envía igual. |
| Circulares | Comunicados con título y contenido para un público: acudientes, estudiantes, docentes o directivos. El alcance puede ser toda la institución, unos grados o unos grupos. Cada destinatario recibe un aviso. |
| Confirmación de circulares | El autor puede pedir que cada destinatario toque «Confirmo que la leí». La lectura se registra al abrir la circular. |
| Informe de lectura | El autor y coordinación ven cuántos recibieron, leyeron y confirmaron la circular, y la lista de quién falta, con búsqueda por acudiente o estudiante. |
| Retiro | El autor o coordinación pueden retirar una circular con un motivo. La circular sigue visible, marcada como retirada. |
| Agenda | Eventos por mes: reuniones de familias, entrega de boletines, actividades académicas, salidas, actos institucionales, reuniones de docentes y días sin clases. Cada evento tiene su público, igual que las circulares, y cada persona ve solo los eventos que le corresponden. Los eventos se pueden editar y cancelar. |
| Avisos automáticos | La campana de la barra superior muestra avisos de: mensajes nuevos, circulares, **inasistencias** (desde Mis clases), **citaciones** (desde Convivencia), **notas publicadas** al cerrar un corte y **boletines** emitidos. Cada aviso lleva a la pantalla correspondiente. |
| Avisos de inasistencia | Un solo aviso por estudiante y día, por ejemplo «Hugo no asistió a 3 clases el miércoles 25 de noviembre», con las asignaturas. Si el docente corrige la asistencia, el aviso se actualiza o desaparece. |
| Resumen semanal | Una página por hijo y por semana con: asistencia, ausencias y llegadas tarde, novedades de clase, tareas, notas publicadas en la semana, citaciones, eventos y circulares sin leer. Se puede ir a semanas anteriores. Es la alternativa de la propuesta a decenas de avisos sueltos. |
| Contadores | El menú muestra cuántos mensajes y circulares hay sin leer. Se actualizan cada minuto. |

## Quién puede hacer qué

| Acción | Rectoría | Coordinación | Secretaría | Orientación | Docente | Acudiente |
|---|---|---|---|---|---|---|
| Escribir mensajes | ✔ a cualquier familia | ✔ a cualquier familia | ✔ a cualquier familia | ✔ a cualquier familia | ✔ a las familias de sus grupos | ✔ al personal de sus hijos |
| Publicar circulares y eventos | ✔ a cualquier público | ✔ a cualquier público | ✔ a cualquier público | | ✔ solo a acudientes o estudiantes de sus grupos | |
| Editar, retirar o cancelar lo de otros | ✔ | ✔ | | | | |
| Ver circulares y agenda | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ (solo lo dirigido a la familia) |
| Resumen semanal | | | | | | ✔ de sus hijos |

Permisos nuevos: `messages.send`, `messages.contact_any` y `announcements.create_own`. Se quitó `announcements.delete`: las circulares no se borran, se retiran.

**Reglas que valida el servidor**
- Solo los dos participantes leen una conversación.
- Una familia solo escribe sobre sus propios hijos.
- Un docente solo escribe a las familias de los estudiantes de sus grupos.
- Una circular sin destinatarios no se publica.
- Hay un límite de 30 conversaciones nuevas, 60 mensajes y 20 circulares por minuto por usuario.

## Privacidad (Ley 1581)

- El texto de los mensajes se guarda cifrado.
- La auditoría registra quién escribió, publicó, retiró o canceló, pero no el contenido de los mensajes.
- La familia no ve los datos de contacto del personal, ni la lectura de los demás destinatarios de una circular.
- El resumen semanal no muestra el motivo de las citaciones de convivencia, solo la fecha, la hora y el lugar.
- Un aviso nunca incluye datos de salud ni descripciones de casos de convivencia.

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/communication/counters` | Avisos, mensajes y circulares sin leer |
| GET | `/api/v1/communication/options` | Públicos, grados, grupos, tipos de evento y permisos del usuario |
| GET | `/api/v1/notifications` | Avisos del usuario (`unread=1` para solo los nuevos) |
| POST | `/api/v1/notifications/{id}/read` · `/notifications/read-all` | Marcar como leídos |
| GET · POST | `/api/v1/messages/conversations` | Bandeja de entrada · iniciar una conversación (`student_id`, `recipient_id`, `body`) |
| GET | `/api/v1/messages/contacts?student_id=` | A quién puede escribir el usuario sobre ese estudiante |
| GET | `/api/v1/messages/conversations/{id}` | Conversación completa (la marca como leída) |
| POST | `/api/v1/messages/conversations/{id}/messages` | Responder |
| GET · PUT | `/api/v1/messages/settings` | Horario de atención y mensaje de ausencia |
| GET · POST | `/api/v1/announcements` | Circulares (`box=received\|sent\|all`) · publicar |
| GET | `/api/v1/announcements/{id}` | Detalle (marca la lectura) |
| POST | `/api/v1/announcements/{id}/acknowledge` | Confirmar la lectura |
| GET | `/api/v1/announcements/{id}/recipients` | Informe de lectura (`filter=unread\|unacknowledged`, `search`) |
| POST | `/api/v1/announcements/{id}/withdraw` | Retirar con motivo |
| GET · POST | `/api/v1/events` | Agenda (`from`, `to`) · crear |
| PUT | `/api/v1/events/{id}` | Editar |
| POST | `/api/v1/events/{id}/cancel` | Cancelar |
| GET | `/api/v1/students/{id}/weekly-summary?week=AAAA-MM-DD` | Resumen semanal |

## Pantallas

| Ruta | Pantalla |
|---|---|
| `/mensajes` | Bandeja y conversación. En el celular se muestra una a la vez, con botón para volver. |
| `/circulares`, `/circulares/nueva`, `/circulares/{id}` | Lista (recibidas, enviadas, todas), formulario y detalle con informe de lectura |
| `/agenda?mes=AAAA-M` | Eventos del mes agrupados por día |
| `/avisos` | Todos los avisos |
| `/resumen-semanal?estudiante=&semana=` | Resumen semanal por hijo |

## Datos de demostración

`DemoCommunicationSeeder` crea lo siguiente:

**Cuentas**
- Crea una cuenta para cada acudiente principal que aún no tenía una: 188 cuentas `familia.{id}@sige.test`, con la contraseña demo. Así las circulares y los informes de lectura tienen destinatarios reales.

**Horarios de atención**
- Docente demo: lunes a viernes, de 12:00 a 14:00.
- Coordinación: lunes a viernes, de 7:00 a 15:00.

**Conversaciones**
- `acudiente@sige.test` con la docente, sobre Paola.
- Coordinación con el mismo acudiente.
- La docente con una familia del grupo 701.

**Circulares, agenda y avisos**
- 5 circulares con lectura simulada; por ejemplo, la circular de rectoría tiene 189 destinatarios.
- 7 eventos entre noviembre de 2026 y enero de 2027.
- Avisos de notas publicadas, boletines e inasistencias.

## Pruebas

- Backend: `tests/Feature/Api/V1/CommunicationTest.php`, 7 pruebas que cubren:
  - mensajes y lectura;
  - horario de atención;
  - circular del docente limitada a sus grupos;
  - circular institucional;
  - agenda por público;
  - avisos de inasistencia;
  - acceso al resumen semanal.
- Frontend: `src/features/communication/communication.test.tsx`, 6 pruebas.
- Navegador: `frontend/e2e/comunicar.cjs`, 26 verificaciones con acudiente (computador y celular), docente y coordinación. Una de ellas marca una ausencia real en Mis clases y comprueba que el aviso llega y desaparece al corregirla. Las capturas están en `docs/evidencias/comunicar-*.png`.

## Pendiente (segunda entrega)

- Notificaciones push al celular, correo y WhatsApp. Requieren un proveedor externo; los avisos ya quedan guardados y se pueden reenviar por esos medios cuando se conecten.
- Encuestas.
- Pagos en el resumen semanal, cuando exista el módulo Finanzas.
- Adjuntos en mensajes y circulares.
