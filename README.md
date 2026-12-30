# Kernel Aula — Sistema Integral de Gestión Educativa

Monolito modular **Laravel 13 + MySQL 8** expuesto como API REST `/api/v1`, consumido por una SPA **React 19 + TypeScript + Vite** (y, en el futuro, por una app **React Native/Expo**).

| Carpeta | Contenido |
|---|---|
| `backend/` | API Laravel (Sanctum, Spatie Permission, Policies, FormRequests, servicios, pruebas) |
| `frontend/` | SPA React (Router 8, TanStack Query, RHF + Zod, Tailwind 4, shadcn/ui, Recharts) |
| `docs/` | Análisis, diccionario de datos, contrato API, OpenAPI y evidencias de validación |
| `docker-compose.yml` | MySQL 8 para desarrollo local |

## Estado

**Recursos** (biblioteca de materiales y banco de preguntas compartidos por docentes, con calificaciones, curaduría de coordinación, uso en pruebas y planes y publicación a los estudiantes; ver `docs/22_…`), **Motor de IA** (borradores con Claude u OpenAI para el plan del corte, preguntas de pruebas, retroalimentación de entregas, observaciones del boletín, actas de comisión y PIAR en lectura fácil; anonimización de estudiantes, aprobación humana, plantillas versionadas, presupuesto mensual y bitácora de costos; ver `docs/20_…`), **Finanzas y cartera** (tarifas por año y grado, cuotas automáticas al matricular, descuentos y becas, pagos con recibo PDF y anulación, recargo por mora, cartera por edades, recordatorios, acuerdos de pago, conciliación del extracto bancario, paz y salvo con QR y estado de cuenta de la familia; ver `docs/19_…`), **Admisiones y matrícula** (preparación del año siguiente, renovación de antiguos con la decisión de la comisión y confirmación de la familia, pre-inscripción pública sin cuenta con carga de documentos, entrevista, cupos, lista de espera, matrícula con creación de la cuenta de la familia y hoja de matrícula en PDF; ver `docs/18_…`), **Inclusión (PIAR)** (el docente escribe el diagnóstico y la plataforma genera los anexos 1, 2 y 3 del Decreto 1421, con revisión de orientación, confirmación de la familia, seguimiento por periodo y ajustes automáticos en pruebas y entregas; ver `docs/17_…`), **Analítica y alerta temprana** (tablero por corte, mortalidad académica por grupo, asignatura y docente, semáforo de riesgo con causas y seguimiento, consolidado de comisión en Excel y PDF, insumo DANE; ver `docs/16_…`), **Evaluar** (rúbricas, entregas de tareas, pruebas en línea con calificación automática, recuperaciones con tope institucional y notas homologadas; ver `docs/15_…`), **Planear** (plan por asignatura y corte con competencias, unidades y niveles de desempeño; sus actividades forman la planilla; revisión de coordinación y copia de planes; ver `docs/14_…`), **Comunicar** (mensajes con confirmación de lectura y horario de atención, circulares con informe de lectura, agenda, avisos automáticos y resumen semanal por hijo; ver `docs/13_…`), **Documentos y certificados** (boletines de periodo en PDF, constancias y certificados de notas con código QR verificable y registro con anulación; ver `docs/12_…`), **Convivencia** (casos con la ruta de atención de la Ley 1620, descargos, citaciones, compromisos, remisiones a orientación y vista para familias; ver `docs/11_…`), **Mis clases** («Mi día», asistencia en un toque, novedades por frase o voz, diario, tarea y modo sin conexión; ver `docs/10_…`), **estudiantes** (ficha única con acudientes, matrícula, notas, observador, línea de tiempo e importación CSV; ver `docs/09_…`), **calificaciones** (planillas, cortes, cierre y solicitudes de cambio; ver `docs/08_…`), **horarios** (programación con validación de conflictos), **docentes, grupos, asignaturas y asignación docente** disponibles (ver `docs/06_…`).

