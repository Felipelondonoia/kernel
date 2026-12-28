# Fase 1: validación de criterios de aceptación

Fecha de verificación: 2026-11-17. Entorno: PHP 8.3, Laravel 13.43, MySQL 8.0.46, Node 22, Chromium (Playwright).

## Resultado

| Suite | Resultado |
|---|---|
| Backend: `php artisan test` (MySQL `sige_test`) | **41 pruebas, 276 aserciones, todas aprobadas** |
| Frontend: `npm test` (Vitest + Testing Library + MSW) | **7 pruebas aprobadas** (estables en ejecuciones repetidas) |
| Frontend: `npm run typecheck`, `npm run lint`, `npm run build` | Sin errores ni advertencias |
| Estilo PHP: `vendor/bin/pint --test` | Aprobado |
| Extremo a extremo: `node e2e/fase1.cjs` (navegador real, API real, MySQL real) | **17/17 verificaciones** |

## Criterios del módulo núcleo (M0) y del dashboard (M1)

| Criterio | Prueba automatizada | Evidencia E2E |
|---|---|---|
| Login web por cookie HttpOnly, sin token en el navegador | `AuthTest::test_spa_login_uses_session_cookie_and_returns_no_token` | Cookie HttpOnly verificada; `localStorage` sin tokens |
| Login móvil por token Bearer con expiración | `test_mobile_client_gets_a_bearer_token_with_roles_and_permissions` | — |
| Cliente sin sesión debe enviar `device_name` | `test_client_without_session_must_send_device_name` | — |
| Mensaje genérico ante credenciales inválidas (sin enumeración de cuentas) e intento registrado | `test_invalid_credentials_use_generic_message_and_are_recorded` | `01-login.png`, error del backend visible |
| Usuario inactivo no ingresa | `test_inactive_user_cannot_log_in` | — |
| 5 intentos fallidos/min → 429 y bloqueo registrado; los ingresos exitosos no consumen el cupo | `test_login_is_throttled_…`, `test_successful_logins_do_not_consume_…` | — |
| Formato estándar de errores 401/403/422 | `test_unauthenticated_requests_get_standard_401`, `test_validation_errors_use_standard_format` | — |
| Logout invalida el token o la sesión | `test_logout_revokes_the_current_token` | `/auth/me` responde 401 tras cerrar sesión |
| Desactivar una cuenta corta el acceso de inmediato | `test_deactivated_user_loses_access_immediately_even_with_valid_token` | — |
| `me` devuelve roles y permisos efectivos | `test_mobile_client_gets_a_bearer_token…` | Menú construido a partir de ellos |
| Nadie modifica sus propios roles, permisos ni estado | `test_users_cannot_change_their_own_roles_permissions_or_status` | La UI oculta la acción en la fila propia |
| Solo un superadministrador asigna ese rol o gestiona a otro superadministrador | `test_admin_cannot_grant_superadmin_role`, `test_non_superadmin_cannot_manage_a_superadmin…`, `test_superadmin_can_manage_another_superadmin` | — |
| Nadie otorga permisos que no posee (directos o vía rol) | `test_cannot_grant_permissions_the_actor_does_not_hold`, `test_admin_cannot_assign_a_role_with_permissions_the_admin_lacks`, `RoleManagementTest::test_delegated_role_editor…` | `05-escalamiento-bloqueado.png` |
| 403 antes de validar (no se filtran reglas de validación) | `test_unauthorized_users_get_403_before_any_validation` | — |
| Aislamiento por institución | `test_admin_lists_only_users_of_own_institution…`, `test_admin_cannot_view_or_edit_users_of_another_institution` | — |
| Roles de sistema protegidos; el rol superadministrador es inmutable | `test_superadmin_role_and_system_roles_are_protected` | `06-rol-solo-lectura.png` |
| Roles inactivos no asignables | `test_inactive_roles_cannot_be_assigned` | — |
| Cambios de roles, permisos y usuarios auditados, sin contraseñas | `test_admin_creates_user_with_roles_and_operation_is_audited`, `test_changing_password_revokes_devices_and_is_not_logged_in_clear` | `07-auditoria.png` |
| Bitácora inmutable, filtrable y limitada a la institución | `DashboardAndAuditTest::test_audit_records_are_immutable`, `test_audit_log_is_filterable_and_scoped_to_institution` | — |
| Dashboard: solo widgets autorizados | `test_teacher_only_receives_widgets_they_are_authorized_for` | `08-docente-movil.png` |
| Dashboard: valores coinciden con la base de datos | `test_admin_widgets_reflect_real_database_values` | `02-dashboard-admin.png` |
| Filtros de fecha validados en el servidor | `test_dashboard_validates_date_range` | — |
| Menú muestra solo opciones autorizadas; la URL forzada da 403 en UI y API | `auth.test.tsx` (frontend) | `09-docente-menu-movil.png`; API respondió 403 al docente |
| Interfaz responsive sin desplazamiento horizontal | — | Verificado en Pixel 7 emulado |
| Catálogo de permisos coherente con la matriz de roles | `Unit/PermissionCatalogTest` (3 pruebas) | — |

## Defectos encontrados y corregidos durante la validación

1. **Redirección post-login duplicada** (E2E): la página de login y el guard navegaban a destinos distintos; con rutas diferidas quedaba el dashboard renderizado bajo `/usuarios`. Ahora solo el guard decide el destino.
2. **Carga diferida en asignación de roles** (E2E): `syncUserRoles` cargaba de forma diferida los permisos de cada rol; el modo estricto de Eloquent lo rechazaba fuera de las pruebas. Se corrigió con carga anticipada y se añadió la prueba de regresión `test_role_assignment_works_with_cold_permission_cache_and_strict_models` (falla sin la corrección).
3. **Cierre de sesión con datos en pantalla** (grabación del demo): `queryClient.clear()` eliminaba la consulta del perfil que observaba el proveedor de autenticación; la UI conservaba al usuario anterior y el guard devolvía al dashboard. Se corrigió y se añadió una prueba de regresión (falla sin la corrección) y una verificación E2E de la pantalla tras el cierre.
4. **Ruta del usuario anterior tras cerrar sesión** (grabación del demo): el guard recordaba la página actual al cerrar sesión, y el siguiente usuario ingresaba a ella (p. ej. un docente enviado a `/usuarios`). Ahora solo se recuerda la ruta cuando la sesión expira, no tras un cierre explícito.
5. **Validación antes que autorización**: un usuario sin permiso recibía 422 en lugar de 403. La autorización se movió a los FormRequests.

## Demo

`docs/demo/sige-fase1-demo.mp4` (86 s): recorrido guiado con subtítulos. Se regenera con `node e2e/demo.cjs` (backend y `npm run dev` activos, base recién sembrada).

## Pendiente para fases siguientes (fuera del alcance de la Fase 1)

- Vincular cuentas con `people`, estudiantes y docentes (Fase 2), y alcances por sede/grupo (`user_scopes`).
- Centro de notificaciones de la barra superior (Fase 6). No se incluyó un ícono sin funcionalidad.
- ~~Forzar el cambio de contraseña cuando `must_change_password = true`~~: hecho (`PUT /auth/password`, pantalla `/cambiar-contrasena` y bloqueo en el servidor; ver `docs/03_API_V1.md`).
- Exportación de bitácora (`audit.export`), retención automática de `login_attempts`, verificación de respaldos.
