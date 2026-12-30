# Módulo Recursos

Biblioteca de materiales y banco de preguntas que los docentes comparten entre sí, califican y usan en sus clases, planes y pruebas. Coordinación destaca lo mejor y retira lo que no sea adecuado.

Menús:
- **Recursos** (`/recursos`): docentes, coordinación y rectoría. Tiene dos pestañas: *Biblioteca* y *Banco de preguntas*.
- **Mis recursos** (`/mis-recursos`): estudiantes. Muestra lo que sus docentes publicaron para su grupo.
- **Reservas y préstamos** (`/reservas`): recursos físicos (salas especializadas y equipos). Ver la sección 10.

## 1. Biblioteca

| Qué | Cómo funciona |
|---|---|
| **Aportar** | *Aportar recurso*: archivo (PDF, Word, PowerPoint, Excel, imágenes o audio, hasta 20 MB) o enlace (`https://`). Se indica asignatura, grado, temas (hasta 8), competencia, DBA y quién lo ve. |
| **Quién lo ve** | *Solo yo* · *Mi área* (docentes cuyas asignaturas son de la misma área de conocimiento) · *Toda la institución*. Coordinación y rectoría ven todo lo que no es privado. |
| **Buscar y filtrar** | Por título, descripción, tema, competencia o DBA; por asignatura, grado y tipo. Ordena por *más recientes* (primero los destacados), *mejor calificados* o *más usados*. |
| **Calificar** | Cada docente da de 1 a 5 estrellas y un comentario opcional. No se califica lo propio. El promedio y el número de calificaciones se ven en la tarjeta. |
| **Usos** | Suma un uso cuando otro docente descarga o abre el recurso, lo enlaza a una unidad de su plan o lo publica a un grupo. Lo propio no suma. |
| **Editar y eliminar** | Solo el autor. Al eliminar se borra el archivo del servidor y desaparece de planes y publicaciones. |

Los archivos se guardan en `storage/app/private/resources/{institución}`, fuera de la carpeta pública. Solo se descargan a través de la API, que comprueba el permiso en cada descarga.

## 2. Banco de preguntas

- **Tipos:** los mismos de las pruebas en línea de Evaluar (selección múltiple, verdadero o falso y respuesta corta), con las mismas reglas de validación.
- **Datos:** asignatura, grado, tema, dificultad (*básica*, *media*, *avanzada*), puntos y quién la ve.
- **Sin repetidas:** un docente no puede guardar dos veces la misma pregunta. Se compara el enunciado y las respuestas, sin importar mayúsculas ni espacios.
- **Usar en una prueba:** en *Evaluación → actividad → Prueba en línea → Editar*, el botón **Agregar desde el banco** abre el banco con filtros. Las preguntas marcadas se copian al editor, donde se pueden ajustar, y se guardan con la prueba. Cada pregunta usada por otro docente suma un uso.
- **Guardar una prueba en el banco:** en la prueba ya creada, el botón **Guardar en el banco** copia sus preguntas con la asignatura y el grado del grupo. Las que el docente ya tenía se omiten.

## 3. En las clases y la planeación

- **Publicar para los estudiantes:** en el detalle de un recurso, el docente elige una de *sus* asignaturas del año en curso y escribe una indicación opcional. Los estudiantes del grupo lo ven en *Mis recursos* y reciben un aviso. El docente puede retirar la publicación.
- **Recursos de las unidades:** en *Planeación → plan*, la tarjeta *Recursos de las unidades* permite enlazar recursos de la biblioteca a cada unidad guardada. Al agregar, sugiere hasta 8 recursos de la misma asignatura y grado (primero los destacados y mejor calificados) y permite buscar en toda la biblioteca. Solo el docente titular lo edita, y no en cortes cerrados. Coordinación ve los recursos al revisar el plan.

## 4. Curaduría (coordinación y rectoría)

| Acción | Efecto |
|---|---|
| **Destacar** | El recurso aparece primero en la biblioteca, con la marca *Destacado*, y en el filtro *Destacados*. El autor recibe un aviso. |
| **Retirar** (con motivo) | Deja de verse en la biblioteca, en las sugerencias, en *Mis recursos* de los estudiantes y en el banco. El autor ve el motivo y recibe un aviso. |
| **Restaurar** | Desde el filtro *Retirados*, vuelve a quedar visible. |

