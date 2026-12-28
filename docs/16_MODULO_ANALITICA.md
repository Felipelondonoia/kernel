# Módulo Analítica y alerta temprana

Corresponde al módulo **Analítica y alerta temprana** de la propuesta (V1 · etapa 6). No pide datos nuevos: calcula todo en vivo a partir de lo que ya registran los otros módulos (notas con recuperaciones y homologaciones, asistencia, convivencia, entregas y pruebas). Solo se guardan los **seguimientos** a las alertas y las **reglas** del semáforo.

## Qué incluye

| Función | Detalle |
|---|---|
| Tablero | Para el corte elegido: promedio, porcentaje de estudiantes con alguna asignatura en Bajo, asistencia, situaciones de convivencia por tipo y conteo del semáforo. Gráfica del promedio por corte (con la nota mínima para aprobar) y distribución de desempeños según la escala, cada una con su tabla. |
| Mortalidad académica | Tablas por grupo, por asignatura y por docente: estudiantes, promedio y cuántos están en Bajo. Lista de las asignaturas de un grupo con más estudiantes en Bajo. |
| Filtros | Año lectivo, corte, grado y grupo. Si el corte está abierto, se avisa que las cifras son parciales. |
| Semáforo de riesgo | Cada estudiante queda en **rojo** (riesgo alto), **amarillo** (en observación) o **verde**. Siempre se muestran las causas, en frases claras: asignaturas en Bajo con su nota, porcentaje de fallas y en qué asignatura falta más, situación de convivencia, caída del promedio frente al corte anterior, trabajos vencidos sin entregar. |
| Acción sugerida | Según las causas: plan de apoyo académico, citación al acudiente, remisión a orientación o seguimiento del docente. |
| Seguimiento | Se registra la acción tomada, lo que se acordó (cifrado) y una fecha de revisión. Se guarda con una copia de las causas de ese momento. Una remisión a orientación avisa a orientación en la campana. El seguimiento aparece en la pestaña **Alertas** de la ficha del estudiante y en su línea de tiempo. |
| Reglas configurables | Coordinación ajusta los umbrales: cuántas asignaturas en Bajo y qué porcentaje de fallas ponen en rojo o amarillo, desde qué tipo de situación de convivencia, cuánta caída del promedio y cuántos trabajos vencidos. Cada cambio queda en la auditoría. |
| Comisión de evaluación y promoción | Consolidado de un grupo por corte o con la **definitiva del año**: nota por asignatura, promedio, puesto y asignaturas en Bajo. Con la definitiva se calcula el estado: promovido, pendiente de nivelación o no promovido. Se descarga en **Excel** y en **PDF** (horizontal, con espacio para firmas). |
| Reporte DANE | Insumo para el formulario C-600: matrícula por grado y sexo, por grado y edad (cumplida al inicio del año lectivo) y resultados del año (aprobados, pendientes de nivelación, no aprobados y retirados). Se descarga en Excel. **No reemplaza el formulario oficial.** |

### Reglas por defecto

| Condición | Rojo | Amarillo |
|---|---|---|
| Asignaturas en desempeño Bajo en el corte | 3 o más | 1 o más |
| Fallas sin excusa sobre las clases del corte | 20 % o más | 10 % o más |
| Situación de convivencia en el corte (como afectado, responsable o involucrado; no como testigo) | Tipo III | Tipo II |
| Caída del promedio frente al corte anterior | | 0,5 o más |
| Entregas o pruebas vencidas sin presentar | | 2 o más |
| **Promoción:** no es promovido quien pierde | 3 o más asignaturas | |

Un estudiante queda en el color más alto de las condiciones que cumpla. Con 1 o 2 asignaturas perdidas en la definitiva queda **pendiente de nivelación**. Las reglas de promoción del sistema institucional de evaluación (SIEE) de cada colegio pueden ser distintas; por eso son configurables.

## Permisos

| Permiso | Rectoría | Coordinación | Secretaría | Docente | Orientación |
|---|---|---|---|---|---|
| `analytics.view`: tablero y alertas de todo el colegio | ✓ | ✓ | | | |
| `analytics.view_own`: tablero y alertas de sus asignaturas y de los grupos que dirige | | | | ✓ | |
| `analytics.alerts`: alertas de todo el colegio | ✓ | ✓ | | | ✓ |
| `analytics.followup`: registrar seguimientos | | ✓ | | ✓ | ✓ |
| `analytics.configure`: cambiar las reglas | | ✓ | | | |
| `analytics.reports`: comisión de todo el colegio y reporte DANE | ✓ | ✓ | ✓ | | |

