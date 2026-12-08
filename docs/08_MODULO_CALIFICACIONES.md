# Módulo de calificaciones

Planillas de notas por asignatura y corte, actividades evaluativas con porcentajes, cálculo de la nota del corte y la definitiva, cierre (publicación) de cortes y solicitudes de cambio de notas cerradas. La escala sigue el Decreto 1290 (1,0 – 5,0 con desempeños Bajo, Básico, Alto y Superior).

## Conceptos

| Concepto | Tabla | Descripción |
|---|---|---|
| Estudiante | `students` | Persona con código estudiantil por institución. |
| Matrícula | `enrollments` | Estudiante en un grupo para un año lectivo (única por año). |
| Inscripción a asignatura | `student_subject_enrollments` | Estudiante × asignatura del grupo; es la fila de la planilla. |
| Escala | `grading_scales`, `grading_scale_levels` | Mínimo, máximo, nota aprobatoria, decimales, redondeo (`half_up`, `half_even`, `truncate`) y desempeños. |
| Corte | `assessment_periods` | Subperiodo del año (p. ej. 4 periodos de 25 %). Estados `open` y `closed`. |
| Actividad | `assessments` | Taller, quiz, proyecto… con porcentaje dentro del corte y componente opcional (saber, hacer, ser). |
| Nota | `grades` | Una por actividad × estudiante. Puede quedar vacía. |
| Historial | `grade_histories` | Inmutable: cada alta o cambio de nota con usuario, fecha y, si aplica, la solicitud que lo autorizó. |
| Solicitud de cambio | `grade_change_requests` | Corrección de una nota en un corte cerrado; la aprueba o rechaza coordinación. |

## Reglas de negocio (validadas en el backend)

1. **Quién califica:** solo el docente **titular** de la asignatura (permiso `grades.create`). Coordinación, rectoría y secretaría consultan (`grades.view`) sin editar.
2. **Escala:** cada nota debe estar en el rango y con los decimales de la escala (mensajes: «La nota debe estar entre 1,0 y 5,0.», «Use máximo 1 decimal(es).»).
3. **Porcentajes de actividades:** la suma por asignatura y corte nunca supera 100 % (`weights_exceed`). Para cerrar el corte debe ser exactamente 100 %.
4. **Actividad con notas** no se puede eliminar (`assessment_has_grades`).
5. **Nota del corte** = promedio ponderado de las actividades calificadas, redondeado según la escala. Si faltan notas o las actividades no suman 100 %, la nota se marca como **parcial**.
6. **Definitiva** = promedio ponderado de las notas de los cortes (ya redondeadas). Mientras falte un corte o haya uno parcial se muestra como **proyección**.
7. **Cortes del año:** sus porcentajes suman 100 % (`weights_not_100`); un corte cerrado no se modifica.
8. **Cierre (publicación):** permiso `grades.close`. Se cierran en orden (`previous_period_open`). Si una asignatura tiene actividades que no suman 100 % o notas sin registrar, el cierre se rechaza (`period_incomplete`) con el detalle por asignatura.
9. **Corte cerrado:** las notas ya no se editan (`assessment_period_closed`). El docente titular puede crear una **solicitud de cambio** con motivo (mínimo 10 caracteres). No se permite una segunda solicitud pendiente sobre la misma nota (`duplicate_request`).
10. **Revisión:** permiso `grades.approve`. Nadie revisa su propia solicitud. Para rechazar hay que escribir una observación. Al aprobar, la nota se actualiza y el historial guarda la solicitud.
11. Todo queda en auditoría: `grades.saved` (un evento por guardado con el número de notas cambiadas), `assessment.*`, `assessment_period.closed`, `grade_change_request.*`.

