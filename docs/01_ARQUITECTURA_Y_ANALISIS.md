# Kernel Aula — Sistema Integral de Gestión Educativa
## Análisis técnico y funcional (Entregable previo a la construcción)

> Versión 1.0 · Fase 1 · Documento vivo: se actualiza al cerrar cada fase.

Índice

- A. Arquitectura tecnológica y justificación
- B. Módulos, relaciones y dependencias (incluye análisis funcional)
- C. Modelo de base de datos MySQL y diagrama entidad-relación (diccionario completo en `02_DICCIONARIO_DE_DATOS.md`)
- D. Estructura de carpetas de Laravel y React
- E. Matriz de roles y permisos
- F. Diseño del dashboard principal
- G. Cronograma de construcción por fases
- H. Propuesta de MVP
- Anexos: mapa de navegación, diseño de endpoints, criterios de aceptación por módulo

---

## A. Arquitectura tecnológica y justificación

### A.1 Vista general

```
┌──────────────────────────┐   ┌──────────────────────────┐
│ SPA web (React + TS)     │   │ App móvil futura         │
│ Vite · Router · TanStack │   │ React Native + Expo      │
│ Cookie de sesión + CSRF  │   │ Token Bearer (Sanctum)   │
└────────────┬─────────────┘   └────────────┬─────────────┘
             │ HTTPS  /api/v1  (JSON)        │
┌────────────▼──────────────────────────────▼─────────────┐
│ Laravel 13 — Monolito modular                            │
│  Http (Controllers delgados · FormRequests · Resources)  │
│  Policies + Spatie Permission (autorización)             │
│  Servicios de dominio (reglas académicas, transacciones) │
│  Eventos → Listeners → Colas (notificaciones, reportes)  │
│  Auditoría transversal                                   │
└──────┬───────────────────┬──────────────────┬────────────┘
       │                   │                  │
  ┌────▼────┐        ┌─────▼─────┐      ┌─────▼──────┐
  │ MySQL 8 │        │ Cola (DB  │      │ Almacenam. │
  │ InnoDB  │        │ → Redis)  │      │ privado S3 │
  └─────────┘        └───────────┘      └────────────┘
```

### A.2 Decisiones y justificación

| Decisión | Elección | Justificación |
|---|---|---|
| Estilo arquitectónico | **Monolito modular** | Un solo despliegue, transacciones ACID entre matrícula/asistencia/notas, equipo pequeño. Los módulos se separan por carpetas y contratos de servicio; si un módulo llegara a necesitar escalar aparte (p. ej. reportes), ya tiene fronteras claras. Microservicios no se justifican hoy. |
| Backend | Laravel 13.x (PHP ≥ 8.3) | Versión estable vigente al iniciar. Eloquent, colas, políticas, validación y pruebas integradas. |
| Autenticación | **Sanctum** en dos modos | Web: sesión con cookie `HttpOnly` + `XSRF-TOKEN` (no hay token expuesto a JavaScript → mitiga XSS). Móvil: token personal por dispositivo (`device_name`), revocable, con expiración configurable. Mismo endpoint `/api/v1/auth/login`. |
| Autorización | Spatie Permission + Policies | Spatie da roles/permisos granulares (`modulo.accion`). Las Policies agregan la regla **sobre el registro** (p. ej. “el docente solo califica sus asignaciones”). Las restricciones por sede/periodo/grupo se modelan con *alcances de usuario* (`user_scopes`, Fase 2). |
| Lógica de negocio | Servicios en `app/Modules/*/Services` | Controladores delgados; las reglas (conflictos de horario, cálculo de notas, cierres) viven en servicios testeables y reutilizables por web y móvil. |
| API | REST `/api/v1`, JSON uniforme | Contratos estables para dos clientes. Versionar permite evolucionar sin romper la app móvil. |
| Base de datos | MySQL 8, InnoDB, `utf8mb4_unicode_ci` | Integridad referencial, índices compuestos, `CHECK` constraints (MySQL ≥ 8.0.16). |
| Identidad | Tabla `people` separada | Una persona puede ser estudiante, acudiente y usuario a la vez sin duplicar datos. `users` es solo la cuenta de acceso; `students`/`teachers`/`guardians` son la participación. |
| Colas | Driver `database` → Redis en producción | Notificaciones, importaciones Excel y reportes pesados no bloquean la petición. |
| Frontend | React 19 + TypeScript + Vite | Tipado estricto, build rápido. |
| UI | Tailwind CSS v4 + shadcn/ui (Radix) | Componentes accesibles, código propio (no dependencia opaca), tema por variables CSS para colores institucionales. |
| Datos remotos | TanStack Query | Caché, reintentos, invalidación tras mutaciones, estados de carga/error consistentes. |
| Formularios | React Hook Form + Zod | Validación tipada en cliente; el backend vuelve a validar siempre (FormRequest). |
| Gráficos | Recharts | Mantenido, compatible con React 19, SVG accesible. |
| Móvil | React Native + Expo (futuro) | Comparte tipos y contratos de la API; reutiliza TanStack Query y Zod. |

