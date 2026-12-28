# Módulo Inclusión (PIAR)

Plan Individual de Ajustes Razonables según el **Decreto 1421 de 2017**.

**Principio del módulo:** el docente solo escribe el diagnóstico del estudiante. La plataforma reconoce la categoría y **genera automáticamente** los formatos del decreto. Nadie diligencia los anexos a mano: para cambiar el PIAR se actualiza el diagnóstico y la plataforma lo vuelve a generar.

> Los textos generados son **orientación pedagógica, no clínica**. Se construyen a partir de un catálogo de perfiles (barreras, apoyos y ajustes) y de los datos que ya tiene la plataforma. Orientación o coordinación revisan cada PIAR antes de que se aplique.

## Flujo

1. **Docente u orientación** abre *Inclusión (PIAR)*, busca al estudiante y escribe el diagnóstico (nombre o código CIE-10). Puede indicar, si lo tiene, quién lo emite, la fecha y si hay soporte médico.
2. Mientras escribe, la plataforma muestra **qué reconoce**:
   - nombres y sinónimos (p. ej. *síndrome de Down*, *hipoacusia*, *TDAH*, *dislexia*);
   - códigos CIE-10 (p. ej. F84.0, F90.0, H90.3, Q90);
   - ignora lo que el texto **descarta** («se descarta autismo», «sin diagnóstico de TEA»).
   Si no reconoce nada, pide elegir la categoría de una lista. Eso tampoco es llenar formatos.
3. Al pulsar **Generar el PIAR** se crean los anexos y el PIAR queda **en revisión**. Orientación y coordinación reciben un aviso.
4. **Orientación o coordinación** aprueba, o lo devuelve escribiendo qué corregir.
5. Al aprobarse:
   - los **ajustes automáticos** empiezan a aplicarse;
   - la **familia** recibe un aviso para confirmar el acta («Conozco y acepto el PIAR»).
6. Si se cambia el diagnóstico, se genera una **nueva versión**: vuelve a revisión y se pide de nuevo la confirmación de la familia.

## Formatos que genera

| Formato | Contenido | De dónde sale |
|---|---|---|
| **Anexo 1. Información general** | Datos del estudiante, entorno familiar, entorno de salud (diagnóstico, categoría, soporte, EPS) y entorno educativo (trayectoria y asistencia) | Ficha del estudiante, acudientes, matrículas, asistencia y el diagnóstico |
| **Anexo 2. Ajustes razonables** | Características, barreras, apoyos, ajustes curriculares, didácticos y evaluativos, **objetivos y ajustes por asignatura**, actividades en casa y ajustes que aplica la plataforma | Catálogo de perfiles + asignaturas del grupo + planes de Planear (objetivos del corte) |
| **Anexo 3. Acta de acuerdo** | Compromisos de la institución, la familia y el estudiante; participantes; aprobación y confirmación de la familia | Catálogo + flujo de revisión |
| **Seguimiento por periodo** | Nota de cada asignatura por corte y una valoración: «Avanza con los ajustes» o «Revisar los ajustes» | Calificaciones, calculado en vivo |

Todo se descarga en **PDF** con espacio para firmas.

### Categorías reconocidas

Discapacidad intelectual, trastorno del espectro autista, discapacidad auditiva, visual, sordoceguera, física, psicosocial, trastornos del habla y del lenguaje, y capacidades o talentos excepcionales.

También reconoce el **TDAH** y los **trastornos específicos del aprendizaje** (dislexia, discalculia, disgrafía). El PIAR los marca como *no son categoría de discapacidad del Decreto 1421*, pero igual reciben ajustes razonables.

Con discapacidad intelectual o sordoceguera, el plan incluye **flexibilización curricular** (se priorizan los aprendizajes esenciales del grado).

## Ajustes que se aplican solos

Solo con el PIAR **aprobado** y del año lectivo en curso:

