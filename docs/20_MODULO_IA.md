# Módulo Motor de IA

Servicio interno que redacta **borradores** para otros módulos. Una persona revisa y aprueba cada borrador: nada que proponga la IA se guarda ni se publica solo.

Proveedores: **Anthropic (Claude)**, con el SDK oficial de PHP (`anthropic-ai/sdk`), u **OpenAI**, con su API REST. Se elige con `AI_DRIVER` en el `.env`.

Menú: **Motor de IA** (`/motor-ia`), para rectoría, coordinación y la administración. Los botones de IA aparecen dentro de cada módulo, solo para quien tiene el permiso `ai.use`.

## 1. Funciones

| Función | Dónde aparece | Quién la usa | Qué recibe la IA | Qué devuelve |
|---|---|---|---|---|
| **Copiloto de planeación** (`plan_draft`) | *Planeación → plan → Proponer con IA* | Docente titular del plan | Asignatura, grado, intensidad, fechas y semanas del corte, escala de desempeño, indicaciones del docente y hasta **2 planes anteriores** de la misma asignatura y grado en el colegio (contexto propio) | Competencias, EBC, DBA, criterios, evidencias, metodología, recursos, unidades con fechas dentro del corte y un descriptor por nivel |
| **Preguntas para pruebas** (`quiz_questions`) | *Prueba en línea → editor → Generar preguntas con IA* | Docente de la asignatura | Tema, número (1 a 15), tipos y dificultad | Preguntas de selección múltiple, verdadero/falso y respuesta corta, con su clave |
| **Calificación asistida** (`submission_feedback`) | *Entrega → Revisar → Sugerir retroalimentación* | Docente de la asignatura | Enunciado de la actividad, rúbrica y **texto** de la entrega (sin archivos adjuntos) | Retroalimentación para el estudiante y un nivel sugerido por criterio, con su razón |
| **Observaciones del boletín** (`report_comment`) | *Documentos → Boletines → Observación → Redactar con IA* | Director de grupo y coordinación | Notas y niveles del corte por asignatura y apuntes opcionales | Observación para la familia |
| **Actas de comisión** (`commission_minutes`) | *Analítica → Comisión de evaluación → Redactar acta con IA* | Coordinación, rectoría y directores | Promedios del grupo, estudiantes con asignaturas en Bajo y estado de promoción | Introducción, análisis, casos con recomendación, compromisos y cierre |
| **PIAR en lectura fácil** (`piar_easy_read`) | *PIAR → pestaña Lectura fácil* | Quien puede generar el PIAR | Barreras, apoyos, ajustes y compromisos de los anexos 2 y 3 | Resumen y tres listas: lo que hará el colegio, en casa y el estudiante |

### Cómo se revisa cada borrador

- Cada borrador llega con el aviso *«Borrador generado con IA. Revíselo y edítelo: nada se guarda hasta que usted lo apruebe»*.
- **Plan:** el docente elige *completar solo lo vacío* (opción por defecto: conserva lo que ya escribió) o *reemplazar todo*. El borrador pasa al formulario y el plan solo cambia cuando el docente pulsa *Guardar plan*.
- **Preguntas:** el docente marca cuáles agregar. Quedan en el editor y se guardan con la prueba.
- **Retroalimentación:** *Usar texto y niveles* llena el campo y marca la rúbrica. La nota se guarda solo al pulsar *Guardar*.
- **Observación:** el texto queda en el campo y se puede redactar otra versión antes de guardar.
- **Acta:** es un texto editable para copiar al formato de actas del colegio. La plataforma no la guarda.
- **Lectura fácil:** orientación edita el resumen y las listas, y la publica con *Aprobar y publicar*.
  - La familia y el estudiante la ven en la pestaña *Lectura fácil* del PIAR, con letra grande y el botón *Escuchar*. La voz es la del navegador y no envía el texto a ningún servicio.
  - Si se cambia el diagnóstico y el PIAR se regenera, la lectura fácil se borra y hay que redactarla de nuevo.

Cada decisión (*usado* o *descartado*) queda en la bitácora. Así se mide qué tan útiles son los borradores para los docentes.

## 2. Protección de datos (Ley 1581)

**La IA nunca recibe nombres ni documentos de estudiantes sin anonimizar.** Antes de cada envío:

1. Los nombres completos, los nombres sueltos y los documentos de los estudiantes involucrados se reemplazan por etiquetas: `[ESTUDIANTE]` o `[ESTUDIANTE_1]`, `[ESTUDIANTE_2]`… para varios estudiantes, y `[DOCUMENTO]` para los documentos.
2. Además se borran los correos, los celulares colombianos y cualquier número de 6 a 12 dígitos.
3. Al volver la respuesta, el servidor del colegio restaura los nombres. Los documentos nunca se restauran.