### A.3 Principios transversales

1. **El backend es la única fuente de verdad.** Ocultar un botón es cortesía de UX; la regla real está en Policy/servicio.
2. **Nada histórico se borra físicamente** (notas, asistencias, matrículas): estados + `SoftDeletes` + `RESTRICT` en FKs.
3. **Operaciones críticas en transacción** (`DB::transaction`) y auditadas (`audit_logs`).
4. **Parametrizable antes que codificado**: escalas, cortes, ponderaciones, umbrales de alerta y tipos de periodo son datos, no constantes.
5. **Multi-sede desde el día 1**: casi todas las tablas cuelgan de `institution_id` y, cuando aplica, `campus_id`.
6. **Datos ficticios** en seeders y pruebas (Faker `es_ES`/nombres sintéticos, documentos con prefijo de prueba).

### A.4 Formato estándar de respuestas

```jsonc
// Éxito (recurso)
{ "data": { ... } }
// Éxito (colección paginada)
{ "data": [ ... ], "meta": { "current_page": 1, "per_page": 15, "total": 120, "last_page": 8 }, "links": { ... } }
// Error
{ "message": "Los datos enviados no son válidos.", "code": "validation_error", "errors": { "email": ["..."] } }
```

Códigos: `unauthenticated` (401), `forbidden` (403), `not_found` (404), `validation_error` (422), `too_many_requests` (429), `conflict` (409, p. ej. choque de horario), `server_error` (500, sin trazas en producción).

Convenciones de listados: `?page=`, `?per_page=` (máx. 100), `?search=`, `?sort=campo` / `?sort=-campo`, `?filter[campo]=valor`.

---

## B. Módulos principales y relaciones

### B.1 Análisis funcional resumido

| # | Módulo | Actor principal | Proceso que resuelve | Salidas |
|---|---|---|---|---|
| M0 | Núcleo (auth, usuarios, roles, auditoría, configuración) | Superadmin, Admin | Acceso seguro y gobierno del sistema | Cuentas, bitácora |
| M1 | Dashboard | Todos | Visión rápida según rol | Indicadores, gráficos |
| M2 | Estudiantes | Secretaría | Expediente e identidad del estudiante | Ficha, historial |
| M3 | Docentes | Admin, Coordinación | Hoja de vida, disponibilidad, idoneidad | Carga académica |
| M4 | Estructura académica | Admin | Años, periodos, programas, niveles, asignaturas, sedes, aulas, jornadas, escalas | Catálogos |
| M5 | Matrículas | Secretaría | Vincular estudiante ↔ periodo ↔ grupo ↔ asignaturas | Matrícula, movimientos |
| M6 | Programación académica | Coordinación | Asignar docente, aula, horario; validar conflictos | Horarios, sesiones |
| M7 | Asistencia estudiantil | Docente | Registro por sesión | % asistencia, alertas |
| M8 | Asistencia docente | Docente, Coordinación | Ejecución real vs. programada | Cumplimiento |
| M9 | Calificaciones | Docente, Coordinación | Evaluación ponderada, cierre, publicación | Planilla, consolidados |
| M10 | Actividades y planeación | Docente | Actividades, temas, entregas | Agenda académica |
| M11 | Permisos y justificaciones | Estudiante, Acudiente, Docente, Coordinación | Flujo de solicitud-aprobación | Historial |
| M12 | Seguimiento académico | Coordinación | Alertas tempranas, planes de mejora | Intervenciones |
| M13 | Portal estudiantil | Estudiante | Autoconsulta | — |
| M14 | Portal de acudientes | Acudiente | Consulta autorizada | — |
| M15 | Notificaciones | Sistema | Entrega interna/correo; futuro push/WhatsApp | Avisos |
| M16 | Reportes | Directivos | Exportación Excel/CSV/PDF | Archivos |
| M17 | Configuración y auditoría | Superadmin | Parámetros, respaldo, retención | — |

