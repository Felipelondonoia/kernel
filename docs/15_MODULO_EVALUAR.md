# Módulo Evaluar

Corresponde al módulo **Evaluar** de la propuesta (Pedagogía · MVP · etapa 5). Las planillas de notas ya existían en Calificaciones (`docs/08_…`). Este módulo agrega las herramientas con las que se produce cada nota: rúbricas, entregas de tareas, pruebas en línea, recuperaciones y notas homologadas.

**Idea central:** cada herramienta trabaja sobre una **actividad de la planilla**. La nota que sale de una rúbrica, de la revisión de una entrega o de una prueba en línea se guarda en la misma planilla, con su historial y su auditoría. No hay una segunda planilla.

## Qué incluye

| Función | Detalle |
|---|---|
| Rúbricas | Criterios con peso por niveles de desempeño, cada nivel con su nota (por defecto, los niveles de la escala institucional). El docente califica tocando un nivel por criterio. La nota es el promedio ponderado y pasa a la planilla. Con «Guardar y siguiente» se avanza estudiante por estudiante. |
| Biblioteca de rúbricas | El docente guarda rúbricas para reutilizarlas: crea, edita y elimina, o guarda la rúbrica de una actividad. Al usarla en otra actividad se copia, así que cambiar la biblioteca no altera notas ya puestas. |
| Entregas | La actividad se marca como «Recibir entregas en la plataforma». El estudiante escribe su respuesta o adjunta un archivo (PDF, Word, imagen, presentación u hoja de cálculo; máx. 10 MB). Puede reemplazarla mientras no esté revisada, y la plataforma cuenta las versiones. Si entrega después de la fecha queda marcada como **tarde**. |
| Bandeja de revisión | El docente ve quién entregó, quién no, quién entregó tarde y qué falta revisar. Al revisar escribe la retroalimentación y pone la nota (o la calcula con la rúbrica). El estudiante recibe un aviso. |
| Pruebas en línea | Preguntas de selección múltiple, verdadero o falso y respuesta corta, cada una con su puntaje. Se configuran tiempo límite, apertura y cierre, orden aleatorio de preguntas y de opciones (cada estudiante recibe su propia variante) y si el estudiante ve su resultado al enviar. Queda en borrador hasta publicarla. |
| Calificación automática | Al enviar (o al agotarse el tiempo) la prueba se califica sola: nota = mínimo de la escala + (máximo − mínimo) × puntos obtenidos ÷ puntos posibles. La respuesta corta acepta varias respuestas válidas y no tiene en cuenta mayúsculas, tildes ni signos. |
| Ajuste de puntos | El docente ve las respuestas de cada estudiante y puede ajustar los puntos de una pregunta (por ejemplo, una respuesta corta casi correcta). La nota se recalcula en la planilla. |
| Recuperaciones | Para cada corte cerrado, la lista de estudiantes con desempeño Bajo en cada asignatura (Decreto 1290 de 2009). El docente asigna la actividad de apoyo con fecha y luego registra la nota de recuperación. La nota original no se borra. |
| Regla de recuperación | La nota del corte queda en la mayor entre la original y la de recuperación, con un tope institucional configurable (por defecto, la nota mínima para aprobar). Coordinación puede cambiar el tope o quitarlo. |
| Homologaciones | Para estudiantes trasladados: la nota de cada asignatura en los cortes cursados en el colegio de origen, con el nombre del colegio y el soporte (certificado o acta). |
| Mis actividades | El estudiante ve sus entregas y pruebas: primero lo pendiente, luego lo enviado. Desde el celular entrega, presenta la prueba y lee la retroalimentación. |

### Cómo afectan la nota del corte

- **Homologación:** reemplaza la nota calculada del corte en esa asignatura. Mientras exista, la planilla no acepta notas de actividades para ese estudiante en ese corte, y el cierre del corte no lo cuenta como pendiente.
- **Recuperación calificada:** la nota del corte pasa a ser la resultante de la regla. Si hubiera homologación, manda la homologación.
- En ambos casos se reemplaza la nota en la planilla, el resumen de la asignatura, la ficha del estudiante, la definitiva, el boletín, la constancia de notas y el resumen semanal. Se marcan con **Rec** u **Hom**, y al pasar el cursor se ve la nota original o el colegio de origen.

### Reglas