**Nunca se envían** el diagnóstico ni la EPS del PIAR, los archivos adjuntos, los datos de acudientes ni las notas de convivencia.

La bitácora guarda quién generó qué, la plantilla, el modelo, los tokens, el costo, la duración, cuántos datos se protegieron y la decisión. **No guarda el texto enviado ni el recibido.** La auditoría registra `ai.generated`, `ai.failed` y `ai.settings_updated`.

Sobre la retención de datos del proveedor:

- El modelo por defecto (`claude-opus-5-6`) requiere que la organización de Anthropic tenga **retención de datos de 30 días**.
- Si el colegio necesita **retención cero**, use `AI_MODEL=claude-opus-5-5`.
- Con OpenAI aplican las políticas de datos de la API de OpenAI. Revíselas en su sitio antes de usarlo con datos reales. La anonimización es la misma con los dos proveedores.

## 3. Configuración del servidor

En `backend/.env`:

```dotenv
AI_DRIVER=anthropic           # anthropic u openai; «fake» solo para pruebas (respuestas de ejemplo, sin costo)

# Con AI_DRIVER=anthropic
ANTHROPIC_API_KEY=            # llave de API de la consola de Anthropic (platform.claude.com)
AI_MODEL=claude-opus-5-6      # opcional; claude-opus-5-5 para retención cero
AI_EFFORT=medium              # opcional: low, medium o high

# Con AI_DRIVER=openai
OPENAI_API_KEY=               # llave de API de platform.openai.com
OPENAI_MODEL=gpt-4.1-mini     # opcional; cualquier modelo de OpenAI con salida estructurada

# Opcional: precio propio en USD por millón de tokens (entrada y salida), si su modelo no está en la lista
AI_PRICE_INPUT=
AI_PRICE_OUTPUT=
```

- La llave **solo** va en el `.env` del servidor. No se guarda en la base de datos ni la ve el navegador.
- Sin llave, la plataforma funciona igual: los botones de IA aparecen deshabilitados con el motivo, y *Motor de IA* muestra «Sin configurar».
- Después de cambiar el `.env`, ejecute `php artisan config:clear`.
- `AI_DRIVER=fake` está bloqueado en producción.

Detalles de la llamada:

- Salida JSON con **esquema estricto** en ambos proveedores: *structured outputs* en Claude y `response_format` con `json_schema` estricto en OpenAI.
- Con Claude:
  - **respaldo automático de modelo** del lado del proveedor si el modelo principal declina la solicitud;
  - instrucciones del sistema en caché (*prompt caching*);
  - un reintento si la respuesta no cumple el esquema.
- Con OpenAI:
  - una negativa del modelo (`refusal`) se informa como «La IA no generó este borrador»;
  - una cuenta sin saldo (`insufficient_quota`) muestra «La cuenta del proveedor de IA no tiene saldo»;
  - un modelo inexistente o sin acceso muestra «Modelo no disponible».
- Reintentos ante errores de red y 120 segundos de tiempo máximo.
- Límite de **10 generaciones por minuto** por usuario.

## 4. Plantillas versionadas

Cada función tiene una plantilla de instrucciones en `backend/app/Services/Ai/Templates/`, con una clave y una versión (por ejemplo `plan_draft@1`). Cada plantilla define:

- las reglas comunes: borrador para revisión humana, marco colombiano (MEN, Decreto 1290, Decreto 1421), respeto de las etiquetas de anonimización y no inventar datos;
- el esquema JSON de la respuesta;
- un ejemplo determinista, que es la respuesta del proveedor simulado en las pruebas.

Para cambiar una plantilla, **suba su versión**. Así la bitácora distingue qué versión produjo cada borrador. Las plantillas se ven en *Motor de IA → Ajustes y plantillas*.

## 5. Ajustes, presupuesto y costos

*Motor de IA → Ajustes y plantillas* (lo cambia solo la administración, permiso `ai.manage`):

- activar o desactivar la IA en la institución;
- activar o desactivar cada función;
- **presupuesto mensual en dólares** (por defecto 20). Al alcanzarlo, la IA queda en pausa hasta el mes siguiente.

*Motor de IA → Consumo y bitácora* (rectoría, coordinación y administración, permiso `ai.usage`):

- borradores generados, porcentaje usado por los docentes, tokens y costo del mes, en dólares y en pesos aproximados (`AI_COP_PER_USD`, por defecto 4.000);
- resumen por función y bitácora paginada.