### B.2 Mapa de dependencias

```mermaid
flowchart LR
  M0[Núcleo: Auth/Roles/Auditoría] --> M4[Estructura académica]
  M0 --> M2[Estudiantes]
  M0 --> M3[Docentes]
  M4 --> M5[Matrículas]
  M2 --> M5
  M4 --> M6[Programación]
  M3 --> M6
  M5 --> M7[Asistencia estudiantil]
  M6 --> M7
  M6 --> M8[Asistencia docente]
  M5 --> M9[Calificaciones]
  M6 --> M9
  M9 --> M10[Actividades]
  M7 --> M11[Permisos y justificaciones]
  M8 --> M11
  M7 --> M12[Seguimiento]
  M9 --> M12
  M12 --> M15[Notificaciones]
  M11 --> M15
  M9 --> M15
  M7 & M9 & M6 --> M16[Reportes]
  M7 & M9 & M5 --> M1[Dashboard]
  M2 & M5 & M7 & M9 --> M13[Portal estudiante]
  M13 --> M14[Portal acudiente]
```

Regla de construcción: un módulo solo se inicia cuando sus dependencias cumplen criterios de aceptación.

### B.3 Conceptos clave del dominio

- **Programación recurrente (`schedules`)** ≠ **sesión concreta (`class_sessions`)**. La programación dice “martes 7:00–8:40 durante el periodo”; un job genera una sesión por fecha con ID propio, a la que se asocian asistencia, ejecución docente y actividades. Reprogramar o cancelar afecta la sesión, no la regla.
- **Matrícula (`enrollments`)** es por estudiante y periodo; su historial (cambios de grupo, retiros, reintegros) vive en `enrollment_movements`. Asistencia y notas cuelgan de `student_subject_enrollments`, por lo que sobreviven a cambios de grupo.
- **Oferta (`subject_offerings`)**: asignatura × periodo × grupo (colegio) o asignatura × periodo sin grupo (educación superior, inscripción abierta). La **asignación docente** (`teaching_assignments`) liga oferta y docente.

---

## C. Modelo de base de datos MySQL

### C.1 Convenciones

- PK `id BIGINT UNSIGNED AUTO_INCREMENT`; FKs `*_id BIGINT UNSIGNED`.
- `created_at`, `updated_at` en todas; `deleted_at` (soft delete) en entidades maestras.
- Estados como `VARCHAR(30)` validados por *enum* PHP (más fácil de evolucionar que `ENUM` de MySQL) + `CHECK` cuando el conjunto es estable.
- Montos/notas `DECIMAL(6,3)` (nunca `FLOAT`).
- Política de borrado: `RESTRICT` por defecto; `CASCADE` solo en tablas puramente dependientes (pivotes, detalle sin valor histórico).

### C.2 Diagrama entidad-relación (núcleo académico)