- Solo el docente titular de la asignatura usa las herramientas y califica. Coordinación y rectoría las consultan en solo lectura.
- Con el corte cerrado todo queda en solo lectura. Las recuperaciones solo existen para cortes cerrados.
- Una actividad recibe entregas **o** tiene prueba en línea, no ambas.
- Cuando ya hay estudiantes calificados con la rúbrica, sus criterios y niveles no cambian; solo se corrigen textos. Cuando ya hay intentos en la prueba, sus preguntas no cambian; sí la configuración (fechas, tiempo, instrucciones).
- Una actividad con entregas o intentos no se elimina.
- Cada estudiante tiene un solo intento por prueba. El tiempo lo controla el servidor (con 30 segundos de gracia). Si el estudiante cierra el navegador, al vencer el plazo la prueba se califica con las respuestas guardadas (se cierra cuando el docente o el estudiante la vuelven a abrir).
- El estudiante ve la nota de una entrega o de una prueba cuando el corte se cierra, salvo que la prueba esté configurada para mostrar el resultado al enviar.

## Permisos

| Permiso | Rectoría | Coordinación | Secretaría | Docente | Estudiante |
|---|---|---|---|---|---|
| `evaluation.manage`: rúbricas, entregas, pruebas y recuperaciones de sus asignaturas | | | | ✓ | |
| `evaluation.view`: consultar en solo lectura | ✓ | ✓ | ✓ | | |
| `evaluation.homologate`: registrar notas homologadas | | ✓ | ✓ | | |
| `evaluation.submit`: «Mis actividades», entregar y presentar pruebas | | | | | ✓ |

Cambiar la regla de recuperación requiere `grades.close` (coordinación).

## Privacidad (Ley 1581 de 2012)

- El texto de las entregas y la retroalimentación se guardan **cifrados** en la base de datos.
- Los archivos se guardan en el almacenamiento privado del servidor (`storage/app/private/submissions`), nunca en una carpeta pública. Se descargan por la API, con permiso: el propio estudiante o quien califica o consulta la asignatura.
- La auditoría registra quién entregó, revisó, calificó u homologó y cuándo, pero no el contenido de las entregas.
- El acudiente no tiene acceso a este módulo. Ve las notas resultantes en la ficha de su hijo cuando el corte está cerrado.

## API

Todas bajo `/api/v1`, con sesión (Sanctum).

| Método y ruta | Uso |
|---|---|
| `GET evaluation/inbox` | Bandeja del docente: actividades con entregas o pruebas y pendientes de revisión. |
| `GET evaluation/assessments/{id}` | Encabezado de la actividad y permisos. |
| `GET / PUT / DELETE evaluation/assessments/{id}/rubric` | Rúbrica de la actividad con la calificación de cada estudiante; crearla o editarla (`from_rubric_id` copia una de la biblioteca); quitarla. |
| `POST evaluation/assessments/{id}/rubric/library` | Guardar la rúbrica en la biblioteca. |
| `PUT evaluation/assessments/{id}/rubric/scores/{sse}` | Calificar a un estudiante con la rúbrica (`levels`: criterio → nivel). |
| `GET / POST evaluation/rubrics`, `PUT / DELETE evaluation/rubrics/{id}` | Biblioteca de rúbricas. |
| `GET evaluation/assessments/{id}/submissions` | Entregas de la actividad por estudiante. |
| `PUT evaluation/submissions/{id}/review` | Revisar: retroalimentación y nota opcional. |
| `GET evaluation/submissions/{id}/file` | Descargar el archivo de una entrega. |
| `GET / PUT / DELETE evaluation/assessments/{id}/quiz` | Prueba con resultados; guardar configuración y preguntas; eliminar. |
| `POST evaluation/assessments/{id}/quiz/publish` | Publicar o volver a borrador. |
| `GET / PUT evaluation/quiz-attempts/{id}` | Respuestas de un estudiante; ajustar puntos. |
| `GET / POST recoveries`, `PUT / DELETE recoveries/{id}`, `POST recoveries/{id}/grade` | Recuperaciones del corte: lista y contadores, asignar, editar, eliminar y calificar. |
| `PUT recoveries/rule` | Tope de la recuperación (`recovery_cap`, `null` = sin tope). |
| `GET homologations`, `GET / PUT homologations/students/{student}` | Estudiantes con notas homologadas; matriz asignaturas × cortes; guardar (una nota vacía elimina la homologación). |
| `GET my-activities`, `GET my-activities/{id}` | Actividades del estudiante y su detalle. |
| `POST my-activities/{id}/submission` | Entregar (multipart: `body`, `file`). |
| `POST my-activities/{id}/quiz/start`, `PUT my-activities/{id}/quiz` | Iniciar la prueba; guardar respuestas (`submit: true` la envía). |