**Fase 1 completada:** arquitectura, autenticación web (cookie + CSRF) y móvil (token), roles y permisos con reglas anti-escalamiento, gestión de usuarios y roles, auditoría, layout responsive y dashboard extensible con datos reales. Ver `docs/04_FASE1_VALIDACION.md`.

## Requisitos

- PHP ≥ 8.3 con `pdo_mysql`, Composer 2
- Node.js ≥ 20 (probado con 22)
- MySQL 8 (local o `docker compose up -d mysql`)

## Puesta en marcha (desarrollo)

```bash
docker compose up -d mysql
```

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

`.env.example` ya trae los valores locales (`DB_PASSWORD=sige_local_dev`, igual que `docker-compose.yml`, y `SEED_DEMO_PASSWORD=SigeDemo2026`). Si deja `SEED_DEMO_PASSWORD` vacío, el seeder genera una contraseña aleatoria y la imprime una sola vez.

Para usar el **Motor de IA**, escriba su llave en `ANTHROPIC_API_KEY` (Claude) o ponga `AI_DRIVER=openai` y su llave en `OPENAI_API_KEY` (OpenAI); ver `docs/20_MODULO_IA.md`. Sin llave, la plataforma funciona igual y los botones de IA aparecen deshabilitados.

```bash
php artisan migrate --seed
```

```bash
php artisan serve --port=8000
```

En otra terminal:

```bash
cd frontend
npm install
npm run dev
```

Abra http://localhost:5173. Vite redirige `/api` y `/sanctum` al backend, así que la SPA y la API comparten origen y la cookie de sesión funciona sin configuración adicional.

### Cuentas de demostración (ficticias)

Una por rol, todas con la contraseña del seeder: `superadmin@sige.test`, `admin@sige.test`, `rectoria@sige.test`, `coordinacion@sige.test`, `secretaria@sige.test`, `docente@sige.test`, `orientacion@sige.test`, `tesoreria@sige.test`, `estudiante@sige.test`, `acudiente@sige.test`, `administrativo@sige.test`. Además hay cuentas de demostración por persona con la misma contraseña: `familia.{número}@sige.test` (acudientes), `docente.{número}@sige.test` (docentes) y `estudiante.{número}@sige.test` (estudiantes). El seeder de demo **no se ejecuta en producción**.

## Pruebas

```bash
cd backend && php artisan test
```

```bash
cd frontend && npm test && npm run typecheck && npm run lint
```

Validación de extremo a extremo en navegador (requiere backend y `npm run dev` activos, base recién sembrada):

```bash
cd frontend && node e2e/fase1.cjs
```

## Autenticación

| Cliente | Flujo |
|---|---|
| SPA web | `GET /sanctum/csrf-cookie` → `POST /api/v1/auth/login {email, password}` → cookie de sesión HttpOnly. Las peticiones envían `X-XSRF-TOKEN`. Ningún token en `localStorage`. |
| Móvil / integraciones | `POST /api/v1/auth/login {email, password, device_name}` → `{ token }`. Enviar `Authorization: Bearer <token>`. Vigencia: `SANCTUM_TOKEN_EXPIRATION` (30 días por defecto); revocable en `DELETE /auth/tokens/{id}`. |

Límite: 5 intentos **fallidos** por minuto por correo+IP y 20 peticiones por minuto por IP; todo intento queda en `login_attempts`.

## Despliegue a producción (resumen)

Guía paso a paso para hosting compartido (Hostinger, subdominio con SSH): `docs/21_DESPLIEGUE_HOSTINGER.md`, con el script `deploy/hostinger/deploy.sh`.

1. `APP_ENV=production`, `APP_DEBUG=false`, HTTPS obligatorio (se fuerza el esquema `https`).
2. `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN` y `SANCTUM_STATEFUL_DOMAINS` con el dominio real del SPA; `CORS_ALLOWED_ORIGINS` solo con ese origen.
3. `php artisan migrate --force` y `php artisan db:seed --class=PermissionSeeder --force` (idempotente: sincroniza el catálogo de permisos en cada despliegue).
4. `php artisan config:cache route:cache` y un worker de colas (`php artisan queue:work`) supervisado.
5. Frontend: `npm run build` y servir `frontend/dist` desde el mismo dominio (o subdominio) que la API.
6. Copias de seguridad diarias de MySQL con restauración probada periódicamente (ver política en `docs/01_ARQUITECTURA_Y_ANALISIS.md`).