| Ajuste | Dónde | Ejemplo |
|---|---|---|
| Tiempo adicional en pruebas en línea | Evaluar | TDAH: +50 %. Una prueba de 30 minutos queda de 45. El cierre de la prueba también se corre. |
| Días adicionales en entregas | Evaluar | +2 días: la entrega no se marca tarde ni vencida dentro de ese plazo. |
| Lectura en voz alta | Mis actividades | Botón «Escuchar» en la actividad y en cada pregunta. Usa la voz del navegador; el texto no sale a ningún servicio externo. |
| Letra más grande | Mis actividades | Baja visión. |
| Marca **PIAR** | Planillas de notas y lista de Mis clases | El docente sabe a quién aplicar los ajustes de su asignatura sin ver el diagnóstico. |

## Permisos y privacidad (Ley 1581)

| Rol | Puede |
|---|---|
| Orientación | Ver todos los PIAR, generar, aprobar o devolver |
| Coordinación | Ver todos los PIAR, generar, aprobar o devolver |
| Rectoría | Ver todos los PIAR |
| Docente | Ver y generar los PIAR de sus estudiantes; **no aprueba** |
| Acudiente | Ver el PIAR de sus hijos y confirmar el acta |
| Estudiante | Recibe los ajustes; no entra al módulo |

- El **texto del diagnóstico** lo ven orientación, coordinación, rectoría, quien lo escribió y la familia. Los demás docentes ven la categoría y los ajustes, no el diagnóstico.
- El diagnóstico, su fuente y el contenido del PIAR se guardan **cifrados**.
- La auditoría registra quién generó, aprobó, devolvió, confirmó o descargó, pero **no** el diagnóstico.

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/v1/inclusion/piars` | Lista (filtros `search`, `status`) e indicadores |
| POST | `/api/v1/inclusion/analyze` | Vista previa de lo que reconoce el diagnóstico |
| GET | `/api/v1/inclusion/students/{id}` | PIAR del estudiante con anexos y seguimiento |
| POST | `/api/v1/inclusion/students/{id}` | Generar o regenerar a partir del diagnóstico |
| GET | `/api/v1/inclusion/students/{id}/pdf` | PDF |
| POST | `/api/v1/inclusion/piars/{id}/review` | `decision`: `approve` o `return` (+ `comment`) |
| POST | `/api/v1/inclusion/piars/{id}/acknowledge` | Confirmación de la familia |

## Código

- Backend:
  - `app/Support/Inclusion/PiarCatalog.php`: perfiles (palabras clave, CIE-10, barreras, apoyos, ajustes por área y ajustes automáticos).
  - `app/Services/Inclusion/PiarDetector.php`: reconoce la categoría en el texto.
  - `app/Services/Inclusion/PiarGenerator.php`: arma los anexos.
  - `app/Services/Inclusion/PiarService.php`: permisos, flujo, avisos y ajustes vigentes.
  - `resources/views/inclusion/piar.blade.php`: PDF.
- Frontend: `src/features/inclusion/`.
- Pruebas: `tests/Feature/Api/V1/PiarTest.php`, `src/features/inclusion/inclusion.test.tsx` y `e2e/piar.cjs` (32 verificaciones en el navegador).

## Datos de demostración

| Estudiante | Diagnóstico | Estado |
|---|---|---|
| Hijo de `acudiente@sige.test` (601) | Hipoacusia neurosensorial | Aprobado, falta la confirmación de la familia |
| Un estudiante de 701 | Síndrome de Down | En revisión |
| Un estudiante de 901 | Trastorno del espectro autista | Aprobado y confirmado por la familia |
| Un estudiante de 801 | Dislexia | Devuelto por orientación |

## Pendiente

- ~~Redacción en «lectura fácil»~~: ya disponible en la pestaña *Lectura fácil* del PIAR (ver `docs/20_MODULO_IA.md`).
- Firma digital del acta (hoy se registra la confirmación en la plataforma y el PDF trae espacio para firmas).
- Catálogo de diagnósticos ampliable por el colegio desde la interfaz.