```mermaid
erDiagram
  institutions ||--o{ campuses : tiene
  institutions ||--o{ academic_years : define
  institutions ||--o{ programs : ofrece
  institutions ||--o{ shifts : jornadas
  campuses ||--o{ classrooms : contiene
  academic_years ||--o{ academic_periods : divide
  programs ||--o{ academic_levels : niveles
  knowledge_areas ||--o{ subjects : agrupa
  academic_levels ||--o{ curriculum_subjects : plan
  subjects ||--o{ curriculum_subjects : en

  people ||--o| users : "cuenta de acceso"
  people ||--o| students : participa
  people ||--o| teachers : participa
  people ||--o| guardians : participa
  students ||--o{ student_guardians : ""
  guardians ||--o{ student_guardians : ""

  academic_periods ||--o{ academic_groups : ""
  academic_levels ||--o{ academic_groups : ""
  campuses ||--o{ academic_groups : ""
  shifts ||--o{ academic_groups : ""

  students ||--o{ enrollments : "por periodo"
  academic_periods ||--o{ enrollments : ""
  academic_groups ||--o{ enrollments : ""
  enrollments ||--o{ enrollment_movements : historial
  enrollments ||--o{ student_subject_enrollments : inscribe

  subjects ||--o{ subject_offerings : ""
  academic_periods ||--o{ subject_offerings : ""
  academic_groups ||--o{ subject_offerings : ""
  subject_offerings ||--o{ student_subject_enrollments : ""
  subject_offerings ||--o{ teaching_assignments : ""
  teachers ||--o{ teaching_assignments : ""
  teachers ||--o{ teacher_availabilities : ""

  teaching_assignments ||--o{ schedules : recurrente
  classrooms ||--o{ schedules : ""
  schedules ||--o{ class_sessions : genera
  teaching_assignments ||--o{ class_sessions : ""
  class_sessions ||--o{ attendance_records : ""
  student_subject_enrollments ||--o{ attendance_records : ""
  class_sessions ||--o| teacher_session_records : ejecucion

  academic_periods ||--o{ assessment_periods : cortes
  assessment_periods ||--o{ assessment_categories : ""
  subject_offerings ||--o{ assessments : ""
  assessment_periods ||--o{ assessments : ""
  assessments ||--o{ grades : ""
  student_subject_enrollments ||--o{ grades : ""
  grades ||--o{ grade_change_requests : ""
  student_subject_enrollments ||--o{ final_grades : resultados
  grading_scales ||--o{ grading_scale_levels : desempeños
```

```mermaid
erDiagram
  users ||--o{ model_has_roles : ""
  roles ||--o{ model_has_roles : ""
  roles ||--o{ role_has_permissions : ""
  permissions ||--o{ role_has_permissions : ""
  users ||--o{ model_has_permissions : ""
  users ||--o{ user_scopes : "alcance sede/grupo"
  users ||--o{ audit_logs : actor
  users ||--o{ login_attempts : ""
  people ||--o{ leave_requests : solicita
  leave_requests ||--o{ leave_request_approvals : flujo
  students ||--o{ academic_alerts : ""
  alert_rules ||--o{ academic_alerts : origina
  academic_alerts ||--o{ academic_followups : seguimiento
  users ||--o{ notifications : recibe
  institutions ||--o{ announcements : publica
  institutions ||--o{ institution_settings : parametros
  people ||--o{ data_consents : autoriza
```

`attachments` es polimórfica (`attachable_type`, `attachable_id`) y sirve a estudiantes, docentes, solicitudes, actividades y seguimientos.

### C.3 Restricciones de integridad relevantes

| Regla | Implementación |
|---|---|
| Un estudiante, una matrícula por periodo | `UNIQUE (student_id, academic_period_id)` en `enrollments` |
| Sin doble inscripción a la misma oferta | `UNIQUE (enrollment_id, subject_offering_id)` |
| Una sesión por programación y fecha | `UNIQUE (schedule_id, session_date)` |
| Una asistencia por estudiante y sesión | `UNIQUE (class_session_id, student_subject_enrollment_id)` |
| Una nota por actividad y estudiante | `UNIQUE (assessment_id, student_subject_enrollment_id)` |
| Hora fin > hora inicio | `CHECK (end_time > start_time)` en `schedules`, `class_sessions`, `teacher_availabilities` |
| Ponderaciones válidas | `CHECK (weight > 0 AND weight <= 100)`; suma = 100 validada en servicio antes de cierre |
| Nota dentro de escala | Validación en servicio contra `grading_scales.min/max` (la escala es parametrizable) |
| Conflictos de horario (docente, grupo, aula) | `ScheduleConflictService` dentro de transacción con `SELECT … FOR UPDATE` |
| Documento de identidad único | `UNIQUE (institution_id, document_type, document_number)` en `people` |
| Historial intocable | FKs `RESTRICT` desde notas/asistencias hacia matrícula, sesión y oferta |

Diccionario de datos completo (columnas, tipos, PK, FK, índices, restricciones, relaciones, política de eliminación) en **`02_DICCIONARIO_DE_DATOS.md`**.

---

## D. Estructura de carpetas

### D.1 Backend Laravel