- El docente ve el consolidado de los grupos donde dicta; si no es el director del grupo, solo con sus asignaturas.
- El semáforo de un estudiante se calcula con **todas** sus asignaturas, aunque quien lo consulte dicte solo una. Así el color es el mismo para todos.
- Acudientes y estudiantes no tienen acceso.

## Privacidad (Ley 1581 de 2012)

- A quien no tiene permisos de convivencia (por ejemplo, el docente) la causa le llega como «Situación de convivencia en el corte (el detalle lo ven coordinación y orientación)», sin tipo ni código del caso.
- Las notas del seguimiento se guardan cifradas y no pasan a la auditoría, que solo registra la acción y el nivel.
- Las descargas (Excel y PDF) quedan en la auditoría.
- La línea de tiempo de la ficha muestra los seguimientos solo a quien tiene permisos de analítica.

## API

Todas bajo `/api/v1`, con sesión.

| Método y ruta | Uso |
|---|---|
| `GET analytics/options` | Años, cortes, grados y grupos disponibles; qué puede hacer el usuario. |
| `GET analytics/overview` | Tablero. Filtros: `academic_period_id`, `assessment_period_id`, `level_id`, `group_id`. |
| `GET analytics/alerts` | Semáforo. Además: `risk` (`red`, `yellow`, `green`, `pending` = con alerta y sin seguimiento) y `search`. |
| `GET analytics/students/{id}` | Alerta de un estudiante en un corte e historial de seguimiento. |
| `POST analytics/students/{id}/followups` | Registrar seguimiento: `action`, `notes` (10 a 2000 caracteres), `due_on`, `assessment_period_id`. |
| `GET` / `PUT analytics/rules` | Consultar o cambiar las reglas (el rojo no puede ser menor que el amarillo). |
| `GET analytics/commission` | Consolidado: `group_id` y `assessment_period_id` (id del corte o `final`). |
| `GET analytics/commission/export` | Lo mismo con `format=xlsx` o `format=pdf`. |
| `GET analytics/dane` y `GET analytics/dane/export` | Reporte estadístico y su Excel. |

Nuevas piezas en el backend: `app/Services/Analytics/` (`AnalyticsScope`, `ScoreMatrix`, `RiskService`, `OverviewService`, `CommissionService`, `DaneReport`, `FollowupService`, `AnalyticsRules`, `SpreadsheetExporter`), la tabla `risk_followups` y la vista `resources/views/analytics/commission.blade.php`. El Excel se genera con la librería `openspout/openspout`.

## Pantallas

- **Analítica** (`/analitica`), en el menú Académico, con las pestañas Tablero, Alertas, Comisión de evaluación y Reporte DANE (cada una según los permisos) y el botón **Reglas del semáforo**.
- Pestaña **Alertas** en la ficha del estudiante: semáforo del corte, causas, indicadores y el historial de seguimiento.

Las gráficas usan un solo color por serie y una rampa azul ordinal para los desempeños (validada en modo claro y oscuro). Cada gráfica trae su tabla con los mismos datos, y el semáforo siempre combina ícono y texto, nunca solo color.

## Datos de demostración

`DemoAnalyticsSeeder` (se ejecuta con `php artisan migrate:fresh --seed`):

- Aumenta la inasistencia de cinco estudiantes en noviembre para que aparezcan alertas por fallas (dos en rojo).
- Registra seis seguimientos sobre alertas rojas (citaciones, plan de apoyo, remisión a orientación, compromiso).
- El sexo de los estudiantes ficticios ahora se asigna según el nombre, para que el reporte DANE tenga datos.

Con los datos demo, en el cuarto periodo (abierto) hay 42 estudiantes en rojo, 57 en amarillo y 111 en verde.

## Pruebas

- Backend: `tests/Feature/Api/V1/AnalyticsTest.php` (indicadores, causas y reglas configurables; alcance del docente, reserva de convivencia y seguimientos; consolidado, regla de promoción, exportaciones y DANE).
- Frontend: `src/features/analytics/analytics.test.tsx`.
- Navegador: `frontend/e2e/analitica.cjs` (32 verificaciones). Capturas en `docs/evidencias/analitica-*.png`.

## Pendiente

- ~~Actas de la comisión redactadas con IA~~: ya disponibles con *Redactar acta con IA* (ver `docs/20_MODULO_IA.md`).
- Predicción de deserción con modelos estadísticos; por ahora el semáforo usa reglas explicables.
- Envío automático del reporte al DANE (el C-600 se diligencia en el sistema del DANE).
- Alertas programadas por correo o al celular (necesitan un proveedor externo).