Errores de negocio con código: `rubric_in_use`, `submissions_closed`, `submission_reviewed`, `submission_empty`, `quiz_conflict`, `quiz_in_use`, `assessment_has_work`, `period_open`, `recovery_exists`, `recovery_graded`, `homologated`, `not_low`.

## Pantallas

| Ruta | Quién | Contenido |
|---|---|---|
| `/calificaciones/:id/actividad/:actividad` | Docente (coordinación en solo lectura) | Pestañas **Entregas** o **Prueba en línea** y **Rúbrica**. Se abre desde el menú de la columna en la planilla («Evaluar») o desde los íconos bajo el nombre de la actividad. |
| `/evaluacion` | Docente, coordinación, rectoría, secretaría | **Entregas y pruebas** (bandeja), **Recuperaciones**, **Homologaciones** y **Mis rúbricas**, según el permiso. |
| `/evaluacion/homologaciones/:estudiante` | Coordinación, secretaría | Matriz de notas homologadas con colegio de origen y soporte. |
| `/mis-actividades` y `/mis-actividades/:id` | Estudiante | Lista y detalle: formulario de entrega, prueba con cronómetro y guardado automático, resultado y retroalimentación. |

Además, en la planilla, en el resumen de la asignatura y en la pestaña de notas de la ficha del estudiante las notas recuperadas u homologadas se marcan con **Rec** u **Hom**. El formulario de actividad tiene la opción «Recibir entregas en la plataforma» y un campo de indicaciones para el estudiante.

## Datos de demostración

`DemoEvaluationSeeder` (se ejecuta con `php artisan migrate:fresh --seed`):

- **Cuentas de estudiante:** 209 cuentas `estudiante.{número}@sige.test` con la contraseña demo, además de `estudiante@sige.test` (grupo 601). Son necesarias para entregar y presentar pruebas.
- **Lengua castellana 601 (cuarto periodo):**
  - «Evaluación de periodo» es una prueba en línea de 8 preguntas, publicada, de 30 minutos, que muestra el resultado al enviar y está abierta hasta el 29 de enero de 2027. Nadie la ha presentado.
  - «Autoevaluación» recibe entregas y tiene una rúbrica de 3 criterios. Hay 22 entregas sin revisar. `estudiante@sige.test` no ha entregado.
- **Lengua castellana 701:** la misma prueba con 24 intentos enviados, algunos con respuestas cortas por revisar, y 26 entregas de la autoevaluación, 18 de ellas ya revisadas con rúbrica, nota y retroalimentación.
- **Recuperaciones del tercer periodo:** 114 asignadas (76 calificadas y 38 pendientes) y estudiantes con desempeño Bajo aún sin asignar.
- **Homologación:** un estudiante de 1101 con las 10 asignaturas del primer periodo homologadas desde la «Institución Educativa Ficticia La Esperanza (Pereira)», con el certificado No. 2026-0418.

Todos los nombres, colegios y documentos son ficticios.

## Pruebas

- **Backend:** `tests/Feature/Api/V1/EvaluationTest.php` cubre rúbricas, entregas con archivo y revisión, pruebas en línea con variantes, tiempo límite, calificación automática y ajuste de puntos, recuperaciones con tope y homologaciones con su efecto en la planilla y el cierre.
- **Frontend:** `src/features/evaluation/evaluation.test.tsx` cubre el cálculo de la rúbrica, la calificación con rúbrica, la presentación de la prueba por el estudiante y la calificación de una recuperación con tope.
- **Navegador:** `frontend/e2e/evaluar.cjs` (32 verificaciones). Recorre el flujo del estudiante (entregar con archivo, presentar la prueba, ver el resultado, vista en celular), del docente (bandeja, revisión con rúbrica, ajuste de puntos, recuperaciones) y de coordinación (regla, homologaciones, ficha), y revisa los permisos de secretaría, acudiente y estudiante. Las capturas están en `docs/evidencias/evaluar-*.png`.

## Pendiente

- ~~Calificación asistida por IA~~: ya disponible con *Sugerir retroalimentación* y *Generar preguntas con IA* (ver `docs/20_MODULO_IA.md`).
- Banco de preguntas compartido y más tipos de pregunta (emparejar, ordenar, respuesta abierta larga).
- Ajustes razonables por estudiante en tiempo y en preguntas: llegan con el módulo Inclusión (PIAR).
- Antiplagio y almacenamiento de archivos en la nube.