```
backend/
├── app/
│   ├── Enums/                      # Estados y tipos compartidos
│   ├── Http/
│   │   ├── Controllers/Api/V1/     # Controladores delgados por recurso
│   │   ├── Middleware/
│   │   ├── Requests/V1/            # FormRequests (validación)
│   │   └── Resources/V1/           # Transformadores JSON (contrato)
│   ├── Models/                     # Eloquent
│   ├── Policies/                   # Autorización por registro
│   ├── Services/                   # Servicios transversales (Auditoría, Dashboard…)
│   ├── Modules/                    # (desde Fase 2) Dominio por módulo
│   │   ├── Academic/   {Services, Actions, Events, Jobs}
│   │   ├── Enrollment/
│   │   ├── Scheduling/
│   │   ├── Attendance/
│   │   └── Grading/
│   ├── Support/                    # ApiResponse, helpers
│   └── Providers/
├── config/permission.php, sanctum.php, cors.php
├── database/
│   ├── migrations/
│   ├── factories/
│   └── seeders/                    # Catálogo de permisos, roles, demo ficticia
├── routes/api.php                  # /api/v1/...
├── tests/Feature/Api/V1/           # Pruebas por endpoint
└── tests/Unit/                     # Reglas de dominio
```

### D.2 Frontend React

```
frontend/src/
├── app/            # Router, providers (QueryClient, Auth, Theme)
├── components/
│   ├── ui/         # shadcn/ui (Button, Card, Table, Dialog…)
│   ├── layout/     # AppLayout, Sidebar, Topbar, Breadcrumbs
│   └── common/     # DataTable, EmptyState, ErrorState, PageHeader, Can
├── features/       # Un directorio por módulo
│   ├── auth/       {api.ts, hooks.ts, LoginPage.tsx, schemas.ts}
│   ├── dashboard/
│   ├── users/
│   ├── roles/
│   └── audit/
├── lib/            # api client (axios), utils, permisos
├── types/          # Tipos de contrato API
└── test/           # setup de Vitest
```

La carpeta `features/*/api.ts` + `types/` está pensada para extraerse a un paquete compartido con la app React Native.

---

## E. Matriz de roles y permisos

Permisos con convención `modulo.accion`. Acciones: `view` (consultar), `create`, `update`, `delete`, `approve`, `export`, `close` (cerrar procesos), y especiales `view_own` (solo registros propios/vinculados), `manage` (configurar).

Leyenda: **T** total · **P** propio/limitado por alcance · **C** consulta · — sin acceso

| Módulo | Superadmin | Admin inst. | Rector | Coordinador | Secretaría | Docente | Estudiante | Acudiente | Administrativo |
|---|---|---|---|---|---|---|---|---|---|
| Dashboard | T | T | T | T | T | P | P | P | P |
| Usuarios | T | T (sin superadmin) | C | — | C | — | — | — | — |
| Roles y permisos | T | C + asignar | — | — | — | — | — | — | — |
| Auditoría | T | C | C | — | — | — | — | — | — |
| Estructura académica | T | T | C | C | C | — | — | — | — |
| Estudiantes | T | T | C | C | T | P (sus grupos) | P (propio) | P (vinculados) | C* |
| Docentes | T | T | C | C | C | P (propio) | — | — | — |
| Matrículas | T | T | C | C | T | — | P | P | — |
| Programación académica | T | T | C | T + aprobar excepciones | C | P (su horario) | P | P | — |
| Asistencia estudiantes | T | C | C | T + corregir | C | P (sus sesiones) | P | P | — |
| Asistencia docente | T | C | C | T | — | P | — | — | — |
| Calificaciones | T | C | C | C + aprobar cambios + cerrar | C | P (sus asignaciones) | P (publicadas) | P (publicadas) | — |
| Actividades | T | C | C | C | — | P | P | P | — |
| Permisos/justificaciones | T | C | C | aprobar | C | crear + P | crear + P | crear + P | crear |
| Seguimiento académico | T | C | C | T | — | crear + P | — | P (no confidencial) | — |
| Comunicaciones | T | T | T | T | T | P (sus grupos) | C | C | C |
| Reportes | T | T | T | T | P | P | P | P | P* |
| Configuración | T | T (no técnica) | — | — | — | — | — | — | — |

