# Módulo Planear

Corresponde al módulo **Planear** de la propuesta (Pedagogía · MVP · etapa 2). El docente planea cada asignatura por corte. Coordinación revisa los planes y sigue su avance.

**Idea central:** las actividades del plan **son** las actividades de la planilla de notas. No hay copias que sincronizar: lo que el docente planea con fecha y porcentaje aparece de inmediato en Calificaciones, y lo que cambie en la planilla se ve en el plan.

## Qué incluye

| Función | Detalle |
|---|---|
| Plan por asignatura y corte | Un plan por asignatura de cada grupo y corte. Incluye: competencias, estándares básicos de competencias (EBC), derechos básicos de aprendizaje (DBA), criterios de evaluación, evidencias de aprendizaje, metodología y recursos. |
| Unidades y temas | Cada unidad tiene nombre, temas y semanas, siempre dentro de las fechas del corte. |
| Niveles de desempeño | Una descripción por cada nivel de la escala institucional (Bajo, Básico, Alto, Superior, Decreto 1290 de 2009), con su rango de notas. |
| Actividades | Se crean, editan y eliminan desde el plan, con nombre, descripción, unidad, componente (saber, hacer, ser), porcentaje y fecha. Son las mismas actividades de la planilla. Si no se indica fecha, se usa el último día de la unidad. Mantienen las reglas de Calificaciones: el corte no pasa del 100 %, y una actividad con notas no se elimina. |
| Lista de pendientes | El plan muestra qué falta para enviarlo a revisión. |
| Flujo de revisión | Borrador → enviado → aprobado o devuelto. Devolver exige una observación de al menos 10 caracteres. |
| Copiar un plan | Copia otro plan de la misma asignatura: de otro grupo, de otro corte o de otro año. Se copian el contenido, los niveles y las unidades. Las fechas de las unidades se corren al nuevo corte y se ajustan para no salirse de él. Opcionalmente se copian las actividades, siempre que el corte no pase del 100 %. El plan copiado queda en borrador. |
| Tablero de avance | Asignaturas del corte elegido con su estado, unidades, actividades y porcentaje. Tiene contadores por estado que sirven de filtro, búsqueda por asignatura o docente y el estado de cada corte en un vistazo. El docente ve solo sus asignaturas; coordinación ve todas. |
| Historial | Cada plan guarda quién lo creó, copió, envió, aprobó, devolvió o retomó, y cuándo. |
| Avisos | Al enviar un plan, coordinación recibe un aviso. Al aprobarlo o devolverlo, el docente recibe un aviso con la decisión, y si fue devuelto, con la observación. Los avisos usan la campana del módulo Comunicar. |
| Diario de clase | En Mis clases, la clase muestra las unidades planeadas para esa fecha con un botón **Usar como tema**. |
| Corte cerrado | El plan queda como registro de solo lectura. |

### Requisitos para enviar un plan

1. Competencias, criterios de evaluación y evidencias de aprendizaje diligenciados.
2. Al menos una unidad.
3. La descripción de los cuatro niveles de desempeño.
4. Actividades que sumen exactamente 100 %.

### Reglas del flujo

- **Borrador o devuelto:** el docente edita y envía.
- **Enviado:** el contenido no se edita. El docente puede **retirarlo de revisión** para seguir editando. Las actividades sí se pueden ajustar, porque la planilla debe seguir funcionando.
- **Aprobado:** si el docente modifica el contenido, el plan vuelve a borrador y debe enviarse de nuevo. El historial lo registra.
- Nadie revisa su propio plan: revisar requiere el permiso `planning.review`, que el rol docente no tiene.

## Permisos

| Permiso | Rectoría | Coordinación | Docente |
|---|---|---|---|
| `planning.view` (ver todas las planeaciones y el tablero) | ✔ | ✔ | |
| `planning.create` (planear las asignaturas de las que es titular) | | | ✔ |
| `planning.review` (aprobar o devolver) | ✔ | ✔ | |

Un docente solo ve y edita los planes de las asignaturas de las que es titular. Las familias y los estudiantes no acceden a la planeación.

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/planning` | Tablero (`assessment_period_id`, `status`, `group_id`, `teacher_id`, `search`) |
| GET | `/api/v1/planning/{asignatura}/{corte}` | Plan, actividades, niveles de la escala, pendientes y permisos |
| POST | `/api/v1/planning/{asignatura}/{corte}` | Crear el plan (en blanco, o copiando con `copy_from_id` y `with_activities`) |
| GET | `/api/v1/planning/{asignatura}/{corte}/sources` | Planes que se pueden copiar |
| PUT | `/api/v1/lesson-plans/{id}` | Guardar contenido, niveles y unidades (las unidades se envían completas) |
| POST | `/api/v1/lesson-plans/{id}/submit` | Enviar a revisión |
| POST | `/api/v1/lesson-plans/{id}/withdraw` | Retirar de revisión |
| POST | `/api/v1/lesson-plans/{id}/review` | Aprobar (`approve: true`) o devolver con `comment` |
| POST · PUT · DELETE | `/api/v1/assessments` | Actividades (los mismos endpoints de Calificaciones, ahora con `description` y `lesson_plan_unit_id`) |

**Base de datos.** Tablas nuevas: `lesson_plans`, `lesson_plan_units` y `lesson_plan_events`. La tabla `assessments` recibe dos columnas: `description` y `lesson_plan_unit_id`.

## Pantallas

| Ruta | Pantalla |
|---|---|
| `/planeacion?corte=&estado=` | Tablero de planeación |
| `/planeacion/{asignatura}/{corte}` | Plan: crear o copiar, editar, enviar, revisar e historial |

## Datos de demostración

`DemoPlanningSeeder` crea lo siguiente:

**Cuentas y planes**
- Crea una cuenta para cada docente titular que aún no tenía una: 8 cuentas `docente.{id}@sige.test`, con la contraseña demo. Planear exige ingresar a la plataforma.
- Crea planes con contenido propio de cada asignatura (competencias, estándares, DBA, criterios, evidencias y temas) y tres unidades por corte.
- Liga las actividades existentes de la planilla a la unidad que corresponde a su fecha.

**Estado de los planes**
- **Cortes 1 a 3:** todos los planes aprobados.
- **Corte 4, docente demo (Lengua castellana):**
  - 601: devuelto con observación.
  - 701: en revisión.
  - 901: borrador incompleto.
  - 1001: sin plan.
- **Corte 4, demás asignaturas:** planes aprobados, en revisión, en borrador y sin plan, para que coordinación tenga qué revisar.
- Las asignaturas sin docente titular no tienen plan.

## Pruebas

- Backend: `tests/Feature/Api/V1/PlanningTest.php`, 4 pruebas que cubren:
  - actividades compartidas con la planilla y requisitos para enviar;
  - revisión, devolución y reapertura;
  - copia con fechas corridas y control del 100 %;
  - permisos y cortes cerrados;
  - tema sugerido en el diario de clase.
- Frontend: `src/features/planning/planning.test.tsx`, 4 pruebas.
- Navegador: `frontend/e2e/planear.cjs`, 25 verificaciones con docente, coordinación y acudiente. Las capturas están en `docs/evidencias/planear-*.png`.

## Pendiente

- **Copiloto de IA:** que proponga el plan como borrador. Llega con el módulo Motor de IA, que necesita elegir un proveedor, una llave de API y la regla de anonimización.
- **Catálogo oficial de DBA y EBC del MEN** para elegir en lugar de escribir. Hoy son texto libre.
- **Exportar el plan a PDF.**