## Documentación

- `docs/01_ARQUITECTURA_Y_ANALISIS.md`: arquitectura, módulos, ER, carpetas, matriz de roles, dashboard, cronograma, MVP, navegación, endpoints y criterios de aceptación.
- `docs/02_DICCIONARIO_DE_DATOS.md`: todas las tablas del sistema (Fase 1 implementada; demás fases especificadas).
- `docs/03_API_V1.md` y `docs/openapi.yaml`: contrato de la API.
- `docs/04_FASE1_VALIDACION.md`: criterios de aceptación de la Fase 1 y su evidencia.
- `docs/05_INSTALACION_LOCAL.md`: instalación paso a paso en Windows, Mac o Linux.
- `docs/06_MODULO_DOCENTES_GRUPOS_ASIGNATURAS.md`: docentes, grupos, asignaturas y asignación docente.
- `docs/07_MODULO_HORARIOS.md`: programación académica, conflictos, excepciones, aulas y disponibilidad.
- `docs/08_MODULO_CALIFICACIONES.md`: planillas de notas, actividades, cortes, cierre y solicitudes de cambio.
- `docs/09_MODULO_ESTUDIANTES.md`: ficha única, acudientes, matrícula, observador, privacidad e importación CSV.
- `docs/10_MODULO_MIS_CLASES.md`: «Mi día», asistencia, novedades, diario y tarea, modo sin conexión y corrección por coordinación.
- `docs/11_MODULO_CONVIVENCIA.md`: casos de convivencia, ruta de atención (tipos I, II y III), remisiones a orientación y privacidad por rol.
- `docs/12_MODULO_DOCUMENTOS.md`: boletines, constancias y certificados en PDF, verificación pública por QR, registro y anulación.
- `docs/13_MODULO_COMUNICAR.md`: mensajes, circulares, agenda, avisos automáticos y resumen semanal para familias.
- `docs/14_MODULO_PLANEAR.md`: planeación por asignatura y corte, revisión de coordinación, copia de planes y relación con la planilla y el diario de clase.
- `docs/15_MODULO_EVALUAR.md`: rúbricas, entregas, pruebas en línea, recuperaciones (Decreto 1290) y homologaciones, y su efecto en la nota del corte.
- `docs/16_MODULO_ANALITICA.md`: tablero, semáforo de riesgo con reglas configurables, seguimiento de alertas, comisión de evaluación y reporte DANE.
- `docs/17_MODULO_PIAR.md`: PIAR generado a partir del diagnóstico (Decreto 1421), revisión, acta con la familia, seguimiento y ajustes automáticos.
- `docs/18_MODULO_ADMISIONES.md`: admisiones y matrícula del año siguiente: renovación de antiguos, pre-inscripción pública, documentos, entrevista, decisión, cupos y matrícula.
- `docs/19_MODULO_FINANZAS.md`: finanzas y cartera: tarifas, cuotas, pagos, mora, cartera, acuerdos, conciliación bancaria, paz y salvo y estado de cuenta de la familia.
- `docs/21_DESPLIEGUE_HOSTINGER.md`: publicación en un subdominio de Hostinger (SSH, `.env`, frontend compilado, tarea programada y actualizaciones).
- `docs/20_MODULO_IA.md`: motor de IA: funciones, anonimización (Ley 1581), configuración de la llave, plantillas, presupuesto, costos y bitácora.
- `docs/22_MODULO_RECURSOS.md`: recursos: biblioteca, banco de preguntas, visibilidad, calificaciones, curaduría, uso en Evaluar y Planear y vista del estudiante.
- `docs/23_IDENTIDAD_VISUAL.md`: logo, colores, tipografía y uso de la marca Kernel Aula en la interfaz.