## API (`/api/v1`)

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/grading/config` | grades.view / create / close | Escala, cortes, capacidades del usuario y solicitudes pendientes. |
| PUT | `/grading/assessment-periods` | academic_structure.update o grades.close | Reemplaza los cortes del año (`periods[]`: id?, name, weight, starts_on, ends_on). |
| GET | `/grading/assessment-periods/{id}/issues` | grades.view / close | Asignaturas que impiden el cierre. |
| POST | `/grading/assessment-periods/{id}/close` | grades.close | Cierra el corte; 422 `period_incomplete` con `details`. |
| GET | `/gradebook/offerings` | grades.view / create | Planillas visibles (el docente ve solo las suyas) con avance por corte. |
| GET | `/gradebook/offerings/{id}?assessment_period_id=` | titular o grades.view | Planilla de un corte (por defecto el primer corte abierto). |
| PUT | `/gradebook/offerings/{id}/grades` | titular | `{assessment_period_id, grades: [{assessment_id, student_subject_enrollment_id, score, comment?}]}`. Devuelve la planilla recalculada y `changed`. |
| GET | `/gradebook/offerings/{id}/summary` | titular o grades.view | Nota por corte y definitiva de cada estudiante. |
| POST / PUT / DELETE | `/assessments`, `/assessments/{id}` | titular | Actividades evaluativas. |
| GET | `/grade-change-requests?status=pending\|all` | grades.approve (todas) o grades.create (propias) | Bandeja de solicitudes. |
| POST | `/grade-change-requests` | titular | `{assessment_id, student_subject_enrollment_id, requested_score, reason}`. |
| POST | `/grade-change-requests/{id}/approve` · `/reject` | grades.approve | `notes` es obligatoria para rechazar. |

## Interfaz

- **Calificaciones** (`/calificaciones`): listado de planillas con el avance de cada corte (notas registradas frente a esperadas). Para el docente muestra solo sus asignaturas con el botón *Calificar*.
- **Planilla** (`/calificaciones/:id`):
  - Pestañas por corte (candado en los cerrados) y una pestaña *Definitiva*.
  - Tabla estilo hoja de cálculo con columna de estudiantes fija, actividades con porcentaje y componente, y nota del corte con su desempeño.
  - Teclado: Enter/↓ y ↑ recorren la columna, ←/→ cambian de actividad, Esc deshace la celda. Acepta «4,5» o «4.5».
  - La nota del corte se recalcula en vivo con la misma fórmula del servidor (`grade-logic.ts` replica `GradeCalculator`, con pruebas equivalentes en ambos lados).
  - Las notas inválidas se marcan en rojo y bloquean el guardado. El botón *Guardar (n)* envía solo las celdas cambiadas.
  - Si hay cambios sin guardar, el sistema avisa al cambiar de corte o cerrar la pestaña.
  - En un corte cerrado, cada nota tiene un botón para **solicitar cambio**.
- **Cortes y cierre** (`/calificaciones/cortes`, coordinación):
  - Estado de cada corte y lista de asignaturas pendientes antes de cerrar.
  - Cierre con confirmación.
  - Edición de nombres, porcentajes y fechas de los cortes abiertos.
  - Escala de valoración.
- **Solicitudes de cambio** (`/calificaciones/solicitudes`): bandeja con aprobar o rechazar (con observación). El docente ve aquí sus propias solicitudes.

## Datos de demostración

`GradingSeeder` crea la escala y los 4 periodos (25 % cada uno). `DemoStudentsAndGradesSeeder` crea los siguientes datos ficticios (sin datos reales, Ley 1581):

- 30 estudiantes por grupo (210 en total) y sus matrículas.
- 5 actividades por asignatura y corte: Taller 20 %, Quiz 20 %, Proyecto 25 %, Evaluación de periodo 25 % y Autoevaluación 10 %.
- Notas en los periodos 1 a 3, que quedan **cerrados**.
- En el periodo 4, abierto, solo 3 actividades calificadas. Así el docente tiene trabajo pendiente y coordinación ve pendientes de cierre.

El seeder demo no se ejecuta en producción.

## Pruebas

- Backend: `tests/Unit/GradeCalculatorTest.php` (redondeo, desempeños, promedio ponderado, definitiva, validación) y `tests/Feature/Api/V1/GradingTest.php`. Esta última cubre:
  - permisos;
  - escala;
  - corte cerrado;
  - porcentajes;
  - cierre;
  - solicitudes;
  - visibilidad;
  - proyección;
  - aislamiento por institución.

  Suite completa: 112 pruebas.
- Frontend: `src/features/grades/grade-logic.test.ts` (mismos casos que el backend).
- Navegador: `frontend/e2e/calificaciones.cjs` (26 verificaciones con docente y coordinación). Las capturas están en `docs/evidencias/notas-*.png`.

## Actualizar una instalación local existente

```bash
git pull
cd backend
php artisan migrate
php artisan db:seed --class=GradingSeeder
php artisan db:seed --class=DemoStudentsAndGradesSeeder   # opcional: estudiantes y notas de demostración
```
