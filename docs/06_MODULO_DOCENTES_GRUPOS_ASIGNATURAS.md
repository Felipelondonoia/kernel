# Módulo: Docentes, Grupos, Asignaturas y Asignación docente

Fecha de verificación: 2026-11-18. Cubre los módulos M3 (Docentes), M4 parcial (estructura académica y asignaturas) y el paso 4 del M6 ("Asignar un docente").

## Qué resuelve

| Proceso | Quién | Dónde |
|---|---|---|
| Catálogo de asignaturas con área e intensidad horaria sugerida | Administración | **Asignaturas** |
| Registro de docentes: identidad, vinculación, carga máxima, asignaturas habilitadas y, opcionalmente, cuenta de acceso con rol Docente | Administración | **Docentes → Registrar docente** |
| Grupos por periodo, grado, sede y jornada, con director de grupo y asignaturas | Administración | **Grupos → Nuevo grupo** |
| Asociar un docente a cada asignatura de un grupo, con la carga visible | Coordinación (y Administración) | **Grupos → detalle del grupo** |
| Consultar la carga académica propia | Docente | **Mi carga académica** y dashboard |

## Modelo de datos (MySQL)

```
academic_years ─< academic_periods ─< academic_groups >─ academic_levels >─ programs
                                         │   └─ campus, shift, homeroom_teacher (teachers)
                                         └─< subject_offerings >─ subjects >─ knowledge_areas
                                                   └─< teaching_assignments >─ teachers ─ people
teachers ─< teacher_subjects >─ subjects            (idoneidad)
```

- **Periodo en colegios = año lectivo** (`period_type = annual`). Los bimestres serán cortes evaluativos (`assessment_periods`, Fase 5). En educación superior el periodo es el semestre.
- **`subject_offerings`**: una asignatura dictada en un grupo durante un periodo, con sus horas semanales (pueden diferir de las sugeridas).
- **`teaching_assignments`**: historial completo. Reasignar o retirar cambia `status` a `ended` y fija `ends_on`; nunca se borra.
- **Integridad en base de datos**: columna generada `active_lead_offering_id` con índice único, de modo que solo puede existir **un titular activo por oferta**, aunque dos coordinadores asignen al mismo tiempo. También hay `CHECK` de horas, cupo y fechas.
- Todas las tablas cuelgan de `institution_id` y cada ID referenciado se valida contra la institución del usuario.

## Reglas de negocio (servidor)

| Regla | Código de error |
|---|---|
| El docente debe estar habilitado para la asignatura | `teacher_not_qualified` |
| El docente debe estar activo | `teacher_inactive` |
| La carga semanal resultante no puede superar la carga máxima del docente | `teacher_overloaded` |
| No se modifican grupos ni asignaciones de un periodo cerrado | `period_closed` |
| No se inactiva un docente con asignaciones vigentes | `teacher_has_assignments` |
| No se retira a un docente la habilitación de una asignatura que dicta | `subject_in_use` |
| No se inactiva una asignatura programada en periodos abiertos | `subject_in_use` |
| No se inactiva un grupo con docentes asignados | `group_has_assignments` |
| Código de grupo único por sede y periodo; documento único por institución | validación 422 |

Las asignaciones concurrentes se serializan con `SELECT … FOR UPDATE` sobre la oferta y el docente.

## Permisos

| Permiso | Superadmin | Admin | Rector | Coordinador | Secretaría | Docente |
|---|---|---|---|---|---|---|
| `teachers.view` / `create` / `update` / `delete` | ✔ | ✔ | ver | ver | ver | solo `view_own` |
| `groups.view` / `create` / `update` / `delete` | ✔ | ✔ | ver | ver | ver | — |
| `academic_structure.*` (asignaturas) | ✔ | ✔ | ver | ver | ver | — |
| `teaching_assignments.view` | ✔ | ✔ | ✔ | ✔ | ✔ | — |
| `teaching_assignments.manage` (asignar docentes) | ✔ | ✔ | — | ✔ | — | — |

Crear la cuenta de acceso de un docente exige además `users.create` y `users.assign_roles`, y aplica las reglas anti-escalamiento de la Fase 1.

## Endpoints nuevos (`/api/v1`)