\* Según permisos individuales otorgados.

Reglas duras (validadas en backend):

1. Nadie modifica sus propios roles ni permisos directos.
2. Solo un superadministrador asigna o retira el rol `superadministrador` y edita roles de sistema.
3. Un usuario solo puede otorgar permisos que él mismo posee.
4. No se puede desactivar el último superadministrador activo.
5. Docente: Policy verifica `teaching_assignments.teacher_id = user.person.teacher.id` antes de asistencia/notas.
6. Estudiante/acudiente: Policy verifica propiedad o vínculo `student_guardians` con `can_view_academic = 1`.

El catálogo completo de permisos está en `backend/app/Support/PermissionCatalog.php`.

---

## F. Diseño del dashboard principal

```
┌ Topbar: [☰] Buscar…                     [Periodo ▾] [🔔 3] [Avatar ▾] ┐
├ Sidebar ─┬──────────────────────────────────────────────────────────┤
│ Dashboard│ Inicio > Dashboard                                         │
│ Estudian.│ Filtros: [Sede ▾] [Programa ▾] [Grupo ▾] [Rango fechas]    │
│ Docentes │ ┌KPI──────┐┌KPI──────┐┌KPI──────┐┌KPI──────┐               │
│ …        │ │Est.activ││Doc.activ││Asist.hoy││Riesgo    │               │
│          │ └─────────┘└─────────┘└─────────┘└──────────┘               │
│          │ ┌ Asistencia últimos 30 días (línea) ┐┌ Promedio por prog ┐ │
│          │ └────────────────────────────────────┘└───────────────────┘ │
│          │ ┌ Clases de hoy (tabla) ─────────────┐┌ Pendientes ───────┐ │
│          │ │ sin registrar asistencia resaltadas││ permisos, cambios │ │
└──────────┴──────────────────────────────────────────────────────────┘
```

Diseño técnico: `GET /api/v1/dashboard/summary?campus_id=&period_id=&from=&to=` devuelve `{ widgets: [{ key, type: "kpi"|"series"|"table", title, value, ... }] }`. Cada módulo registra **proveedores de indicadores** (`DashboardWidgetProvider`) con el permiso requerido; el servicio solo ejecuta los proveedores autorizados para el usuario. Así:

- Fase 1 entrega widgets reales del núcleo (usuarios activos, distribución por rol, accesos fallidos 24 h, actividad de auditoría 14 días).
- Cada fase posterior añade su proveedor (estudiantes activos, asistencia del día, riesgo académico…) sin tocar el frontend: la UI renderiza por `type`.
- Docente/estudiante/acudiente reciben widgets “propios” (mis clases de hoy, mi asistencia, mis notas).

---

## G. Cronograma por fases (estimado para 1–2 desarrolladores)

| Fase | Semanas | Contenido | Salida verificable |
|---|---|---|---|
| 1 | 1–2 | Arquitectura, proyectos, MySQL, auth SPA+token, roles/permisos, auditoría, layout, dashboard básico | Login, usuarios, roles, bitácora, dashboard con datos reales; pruebas verdes |
| 2 | 3–5 | Personas, estudiantes, docentes, acudientes, sedes, aulas, jornadas, años/periodos, programas/niveles, áreas/asignaturas, plan de estudios, grupos, importación Excel | CRUDs completos con Policies y pruebas |
| 3 | 6–8 | Matrículas y movimientos, oferta, asignación docente, disponibilidad, horarios con validación de conflictos, generación de sesiones, calendarios | Horario por docente/grupo/aula sin conflictos |
| 4 | 9–10 | Asistencia estudiantil por sesión, ejecución docente, correcciones auditadas, indicadores | Planilla de asistencia, % y alertas de ausentismo |
| 5 | 11–13 | Escalas, cortes, categorías, actividades evaluativas, planilla de notas, cálculo, publicación, cierre, solicitudes de cambio | Planilla de notas, cierre bloqueante, auditoría |
| 6 | 14–16 | Permisos y justificaciones, seguimiento y alertas parametrizables, notificaciones (interna + correo), reportes Excel/CSV/PDF, portales estudiante/acudiente | Flujos de aprobación, reportes descargables |
| 7 | 17–18 | Pruebas integrales, rendimiento (índices, caché), endurecimiento de seguridad, despliegue, OpenAPI final, SDK de contratos para React Native | Checklist de producción |

