# API REST v1 — Contrato (Fase 1)

Base: `/api/v1`. JSON en UTF-8. Cabecera `Accept: application/json` obligatoria. Especificación formal: `openapi.yaml`.

## Convenciones

**Éxito**: `{ "data": ... }`. Listados paginados:

```json
{
  "data": [ ... ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "from": 1, "last_page": 4, "per_page": 15, "to": 15, "total": 52, "path": "..." }
}
```

**Parámetros de listado**: `page`, `per_page` (1–100, defecto 15), `search`, `sort=campo` / `sort=-campo` (solo campos permitidos), `filter[clave]=valor`.

**Errores**: `{ "message": string, "code": string, "errors"?: { campo: string[] } }`

| HTTP | code | Cuándo |
|---|---|---|
| 401 | `unauthenticated` | Sin sesión o token válido |
| 401 | `account_inactive` | La cuenta fue desactivada (la sesión o el token se revocan en ese momento) |
| 403 | `forbidden` | Sin permiso, registro de otra institución o regla anti-escalamiento |
| 404 | `not_found` | Recurso inexistente |
| 419 | `csrf_mismatch` | Token CSRF vencido (la SPA renueva y reintenta una vez) |
| 422 | `validation_error` | Datos inválidos (`errors` por campo) |
| 422 | `business_rule` / `last_superadmin` | Regla de negocio violada |
| 429 | `too_many_requests` | Límite de peticiones |
| 500 | `server_error` | Error inesperado (sin detalles en producción) |

La autorización se evalúa **antes** que la validación: un usuario sin permiso recibe 403 y no puede sondear las reglas de validación.

## Autenticación

| Método y ruta | Descripción |
|---|---|
| `POST /auth/login` | `{email, password, device_name?}`. Sin `device_name` (SPA): crea sesión y responde `token: null`. Con `device_name` (móvil): responde `token`, `token_type: "Bearer"`, `expires_in_minutes`. |
| `POST /auth/logout` | Revoca el token actual o invalida la sesión. |
| `GET /auth/me` | Perfil, institución, roles y **permisos efectivos** (para construir el menú). |
| `PUT /auth/password` | `{current_password, password, password_confirmation}`. Cambia la contraseña propia (10+ caracteres, mayúscula, minúscula y número; distinta de la actual), quita `must_change_password`, cierra las demás sesiones y dispositivos y conserva la actual. Límite: 6 por minuto. Responde el perfil. |
| `GET /auth/tokens` | Dispositivos (tokens) del usuario. |
| `DELETE /auth/tokens/{id}` | Desconecta un dispositivo propio. |

**Contraseña temporal.** Mientras `must_change_password` sea `true` (cuentas creadas por el colegio: familias matriculadas, docentes con cuenta, usuarios creados por un administrador), toda ruta protegida responde `403` con `code: "password_change_required"`, salvo `GET /auth/me`, `PUT /auth/password` y `POST /auth/logout`. La aplicación web lleva al usuario a `/cambiar-contrasena`.

## Usuarios — permiso `users.*`

| Método y ruta | Permiso | Notas |
|---|---|---|
| `GET /users` | `users.view` | `search`, `sort` (name, email, created_at, last_login_at), `filter[role]`, `filter[is_active]`. Limitado a la institución del usuario. |
| `POST /users` | `users.create` (+ `users.assign_roles` si envía `roles`) | `{name, email, password, password_confirmation, is_active?, must_change_password?, roles?[]}` |
| `GET /users/{id}` | `users.view` o el propio usuario | Incluye `direct_permissions`. |
| `PUT /users/{id}` | `users.update` | Cambiar la contraseña revoca los tokens del usuario. |
| `PATCH /users/{id}/status` | `users.delete` | `{is_active}`. Desactivar revoca tokens. |
| `PUT /users/{id}/roles` | `users.assign_roles` | `{roles: string[]}` (reemplaza los roles). |
| `PUT /users/{id}/permissions` | `users.assign_permissions` | `{permissions: string[]}`: permisos directos, adicionales a los del rol. |