| Método y ruta | Descripción |
|---|---|
| `GET academic-catalog` | Periodos (con el vigente), programas y grados, sedes, jornadas, áreas, tipos de vinculación, estados, tipos de documento |
| `GET/POST subjects`, `GET/PUT subjects/{id}`, `PATCH subjects/{id}/status` | Asignaturas. Filtros: `search`, `filter[knowledge_area_id]`, `filter[is_active]` |
| `GET/POST teachers`, `GET/PUT teachers/{id}`, `PATCH teachers/{id}/status` | Docentes. El listado incluye `period_hours`; el detalle incluye `assignments` del periodo y `user` (cuenta vinculada). Filtros: `search` (nombre, documento, código), `filter[status]`, `filter[subject_id]`, `filter[campus_id]`, `academic_period_id` |
| `GET/POST groups`, `GET/PUT groups/{id}`, `PATCH groups/{id}/status` | Grupos. Por defecto del periodo vigente. Filtros: `filter[academic_period_id]`, `filter[campus_id]`, `filter[shift_id]`, `filter[pending_teachers]=1`. El detalle incluye `offerings` con su docente |
| `POST groups/{id}/subjects` | `{subjects: [{subject_id, weekly_hours?}]}` (idempotente) |
| `GET subject-offerings/{id}/candidates` | Docentes habilitados con `assigned_hours`, `max_weekly_hours`, `eligible` y `reason` |
| `PUT subject-offerings/{id}/teacher` | `{teacher_id}`: asigna o reasigna (cierra la anterior) |
| `DELETE subject-offerings/{id}/teacher` | Retira el docente (conserva el historial) |
| `PATCH subject-offerings/{id}` | `{weekly_hours}`: valida la carga del docente asignado |
| `DELETE subject-offerings/{id}` | Retira la asignatura del grupo (con historial queda `cancelled`) |

`GET auth/me` incluye ahora `teacher_id` cuando la cuenta está vinculada a un docente.

## Dashboard

Nuevos indicadores con datos reales: **Docentes activos**, **Grupos activos** (con cupos), **Asignaturas sin docente** (con porcentaje asignado), **Carga semanal por docente** y, para el docente, **Mi carga académica**.

## Datos de demostración

Una institución ficticia de básica secundaria y media con Año lectivo 2026 (en curso) y 2027 (en planeación), grados de sexto a undécimo, 13 asignaturas de las áreas de la Ley 115, 9 docentes (8 de tiempo completo con 22 h y una de hora cátedra con 12 h) y 7 grupos. El seeder asigna docentes respetando la carga máxima. Quedan **6 asignaturas sin docente**: algunas a propósito y otras porque los docentes habilitados ya no tienen horas disponibles, que es justo lo que el módulo debe mostrar. La cuenta `docente@sige.test` está vinculada a la docente Paula Restrepo.

## Verificación

| Suite | Resultado |
|---|---|
| Backend (`php artisan test`, MySQL) | **72 pruebas, 407 aserciones**: 31 nuevas para este módulo |
| Frontend (`npm test`) | **9 pruebas**: 2 nuevas sobre la asignación desde el grupo |
| Navegador real (`node e2e/academico.cjs`) | **15/15**, capturas `docs/evidencias/10` a `20` |
| Regresión Fase 1 (`node e2e/fase1.cjs`) | **17/17** |

Defectos encontrados y corregidos durante la verificación:
1. Los mensajes de validación de Laravel salían en inglés (faltaba `lang/es`). Se agregaron las traducciones y los nombres de campo en español.
2. Un correo largo se superponía al celular en el perfil del docente.
3. Las migas de pan mostraban identificadores (`#7`) en lugar del grupo o el docente.
4. El nombre de los grupos sembrados salía como "Sexto 2" en lugar de "Sexto B".

## Pendiente (siguientes pasos de la Fase 3)

- Horarios: días, horas y aula de cada asignatura, con validación de choques de docente, grupo y aula, y respeto de la disponibilidad del docente.
- Generación de sesiones de clase concretas a partir del horario.
- CRUD de la estructura académica restante desde la interfaz (años, periodos, programas, grados, sedes, jornadas, aulas). Hoy se cargan por seeder y se consultan en `academic-catalog`.
- Matrículas de estudiantes en los grupos.
