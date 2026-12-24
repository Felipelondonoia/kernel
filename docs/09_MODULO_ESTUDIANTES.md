# Módulo Estudiantes (ficha única)

Corresponde al módulo **Estudiantes** de la propuesta (etapa 2, MVP). Reúne en una sola ficha los datos del estudiante, sus acudientes, la matrícula, las notas, el observador y su historial. Es la base de los módulos que siguen: asistencia (Mis clases), convivencia, PIAR, analítica y la app de familias.

## Qué incluye

| Función | Detalle |
|---|---|
| Listado | Búsqueda por nombres, apellidos, documento o código; filtros por grupo, matrícula y estado; orden por grupo o por nombre. |
| Alta y edición | Datos personales y de contacto, código automático (`AAAA` + consecutivo), fecha de ingreso, colegio de procedencia, matrícula opcional y acudiente principal en el mismo formulario. |
| Acudientes | Varios por estudiante, con parentesco, principal (siempre hay uno), vive con el estudiante, autorizado para recogerlo y responsable económico. Si el documento ya existe (por ejemplo, la madre de un hermano), se reutiliza la misma persona y la ficha muestra a los hermanos. |
| Matrícula | Matricular, trasladar y retirar, con motivo obligatorio en traslado y retiro. Se controlan cupos del grupo, periodo cerrado y grupo inactivo. |
| Notas | Notas por asignatura y periodo con la definitiva, tomadas del módulo de calificaciones. Familias y estudiantes solo ven periodos cerrados (publicados). |
| Observador | Anotaciones académicas, de convivencia, positivas y generales. Pueden marcarse como confidenciales. Quien la registra puede corregirla durante 48 horas. |
| Línea de tiempo | Alta, cambios de ficha, matrícula, traslados, retiros, cambios de acudientes y observaciones, en orden cronológico. |
| Salud y contexto | RH, EPS, alergias, condiciones médicas, medicamentos, discapacidad y apoyos, estrato, Sisbén IV, pertenencia étnica, víctima del conflicto y con quién vive. |
| Importación CSV | Plantilla descargable; acepta `;` o `,`, UTF-8 o ANSI (Excel), fechas `DD/MM/AAAA`. Valida todo el archivo antes de crear: si hay un error, no se crea nada. Reporta fila, columna y problema. |

## Integración con otros módulos

- **Calificaciones:** al matricular, el estudiante queda inscrito en todas las asignaturas activas del grupo y aparece en las planillas. Al trasladarlo, las inscripciones anteriores pasan a `transferred` y conservan sus notas. Al retirarlo pasan a `withdrawn` y sale de las planillas.
- **Grupos:** si se agrega una asignatura a un grupo con estudiantes, se inscriben automáticamente. Si se quita una asignatura que ya tiene estudiantes, la oferta se cancela en lugar de borrarse, para no perder notas.
- **Auditoría:** cada alta, cambio, matrícula, traslado, retiro, cambio de acudiente, observación e importación queda registrada. Los cambios de datos sensibles se registran sin guardar su contenido.

## Privacidad (Ley 1581 de 2012)

| Rol | Ve |
|---|---|
| Rectoría, coordinación, secretaría, administración | Todo, incluida la pestaña *Salud y contexto*. |
| Docente | Solo los estudiantes matriculados en sus grupos (titular o docente de alguna asignatura). Sin dirección, documento de acudientes ni datos de salud. Sí ve el celular y correo del acudiente para contactar a la familia. |
| Acudiente | Solo sus hijos, con notas publicadas y observaciones no confidenciales. |
| Estudiante | Solo su propia ficha, con notas publicadas. |

- Los campos de salud en texto libre (condiciones, alergias, medicamentos, apoyos) se guardan **cifrados** en la base de datos.
- Las observaciones confidenciales solo las ven quien las registró y quienes tienen el permiso `followups.view_confidential`.
- Nuevo permiso: `students.view_sensitive` («Ver datos de salud y contexto socioeconómico»), asignado a rectoría, coordinación académica y secretaría académica.

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/students` | Listado (`search`, `filter[status|group_id|level_id|enrollment]`, `sort=name|student_code|group`). |
| POST | `/api/v1/students` | Alta (con `academic_group_id` y `guardians[]` opcionales). |
| GET/PUT | `/api/v1/students/{id}` | Ficha y edición. |
| PATCH | `/api/v1/students/{id}/status` | Activo, inactivo o graduado (no se permite si está matriculado). |
| POST | `/api/v1/students/{id}/enrollments` | Matricular. |
| POST | `/api/v1/students/{id}/enrollments/{e}/transfer` | Trasladar (`academic_group_id`, `reason`). |
| POST | `/api/v1/students/{id}/enrollments/{e}/withdraw` | Retirar (`withdrawn_at`, `reason`). |
| POST/PUT/DELETE | `/api/v1/students/{id}/guardians[/{g}]` | Acudientes. |
| GET | `/api/v1/students/guardian-lookup` | Buscar acudiente existente por documento. |
| GET/POST/PUT | `/api/v1/students/{id}/observations[/{o}]` | Observador. |
| GET | `/api/v1/students/{id}/grades` | Notas (`academic_period_id` opcional). |
| GET | `/api/v1/students/{id}/timeline` | Línea de tiempo. |
| GET | `/api/v1/students/group-options` | Grupos del periodo con cupos. |
| POST | `/api/v1/students/import` | Importación CSV (`file`, `dry_run`). |

Códigos de error de negocio: `already_enrolled`, `group_full`, `same_group`, `different_period`, `period_closed`, `group_inactive`, `student_not_active`, `enrollment_not_active`, `student_enrolled`, `guardian_is_student`, `guardian_already_linked`.

## Tablas nuevas

`guardians`, `student_guardian`, `student_profiles` y `student_observations`, más las columnas `students.previous_school` y `enrollments.withdrawal_reason`. Migración: `2026_12_24_100000_create_student_records_tables.php`.

## Datos de demostración

`DemoStudentsAndGradesSeeder` agrega acudientes ficticios (documentos con prefijo 98; uno de cada diez estudiantes comparte madre con otro, como hermanos), perfiles de salud y contexto y 30 anotaciones del observador. Vincula `estudiante@sige.test` al primer estudiante del 601 y `acudiente@sige.test` a su madre.

## Pruebas

- Backend: `tests/Feature/Api/V1/StudentsTest.php` (12 pruebas). Total del proyecto: 124.
- Frontend: `src/features/students/students.test.tsx` (5 pruebas). Total: 27.
- Navegador: `frontend/e2e/estudiantes.cjs`, 24 de 24 verificaciones con secretaría, docente, coordinación y acudiente. Capturas en `docs/evidencias/estudiantes-*.png`.

## Pendiente para una segunda entrega

- Portafolio de evidencias (fotos, audios, videos): requiere definir el almacenamiento de archivos.
- Promoción de fin de año y graduación masiva.
- Exportación de la ficha y del listado a PDF y Excel.