---

## H. Propuesta de MVP

Objetivo: que una institución piloto opere un periodo académico real con **usuarios, docentes, estudiantes, grupos, programación, asistencia y calificaciones**.

Incluye (Fases 1–5 recortadas):

1. Login web, roles base y gestión de usuarios (Fase 1).
2. Una institución, N sedes, jornadas, un año con sus periodos, programas/niveles, asignaturas, grupos.
3. Estudiantes y docentes con CRUD + importación Excel de estudiantes.
4. Matrícula por periodo con asignación a grupo e inscripción automática a las asignaturas del plan del nivel.
5. Programación recurrente con validación de conflictos docente/grupo/aula y generación de sesiones.
6. Asistencia por sesión (marcar todos presentes + excepciones) y reporte por grupo.
7. Cortes con ponderación, actividades evaluativas, planilla de notas con cálculo en tiempo real, cierre de corte.
8. Dashboard con indicadores de esos módulos; exportación CSV de listados.

Fuera del MVP: portales de acudiente, seguimiento con planes de mejora, PDF avanzados, WhatsApp/push, LMS.

---

## Anexo 1. Mapa de navegación

```
/login
/ (AppLayout, requiere sesión)
├── /dashboard                         dashboard.view
├── /estudiantes  [/nuevo, /:id, /:id/editar, /importar]       students.view
├── /docentes     [/nuevo, /:id, /:id/horario]                 teachers.view
├── /matriculas   [/nueva, /:id]                               enrollments.view
├── /estructura   /programas /asignaturas /periodos /sedes /aulas /jornadas /escalas   academic_structure.view
├── /grupos       [/:id]                                       groups.view
├── /programacion [/nueva, /:id]                               schedules.view
├── /horarios     ?vista=docente|grupo|aula&id=                schedules.view
├── /asistencia   /sesiones/:id                                attendance.view
├── /calificaciones /ofertas/:id/planilla                      grades.view
├── /actividades                                               activities.view
├── /solicitudes  [/nueva, /:id]                               leave_requests.view
├── /seguimiento  [/alertas, /:id]                             followups.view
├── /comunicaciones                                            announcements.view
├── /reportes                                                  reports.view
├── /usuarios     [/:id]                                       users.view
├── /roles        [/:id]                                       roles.view
├── /auditoria                                                 audit.view
├── /configuracion                                             settings.view
├── /mi-portal (estudiante/acudiente)                          portal.view
├── /403  /404
```

El menú lateral solo muestra rutas cuyo permiso posee el usuario **y** cuyo módulo ya está implementado.

## Anexo 2. Diseño de endpoints (`/api/v1`)

| Recurso | Endpoints | Fase |
|---|---|---|
| Auth | `POST auth/login`, `POST auth/logout`, `GET auth/me`, `GET auth/tokens`, `DELETE auth/tokens/{id}` | 1 |
| Usuarios | `GET/POST users`, `GET/PUT users/{id}`, `PATCH users/{id}/status`, `PUT users/{id}/roles`, `PUT users/{id}/permissions` | 1 |
| Roles | `GET/POST roles`, `GET/PUT roles/{id}`, `PATCH roles/{id}/status`, `GET permissions` | 1 |
| Auditoría | `GET audit-logs` | 1 |
| Dashboard | `GET dashboard/summary` | 1 (+ cada fase) |
| Institución | `GET/PUT institution`, `GET/POST campuses`, `classrooms`, `shifts`, `modalities` | 2 |
| Académico | `academic-years`, `academic-periods` (+ `PATCH {id}/status`), `programs`, `academic-levels`, `knowledge-areas`, `subjects`, `curriculum-subjects`, `groups` | 2 |
| Personas | `students` (+ `POST students/import`, `GET students/{id}/history`), `teachers` (+ `availability`, `schedule`, `workload`), `guardians` | 2 |
| Matrículas | `enrollments`, `POST enrollments/{id}/movements` (cambio de grupo, retiro, reintegro), `student-subject-enrollments` | 3 |
| Programación | `subject-offerings`, `teaching-assignments`, `schedules` (+ `POST schedules/check-conflicts`), `class-sessions` (+ `PATCH {id}/cancel`, `POST {id}/reschedule`, `POST {id}/substitute`), `calendar?view=teacher|group|classroom` | 3 |
| Asistencia | `GET class-sessions/{id}/attendance`, `PUT class-sessions/{id}/attendance` (bulk), `PATCH attendance/{id}` (corrección), `GET attendance/summary` | 4 |
| Ejecución docente | `POST class-sessions/{id}/teacher-record`, `GET teacher-compliance` | 4 |
| Evaluación | `grading-scales`, `assessment-periods` (+ `close`), `assessment-categories`, `assessments`, `GET subject-offerings/{id}/gradebook`, `PUT grades` (bulk), `grade-change-requests` (+ `approve`/`reject`), `POST subject-offerings/{id}/publish` | 5 |
| Solicitudes | `leave-requests` (+ `approve`, `reject`, `cancel`) | 6 |
| Seguimiento | `alert-rules`, `academic-alerts`, `academic-followups` | 6 |
| Notificaciones | `GET notifications`, `PATCH notifications/{id}/read`, `POST notifications/read-all`, `notification-preferences`, `announcements` | 6 |
| Reportes | `GET reports` (catálogo), `POST reports/{key}` → job, `GET reports/runs/{id}/download` | 6 |
| Portal | `GET me/schedule`, `me/grades`, `me/attendance`, `me/activities`, `me/students` (acudiente) | 6 |