**Costo estimado** con `claude-opus-5-6`, que cuesta US$ 4 por millón de tokens de entrada y US$ 20 por millón de salida. El razonamiento del modelo se cobra como salida.

| Función | Costo aproximado por borrador |
|---|---|
| Observación, retroalimentación, lectura fácil | US$ 0,01 a 0,03 |
| Preguntas, acta de comisión | US$ 0,02 a 0,06 |
| Plan del corte | US$ 0,04 a 0,10 |

Con OpenAI y `gpt-4.1-mini`, de referencia US$ 0,40 por millón de tokens de entrada y US$ 1,60 por millón de salida, cada borrador cuesta menos de 1 centavo de dólar. Verifique los precios vigentes en la página de precios de OpenAI. Si su modelo no está en la lista de `config/ai.php`, defina `AI_PRICE_INPUT` y `AI_PRICE_OUTPUT`.

Con Claude y el presupuesto por defecto (US$ 20) alcanzan, por ejemplo, unos 300 planes o más de 1.000 observaciones al mes. Son estimaciones: el costo real de cada borrador queda en la bitácora.

## 6. Permisos

| Permiso | Rectoría | Coordinación | Docente | Orientación | Administración |
|---|---|---|---|---|---|
| `ai.use`: usar los botones de IA | ✓ | ✓ | ✓ | ✓ | ✓ |
| `ai.usage`: ver consumo, bitácora y plantillas | ✓ | ✓ | | | ✓ |
| `ai.manage`: cambiar los ajustes | | | | | ✓ |

Además de `ai.use`, cada función exige el permiso del módulo donde aparece. Por ejemplo, solo el titular del plan usa el copiloto en su plan, y solo quien edita el PIAR redacta la lectura fácil. Estudiantes y familias no usan la IA.

## 7. API

| Método | Ruta | Permiso |
|---|---|---|
| GET | `/api/v1/ai/status` | autenticado |
| POST | `/api/v1/ai/lesson-plans/{plan}/draft` | `ai.use` y editar el plan |
| POST | `/api/v1/ai/assessments/{assessment}/questions` | `ai.use` y gestionar la actividad |
| POST | `/api/v1/ai/submissions/{submission}/feedback` | `ai.use` y gestionar la actividad |
| POST | `/api/v1/ai/report-comments/draft` | `ai.use` y escribir la observación |
| POST | `/api/v1/ai/commission/minutes` | `ai.use` y ver la comisión |
| POST / PUT | `/api/v1/ai/piars/{piar}/easy-read` | `ai.use` y editar el PIAR |
| POST | `/api/v1/ai/generations/{id}/decision` | quien generó el borrador |
| GET | `/api/v1/ai/usage` · `/api/v1/ai/settings` | `ai.usage` |
| PUT | `/api/v1/ai/settings` | `ai.manage` |

Errores con código `ai_*`: `ai_not_configured`, `ai_disabled`, `ai_feature_disabled`, `ai_budget_exceeded`, `ai_refused`, `ai_invalid_output`, `ai_rate_limited`, `ai_unavailable`, `ai_auth_failed`, `ai_provider_error` y `ai_not_enough_context`.

## 8. Pruebas

- **Backend** (`tests/Feature/Api/V1/AiTest.php`):
  - anonimización;
  - contexto de planes anteriores y fechas de las unidades;
  - normalización de preguntas;
  - que ningún nombre de estudiante llegue a la IA, incluido el texto de la entrega;
  - que el acta restaure los nombres;
  - que la lectura fácil no envíe el diagnóstico;
  - permisos, presupuesto, funciones desactivadas y negativas del modelo;
  - y la petición HTTP real del SDK, simulada con Guzzle: esquema, respaldo de modelo, caché y manejo de `refusal` y de llave inválida.
- **Frontend** (`src/features/ai/ai.test.tsx`): pantalla de consumo y ajustes, y el copiloto de planeación.
- **Navegador** (`frontend/e2e/motor-ia.cjs`, 30 verificaciones): las seis funciones, la familia en el celular, los permisos, la bitácora y una función apagada.
  - Corre con `AI_DRIVER=fake`: **las respuestas son simuladas**.
  - La prueba con el proveedor real se hace con la llave en el `.env` local.

## Pendiente

- Búsqueda semántica (RAG) sobre la biblioteca de recursos del docente. Llega con el módulo **Recursos**; hoy el contexto propio son los planes anteriores del colegio.
- Tutor IA para estudiantes, limitado a los contenidos del docente.
- Leer archivos adjuntos (PDF o imágenes) en la calificación asistida.
- Opción de usar Claude a través de un proveedor de nube (Amazon Bedrock o Google Vertex AI) si el colegio lo exige por contrato.
