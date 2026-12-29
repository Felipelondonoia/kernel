# Despliegue en Hostinger (hosting compartido)

Guía para publicar Kernel Aula en un subdominio de Hostinger (por ejemplo `kernel.midominio.com`), con plan *Premium Web Hosting* o superior, PHP 8.3, MySQL y acceso SSH.

## Cómo queda instalado

```
~/kernel/                                   ← el repositorio (código, fuera de la web)
   backend/.env                             ← configuración y llaves (nunca público)
~/domains/kernel.midominio.com/public_html/ ← carpeta pública del subdominio
   index.html, assets/, favicon.svg         ← frontend compilado (se sube desde el computador)
   index.php, .htaccess                     ← los copia deploy.sh
```

El `.htaccess` envía `/api`, `/sanctum` y `/up` a Laravel. Cualquier otra ruta abre la aplicación web. Además, obliga a usar HTTPS.

## Antes de empezar (hPanel)

1. **SSL:** en *Seguridad → SSL*, el subdominio debe tener el certificado activo. Hostinger lo instala gratis.
2. **PHP:** en *Configuración PHP*, elija la versión 8.3. Revise que estén activas las extensiones `pdo_mysql`, `mbstring`, `dom`, `xml`, `xmlreader`, `zip`, `fileinfo`, `iconv`, `openssl` y `gd`.
3. **Base de datos:** en *Bases de datos → Administración*, cree una base, un usuario y una contraseña. Anote los nombres completos: Hostinger les antepone un prefijo, por ejemplo `u123456789_kernel`.
4. **SSH:** en *Acceso SSH*, actívelo y anote la IP, el puerto (normalmente 65002) y el usuario.

## Instalación (por SSH)

```bash
ssh -p 65002 u123456789@IP
```

```bash
php -v
```

Si la versión es menor que 8.3, use `/opt/alt/php83/usr/bin/php` en lugar de `php` en los comandos de esta guía. `deploy.sh` la detecta solo.

```bash
ls ~/domains
```

Confirme que existe `kernel.midominio.com`. La carpeta pública es `~/domains/kernel.midominio.com/public_html`.

```bash
cd ~ && git clone https://github.com/Felipelondonoia/kernel.git kernel
```

```bash
cd ~/kernel/backend && cp .env.example .env && nano .env
```

Cambie estos valores y deje el resto como está:

```dotenv
APP_ENV=staging            # demostración con datos ficticios; «production» para un colegio real
APP_DEBUG=false
APP_URL=https://kernel.midominio.com
LOG_LEVEL=warning

DB_HOST=localhost
DB_DATABASE=u123456789_kernel
DB_USERNAME=u123456789_kernel
DB_PASSWORD=la-contraseña-de-la-base

SESSION_DOMAIN=kernel.midominio.com
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=kernel.midominio.com
CORS_ALLOWED_ORIGINS=https://kernel.midominio.com

FRONTEND_URL=https://kernel.midominio.com   # con ella se arman los enlaces que van por correo

# Correo (un buzón del dominio creado en hPanel → Correos)
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_SCHEME=smtps
MAIL_USERNAME=admisiones@midominio.com
MAIL_PASSWORD=la-contraseña-del-buzón
MAIL_FROM_ADDRESS=admisiones@midominio.com
MAIL_FROM_NAME="Kernel Aula"

SEED_DEMO_PASSWORD=una-contraseña-propia-larga   # no use la de ejemplo: el repositorio es público

AI_DRIVER=openai           # o anthropic
OPENAI_API_KEY=sk-...
```

Para guardar en `nano`: **Ctrl + O**, **Enter** y luego **Ctrl + X** para salir.

```bash
bash ~/kernel/deploy/hostinger/deploy.sh ~/domains/kernel.midominio.com/public_html
```

El script hace lo siguiente:

- descarga la última versión;
- instala las dependencias sin las de desarrollo;
- genera `APP_KEY`;
- ejecuta las migraciones y sincroniza los permisos;
- guarda la configuración en caché;
- copia `index.php` y `.htaccess` en la carpeta pública.

**Solo para la demostración**, cargue una vez los datos ficticios. Los datos de demostración no se cargan con `APP_ENV=production`.

```bash
cd ~/kernel/backend && php artisan db:seed --force
```

## Frontend (desde el computador)

El hosting compartido no compila el frontend: se compila en el computador y se sube.

```bash
cd ~/Downloads/sige && git pull && cd frontend && npm install && npm run build
```

```bash
scp -P 65002 -r dist/* u123456789@IP:domains/kernel.midominio.com/public_html/
```

## Tarea programada

En hPanel, *Avanzado → Tareas Cron*, cree una tarea **cada minuto** con este comando:

```
/usr/bin/php /home/u123456789/kernel/backend/artisan schedule:run
```

Si `php -v` mostró una versión menor que 8.3, use `/opt/alt/php83/usr/bin/php` en lugar de `/usr/bin/php`. La tarea calcula los recargos por mora cada noche.

## Actualizar a una versión nueva

Por SSH:

```bash
bash ~/kernel/deploy/hostinger/deploy.sh ~/domains/kernel.midominio.com/public_html
```

En el computador, compile y suba otra vez el frontend, con los dos comandos de la sección *Frontend*.

## Problemas frecuentes

| Síntoma | Causa y solución |
|---|---|
| La página da error 500 | Revise `~/kernel/backend/storage/logs/laravel.log`. Si cambió el `.env`, vuelva a ejecutar `deploy.sh` o `php artisan config:cache`. |
| «Invalid default value» al migrar | Versión antigua del código: actualice con `git pull`. |
| El ingreso vuelve a la pantalla de login | `SESSION_DOMAIN` y `SANCTUM_STATEFUL_DOMAINS` deben ser exactamente el subdominio, sin `https://`, y el sitio debe abrirse con `https://`. |
| Al recargar una página sale 404 | Falta el `.htaccess` en la carpeta pública: vuelva a ejecutar `deploy.sh`. |
| Los enlaces de los correos llevan a `localhost` | Falta `FRONTEND_URL` en el `.env`: póngala con la dirección del sitio y ejecute `php artisan config:cache`. |
| «El correo no salió» al enviar un enlace | Revise `MAIL_*` en el `.env` y que el buzón exista en hPanel; el detalle queda en `storage/logs/laravel.log`. |
| Se ve la página por defecto de Hostinger | Borre `default.php` de la carpeta pública y suba el frontend. |

## Verificación

Este procedimiento se probó en un servidor Apache con `.htaccess` y MySQL en el modo de XAMPP y de hosting compartido (`explicit_defaults_for_timestamp` desactivado), con las dependencias de producción y los datos de demostración. Funcionaron el ingreso, las rutas directas y las recargas de la aplicación, y la API con sesión, sin errores de JavaScript.

En Hostinger real no se ha probado, porque requiere su cuenta.