**Reglas anti-escalamiento** (`AccessControlService`): nadie cambia sus propios roles, permisos ni estado; solo un superadministrador asigna ese rol o gestiona a otro superadministrador; nadie otorga, directamente o mediante un rol, permisos que no posee; siempre debe quedar un superadministrador activo.

## Roles y permisos

| Método y ruta | Permiso |
|---|---|
| `GET /roles` (`?only_active=1`) | `roles.view` o `users.assign_roles` |
| `GET /roles/{id}` | ídem |
| `POST /roles` | `roles.create`: `{display_name, description?, permissions[]}`; el identificador se genera a partir del nombre visible. |
| `PUT /roles/{id}` | `roles.update`. El rol superadministrador no se modifica; los roles de sistema solo los modifica un superadministrador y no se renombran; nadie (salvo superadministrador) edita un rol que tenga asignado. |
| `PATCH /roles/{id}/status` | `roles.delete`. Los roles de sistema no se desactivan. |
| `GET /permissions` | Catálogo agrupado por módulo: `[{module, label, permissions:[{name, action, description}]}]`. |

## Auditoría

`GET /audit-logs` (`audit.view`): `filter[event]` (prefijo, p. ej. `user.`), `filter[user_id]`, `filter[auditable_type]`, `filter[auditable_id]`, `filter[from]`, `filter[to]`, `sort` (created_at, event).

Eventos actuales: `auth.login`, `auth.logout`, `user.created`, `user.updated`, `user.activated`, `user.deactivated`, `user.roles_updated`, `user.permissions_updated`, `role.created`, `role.updated`, `role.activated`, `role.deactivated`.

## Dashboard

`GET /dashboard/summary?from=YYYY-MM-DD&to=YYYY-MM-DD&campus_id=` (`dashboard.view`; rango máximo de un año).

```json
{ "data": { "filters": {"from": "...", "to": "..."}, "generated_at": "...", "widgets": [
  { "key": "active_users", "type": "kpi", "title": "Usuarios activos", "value": 9, "description": "...", "tone": "default" },
  { "key": "audit_activity", "type": "series", "title": "...", "data": [{"label": "2026-11-17", "value": 3}] },
  { "key": "users_by_role", "type": "distribution", "title": "...", "data": [{"label": "Docente", "value": 1}] },
  { "key": "my_account", "type": "list", "title": "Mi cuenta", "items": [{"label": "Roles", "value": "Docente"}] }
]}}
```

Solo se devuelven los widgets autorizados para el usuario. Cada fase agrega proveedores (`App\Services\Dashboard\Widgets`) sin cambiar el contrato.

## Docentes, grupos, asignaturas y asignación docente

Ver la tabla de endpoints, reglas y códigos de error en `06_MODULO_DOCENTES_GRUPOS_ASIGNATURAS.md`.

## Programación académica (horarios, aulas, disponibilidad)

Ver endpoints, formato de conflictos (409 `schedule_conflict`) y reglas en `07_MODULO_HORARIOS.md`.

## Finanzas y cartera

Ver endpoints, permisos y códigos de error en `19_MODULO_FINANZAS.md`.

## Motor de IA

Ver endpoints (`/api/v1/ai/*`), permisos y códigos de error `ai_*` en `20_MODULO_IA.md`. Las generaciones tienen límite de 10 por minuto por usuario (429).

## Notas para React Native

- Usar el flujo de token (`device_name` = modelo del dispositivo) y guardar el token en `expo-secure-store`, nunca en `AsyncStorage`.
- `GET /auth/me` entrega los permisos efectivos para adaptar la navegación; el backend sigue autorizando cada operación.
- Ante `401` con `code=account_inactive` o `unauthenticated`, borrar el token y volver al login.
- Los tipos TypeScript del contrato están en `frontend/src/types/api.ts` y pueden extraerse a un paquete compartido.

## Recursos

Ver endpoints (`/api/v1/resources/*` y `/api/v1/my-resources`), permisos y reglas de visibilidad en `22_MODULO_RECURSOS.md`.