Lo privado no se puede curar: solo lo ve su autor.

## 5. Permisos

| Permiso | Roles |
|---|---|
| `resources.use`: consultar, aportar, calificar y usar | Docente, coordinación, rectoría, administración institucional, superadministrador |
| `resources.curate`: destacar y retirar | Coordinación, rectoría, administración institucional, superadministrador |
| `resources.view_own`: ver lo publicado para su grupo | Estudiante |

Acudientes, secretaría, tesorería y orientación no tienen acceso.

Cada acción queda en la auditoría (`resource.*` y `bank_question.*`).

## 6. API (`/api/v1`)

| Método y ruta | Uso |
|---|---|
| `GET resources/options` | Asignaturas, grados, asignaturas del docente, formatos y permisos |
| `GET resources` | Biblioteca (`search`, `subject_id`, `level_id`, `kind`, `sort=recent\|top\|used`, `scope=all\|mine\|featured\|removed`) |
| `POST resources` · `POST resources/{id}` · `DELETE resources/{id}` | Crear, editar (multipart, admite reemplazar el archivo) y eliminar |
| `GET resources/{id}` · `GET resources/{id}/download` · `POST resources/{id}/open` | Detalle, descarga y apertura de enlace (cuentan como uso) |
| `POST resources/{id}/rate` | Calificar (`stars` 1–5, `comment`) |
| `POST resources/{id}/feature\|remove\|restore` | Curaduría |
| `POST resources/{id}/share` · `DELETE resources/shares/{share}` | Publicar para un grupo y retirar la publicación |
| `GET resources/suggestions/{offering}` · `POST resources/units/{unit}` · `DELETE resources/units/{unit}/{resource}` | Planeación |
| `GET resources/questions` · `POST` · `PUT/DELETE resources/questions/{id}` | Banco de preguntas |
| `POST resources/questions/pick` | Preguntas elegidas, en el formato del editor de pruebas |
| `POST resources/questions/from-quiz/{assessment}` | Guardar en el banco las preguntas de una prueba |
| `POST resources/questions/{id}/remove\|restore` | Curaduría del banco |
| `GET my-resources` · `GET my-resources/{share}/download` | Estudiante |

## 7. Datos de demostración

`DemoResourcesSeeder` crea, con los servicios reales:

- **13 recursos** de 7 docentes, entre archivos y enlaces. Son materiales ficticios: los PDF tienen una sola página con el título, la imagen y el audio son muestras mínimas. Uno es privado de la docente demo.
- **14 calificaciones** con comentarios.
- **2 recursos destacados** por coordinación y **1 retirado** con su motivo.
- **5 publicaciones** de la docente demo para sus grupos de Lengua 601, 701 y 901. El estudiante demo (601) ve el *Mapa de tipologías textuales*.
- **2 recursos** en la primera unidad del plan en borrador de Lengua 901.
- **Banco de preguntas:** las 8 preguntas de una prueba de Lengua y 5 de fracciones de Matemáticas (sexto).

Para probar:
- `docente@sige.test` → *Recursos*. Califique la *Guía de laboratorio: la célula*, publíquela a 601 y agregue preguntas del banco a la prueba de 601.
- `estudiante@sige.test` → *Mis recursos*.
- `coordinacion@sige.test` → *Recursos → Retirados*.

## 8. Lo que no incluye

- Generar preguntas con IA directamente en el banco. Hoy se generan en el editor de la prueba (Motor de IA) y luego se guardan en el banco con *Guardar en el banco*.
- Integración con Google Drive o YouTube: los videos se comparten como enlace.
- Vista previa de archivos dentro de la plataforma: se descargan.

## 9. Pruebas

- Backend: `tests/Feature/Api/V1/ResourcesTest.php` (visibilidad, calificaciones, curaduría, publicación a estudiantes, planeación, banco y permisos por rol).
- Frontend: `src/features/resources/resources.test.tsx`.
- Navegador: `frontend/e2e/recursos.cjs` (34 verificaciones). Capturas en `docs/evidencias/recursos-*.png`.

