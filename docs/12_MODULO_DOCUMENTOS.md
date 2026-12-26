# Módulo Documentos y certificados

Corresponde al módulo **Documentos y certificados** de la propuesta (V1). Genera en PDF los **boletines de periodo**, las **constancias de estudio** y los **certificados de notas**. Cada documento queda en un **registro** con número consecutivo y un **código QR** que cualquier persona puede verificar en una página pública.

## Qué incluye

| Función | Detalle |
|---|---|
| Observaciones del director | El director de grupo escribe la observación de cada estudiante para cada corte (máximo 800 caracteres). Coordinación también puede escribirlas, en cualquier grupo. Se guardan cifradas. |
| Vista previa | Cualquier usuario con acceso al grupo ve el boletín en PDF antes de emitirlo, también con el corte abierto. Lleva la marca «VISTA PREVIA – SIN VALIDEZ» y no se registra. |
| Emisión de boletines | Rectoría, coordinación y secretaría emiten los boletines de un grupo **solo con el corte cerrado**. Cada boletín recibe número (`BOL-2026-000001`) y código de verificación. Si se vuelve a emitir, los anteriores quedan anulados con la nota «Reemplazado por …». |
| Contenido del boletín | Datos del estudiante y del grupo; por asignatura: intensidad horaria, nota de cada corte hasta el actual con su peso, desempeño según la escala, fallas del corte (justificadas entre paréntesis) y docente; promedio; observación del director; escala de valoración (Decreto 1290 de 2009); firmas del director y de rectoría; código QR. En el último corte muestra la nota definitiva y se titula «Boletín final». Cabe en una hoja carta. |
| PDF del grupo | Todos los boletines vigentes de un grupo y corte en un solo PDF, una hoja por estudiante, para imprimir. |
| Constancia de estudio | Certifica la matrícula vigente y el grado. Requiere que el estudiante esté matriculado. Opcional: «con destino a». |
| Certificado de notas | Valoraciones definitivas de los periodos cerrados del año. Si el año no terminó se titula «Certificado parcial de notas». Requiere al menos un corte cerrado. |
| Registro | Lista de documentos emitidos con filtros por tipo, estado (vigente o anulado) y búsqueda por número, código, estudiante o documento de identidad. |
| Anulación | Solo rectoría anula, con un motivo de al menos 10 caracteres. No se puede deshacer. El documento sigue en el registro, y la verificación pública lo muestra como anulado. |
| Verificación pública | `/verificar/{código}` no requiere sesión. Muestra si el documento es auténtico y vigente o anulado, el número, la institución, el nombre del estudiante, el documento de identidad enmascarado (`TI ****029`) y la fecha. No muestra notas. Tiene límite de 30 consultas por minuto. |
| Ficha del estudiante | Nueva pestaña **Documentos** con los documentos emitidos del estudiante y su descarga. |

## Permisos

| Permiso | Rectoría | Coordinación | Secretaría | Docente | Acudiente / estudiante |
|---|---|---|---|---|---|
| `documents.view` (registro y todos los documentos) | ✔ | ✔ | ✔ | | |
| `documents.issue` (emitir boletines y certificados) | ✔ | ✔ | ✔ | | |
| `documents.revoke` (anular) | ✔ | | | | |
| `documents.comment` (observaciones) | | ✔ (todos los grupos) | | ✔ (solo el grupo que dirige) | |
| `documents.view_own` (documentos propios) | | | | | ✔ |

El acudiente y el estudiante solo ven los documentos **vigentes** del estudiante, y no ven quién los emitió.

## Integridad

- Al emitir se guarda una **copia fija** del contenido (cifrada). Volver a descargar el documento da siempre el mismo PDF, aunque después cambien las notas.
- Cada documento guarda la huella SHA-256 de su contenido.
- Los consecutivos son por tipo y por año, y no se repiten.
- Emitir, descargar y anular quedan en la auditoría. La auditoría no guarda el contenido de las observaciones.

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/documents/options` | Años, cortes, grupos visibles y permisos del usuario |
| GET | `/api/v1/documents/report-cards?group_id=&assessment_period_id=` | Estado de los boletines del grupo |
| PUT | `/api/v1/documents/report-cards/comments` | Guardar o borrar la observación (`comment: null` la borra) |
| GET | `/api/v1/documents/report-cards/preview?enrollment_id=&assessment_period_id=` | Vista previa en PDF |
| POST | `/api/v1/documents/report-cards` | Emitir los boletines del grupo (opcional `student_ids`) |
| GET | `/api/v1/documents/report-cards/pdf?group_id=&assessment_period_id=` | PDF con los boletines vigentes del grupo |
| GET | `/api/v1/documents/batches/{batch}/pdf` | PDF de una emisión |
| POST | `/api/v1/documents/certificates` | Emitir constancia o certificado |
| GET | `/api/v1/documents` | Registro (filtros `type`, `status`, `search`) |
| GET | `/api/v1/documents/{id}/pdf` | Descargar un documento |
| POST | `/api/v1/documents/{id}/revoke` | Anular con `reason` |
| GET | `/api/v1/students/{id}/documents` | Documentos de un estudiante |
| GET | `/api/v1/public/documents/{código}` | Verificación pública (sin sesión) |

Errores de negocio: `period_open` (corte sin cerrar), `no_enrollment`, `no_closed_periods`, `already_revoked`, `no_documents`.

## Configuración

- `FRONTEND_URL` en `backend/.env` define el enlace del código QR (`{FRONTEND_URL}/verificar/{código}`). En producción debe ser la dirección pública de la plataforma.
- Librerías nuevas del backend: `barryvdh/laravel-dompdf` (PDF) y `chillerlan/php-qrcode` (QR). Requieren la extensión GD de PHP, que XAMPP trae activa.

## Datos de demostración

`DemoDocumentsSeeder`:
- Observaciones de la docente demo para su grupo (701) en los cortes 1 a 3.
- Boletines emitidos: cortes 1 a 3 del grupo 701 y corte 3 de los demás grupos, con fechas del lunes siguiente al cierre de cada corte.
- Una constancia de estudio para la hija del acudiente demo.

## Pruebas

- Backend: `tests/Feature/Api/V1/DocumentsTest.php` (6 pruebas).
- Frontend: `src/features/documents/documents.test.tsx` (4 pruebas).
- Navegador: `frontend/e2e/documentos.cjs`, 21 verificaciones con docente, secretaría, rectoría, acudiente y un visitante sin sesión. Capturas en `docs/evidencias/documentos-*.png`.

## Pendiente (segunda entrega)

- Libro final de calificaciones y promoción.
- Carné estudiantil digital.
- Contratos de matrícula con firma digital.
- Firma digitalizada de rectoría en el boletín.
- Envío de boletines a las familias por correo o notificación (módulo Comunicar).