## Anexo 3. Criterios de aceptación por módulo

| Módulo | Criterios (todos con prueba automatizada) |
|---|---|
| M0 Núcleo | Login web por cookie y móvil por token; 5 intentos fallidos/min → 429 y registro en `login_attempts`; usuario inactivo no entra; logout invalida sesión/token; `me` devuelve roles y permisos efectivos; nadie edita sus propios privilegios; solo superadmin asigna superadmin; cambios de roles quedan en `audit_logs`. |
| M1 Dashboard | Respuesta solo con widgets autorizados; datos coinciden con la BD; filtros aplicados en servidor. |
| M2 Estudiantes | CRUD con validación de duplicados por documento; inactivar no borra; importación reporta filas inválidas sin abortar las válidas; docente solo ve estudiantes de sus grupos. |
| M3 Docentes | CRUD; disponibilidad sin solapamientos; carga académica = suma de horas de asignaciones vigentes. |
| M4 Estructura | Periodos dentro del año y sin solapamiento; no se borra un periodo con matrículas; escalas con min < aprobación ≤ max. |
| M5 Matrículas | Única por estudiante/periodo; respeta cupo del grupo; periodo cerrado rechaza matrícula; cambio de grupo conserva notas y asistencia; movimientos auditados. |
| M6 Programación | Rechaza (409) choque de docente, grupo o aula y horario fuera de disponibilidad o del periodo; excepción solo con permiso `schedules.override` y motivo; genera una sesión única por fecha. |
| M7 Asistencia | Solo docente asignado (o sustituto autorizado) registra; un registro por estudiante/sesión; corrección posterior exige permiso y queda en historial; % calculado correctamente. |
| M8 Asistencia docente | Registro único por sesión; reporte programadas vs. ejecutadas cuadra. |
| M9 Calificaciones | Notas dentro de la escala; pesos suman 100 antes del cierre; cálculo con redondeo configurado; corte cerrado bloquea edición ordinaria; cambio extraordinario requiere aprobación y deja auditoría. |
| M10 Actividades | Solo en ofertas asignadas; adjuntos privados con URL firmada. |
| M11 Solicitudes | Estados pendiente→aprobado/rechazado/cancelado; solo aprobador autorizado; aprobar no altera asistencia salvo regla explícita activada. |
| M12 Seguimiento | Alertas generadas según reglas parametrizadas; notas confidenciales invisibles para roles sin permiso. |
| M13/M14 Portales | Estudiante/acudiente nunca acceden a datos de otro estudiante (pruebas de IDOR); responsive a 360 px. |
| M15 Notificaciones | Envío por cola; respeta preferencias y consentimiento. |
| M16 Reportes | Mismo filtrado/autorización que la vista; exporta CSV/Excel/PDF. |
| M17 Configuración | Cambios auditados; respaldo documentado y restauración probada. |