## 10. Reservas y préstamos (salas y equipos)

Para reservar salas especializadas (sala de sistemas, laboratorio, auditorio, escenarios deportivos) y pedir prestados equipos (video beam, portátiles, tabletas, parlantes, cámaras, carros de portátiles).

**Pestañas**
- *Reservar* (todos los que tienen el permiso): se elige la fecha y la franja (o se tocan las horas de clase seguidas), y la pantalla muestra qué salas y equipos están libres y, si no, por qué (clase del horario o reserva de otra persona). Se puede asociar a una de sus clases y escribir para qué es. Al lado aparece *Mis reservas*, con la opción de cancelar mientras no haya empezado.
- *Agenda*: el día por sala, con las clases del horario y las reservas, más los préstamos de equipos sin sala.
- *Entregas y devoluciones* (administración): vencidos, por entregar hoy, prestados y devueltos hoy. Al recibir se marca si llegó bien o con novedad; con novedad hay que describirla, se puede enviar el equipo a mantenimiento y al docente le llega un aviso.
- *Inventario* (administración): placa, tipo, sede, serie, estado (disponible, en mantenimiento, dado de baja), quién lo tiene ahora y cuántas veces se ha prestado.

**Reglas que valida el servidor**
- No hay dos reservas del mismo equipo o sala que se crucen. Las salas tampoco se cruzan con las clases del horario vigente en esa sala.
- Solo se reservan salas de tipo sistemas, laboratorio, auditorio, deportivo u otro (no las aulas de clase) y equipos disponibles (no en mantenimiento ni dados de baja).
- Franja entre 6:00 y 21:00, máximo 6 horas, lunes a sábado, hasta 60 días antes y no en el pasado (administración puede registrar con fecha pasada).
- Los equipos se entregan el día de la reserva y no se entregan si siguen en manos de otra persona.
- El docente cancela sus reservas antes de que empiecen; administración puede cancelar cualquiera escribiendo el motivo, y al docente le llega un aviso.
- Administración puede reservar a nombre de un docente; al docente le llega un aviso.
- Tarea programada `loans:overdue` (lunes a sábado, 5:30 p. m.): avisa a quien tiene equipos vencidos sin devolver.

**Permisos**
| Permiso | Quién |
|---|---|
| `loans.book` | Docentes, coordinación, rectoría, secretaría académica, orientación, personal administrativo |
| `loans.manage` | Coordinación y personal administrativo (y administración institucional) |

**API**
| Método | Ruta | Uso |
|---|---|---|
| GET | `/loans/options` | Salas, sedes, tipos, horas de clase, sus clases y personas (administración) |
| GET | `/loans/availability?date&start_time&end_time` | Qué está ocupado y por qué |
| GET | `/loans/agenda?date` | Reservas y clases del día |
| GET | `/loans/mine` | Mis reservas próximas y anteriores |
| POST | `/loans/bookings` | Reservar (`classroom_id`, `item_ids`, `subject_offering_id`, `purpose`, `requested_by`) |
| POST | `/loans/bookings/{id}/cancel` | Cancelar (`reason`) |
| POST | `/loans/bookings/{id}/deliver` | Entregar (administración) |
| POST | `/loans/bookings/{id}/receive` | Recibir (`condition` ok/issue, `notes`, `maintenance_item_ids`) |
| GET | `/loans/desk` | Mesa de entregas (administración) |
| GET/POST/PUT | `/loans/items` | Inventario (administración) |

**Datos de demostración** (relativos al día en que se cargan): 16 equipos (4 video beam, 6 portátiles, 3 tabletas, parlante, cámara de documentos y carro de portátiles), un auditorio nuevo, historial de préstamos devueltos (uno con novedad), un video beam vencido, dos entregas pendientes para hoy y reservas de los próximos días.

Para probar:
- `docente@sige.test` → *Reservas y préstamos*.
- `administrativo@sige.test` → *Reservas y préstamos → Entregas y devoluciones* e *Inventario*.

**Pruebas**: `tests/Feature/Api/V1/LoansTest.php`, `src/features/loans/loans.test.tsx` y `frontend/e2e/prestamos.cjs` (27 verificaciones). Capturas en `docs/evidencias/prestamos-*.png`.

