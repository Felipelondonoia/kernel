# Instalación local paso a paso (Windows, Mac o Linux)

Tiempo aproximado: 20–30 minutos la primera vez, casi todo esperando descargas.

## 1. Instalar las herramientas (una sola vez)

| Herramienta | Para qué | Cómo instalarla |
|---|---|---|
| **PHP 8.3+ y Composer** | Ejecutar el backend (Laravel) | Windows y Mac: instale **Laravel Herd** (herd.laravel.com), que trae PHP y Composer. Linux: `sudo apt install php8.3-cli php8.3-mysql php8.3-xml php8.3-mbstring php8.3-curl php8.3-zip php8.3-intl unzip` y Composer desde getcomposer.org. |
| **Node.js 22 LTS** | Ejecutar el frontend (React) | nodejs.org → versión LTS |
| **Docker Desktop** | Base de datos MySQL sin instalarla a mano | docker.com/products/docker-desktop. Ábralo y espere a que diga *running*. |

Compruebe en una terminal (en Windows: PowerShell; en Mac: Terminal):

```bash
php -v
```

```bash
composer -V
```

```bash
node -v
```

```bash
docker -v
```

Las cuatro deben mostrar una versión. PHP debe ser 8.3 o superior y Node 20 o superior.

> **Sin Docker:** instale MySQL 8 (o use el de Herd Pro / XAMPP), cree la base `sige` y el usuario `sige` con contraseña `sige_local_dev`, y omita el paso 3.

### Si ya usa XAMPP (MariaDB + phpMyAdmin)

Funciona con la MariaDB de XAMPP (verificado con MariaDB: 88 de 88 pruebas). No necesita Docker ni otro MySQL.

1. Encienda **MySQL Database** en el panel de XAMPP.
2. En phpMyAdmin → **Bases de datos** → nombre `sige`, cotejamiento `utf8mb4_unicode_ci` → **Crear**. (Opcional, solo para correr las pruebas: cree también `sige_test` igual.)
3. En el paso 4, después de copiar `.env.example` a `.env`, use el usuario `root` sin contraseña de XAMPP:
   - Mac: `sed -i '' 's/^DB_USERNAME=.*/DB_USERNAME=root/; s/^DB_PASSWORD=.*/DB_PASSWORD=/' .env`
   - Windows: edite `.env` y deje `DB_USERNAME=root` y `DB_PASSWORD=` (vacío).
4. Si `migrate` responde *Connection refused*, agregue al final de `.env` el socket de XAMPP:
   - Mac: `DB_SOCKET=/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock`

**PHP:** el proyecto requiere PHP 8.3 o superior en la terminal. El PHP de XAMPP (8.2) no sirve para este proyecto, pero no hay que cambiarlo: la aplicación no usa el Apache de XAMPP, se ejecuta con `php artisan serve`. En Mac instale PHP con `brew install php` y compruebe con `php -v`.

### Mac sin Docker (recomendado en Mac): MySQL con Homebrew

Si no tiene Homebrew, instálelo desde https://brew.sh. Luego:

```bash
brew install mysql@8.4
```

```bash
brew services start mysql@8.4
```

```bash
echo 'export PATH="/opt/homebrew/opt/mysql@8.4/bin:$PATH"' >> ~/.zshrc && source ~/.zshrc
```

Cree la base de datos y el usuario que espera el proyecto:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS sige CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE IF NOT EXISTS sige_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS 'sige'@'localhost' IDENTIFIED BY 'sige_local_dev'; CREATE USER IF NOT EXISTS 'sige'@'127.0.0.1' IDENTIFIED BY 'sige_local_dev'; GRANT ALL ON sige.* TO 'sige'@'localhost'; GRANT ALL ON sige.* TO 'sige'@'127.0.0.1'; GRANT ALL ON sige_test.* TO 'sige'@'localhost'; GRANT ALL ON sige_test.* TO 'sige'@'127.0.0.1'; FLUSH PRIVILEGES;"
```

Con esto omita el paso 3 (Docker).

## 2. Descomprimir el proyecto

Descomprima `sige-fase1.zip` en una carpeta sin espacios raros, por ejemplo `Documentos/sige`. Abra una terminal **dentro de la carpeta `sige`**.

## 3. Iniciar la base de datos

```bash
docker compose up -d mysql
```

La primera vez descarga la imagen de MySQL (1–3 minutos). Queda corriendo en segundo plano.

## 4. Preparar el backend

> **Importante:** todos los comandos de este paso se ejecutan **dentro de la carpeta `backend`**. Si `composer install` dice que no encuentra `composer.json`, está en la carpeta equivocada.

```bash
cd backend
```

Copie la configuración de ejemplo. En **Mac/Linux**:

```bash
cp .env.example .env
```

En **Windows (PowerShell)**:

```powershell
Copy-Item .env.example .env
```

Instale las dependencias y genere la llave de la aplicación:

```bash
composer install
```

```bash
php artisan key:generate
```

Cree las tablas y los datos de demostración (si MySQL acaba de arrancar y da error de conexión, espere 30 segundos y repita):

```bash
php artisan migrate --seed
```

Inicie la API y **deje esta terminal abierta**:

```bash
php artisan serve
```

Debe decir `Server running on [http://127.0.0.1:8000]`.

## 5. Preparar el frontend (en una segunda terminal)

Abra otra terminal dentro de la carpeta `sige` y ejecute:

```bash
cd frontend
```

```bash
npm install
```

```bash
npm run dev
```

Debe mostrar `Local: http://localhost:5173/`. Deje también esta terminal abierta.

## 6. Entrar

Abra **http://localhost:5173** en el navegador.

| Cuenta | Qué puede ver |
|---|---|
| `admin@sige.test` | Usuarios, roles, auditoría y dashboard institucional |
| `superadmin@sige.test` | Todo, incluida la edición de roles y permisos |
| `docente@sige.test` | Solo su panel (para comparar) |
| `rectoria@`, `coordinacion@`, `secretaria@`, `estudiante@`, `acudiente@`, `administrativo@sige.test` | Un rol cada una |

Contraseña de todas: **`SigeDemo2026`**

## Abrirlo desde otros equipos de la misma red (opcional)

1. Averigüe la IP de su computador: Windows `ipconfig` (línea *IPv4*), Mac `ipconfig getifaddr en0`. Ejemplo: `192.168.1.50`.
2. En `backend/.env`, agregue esa IP:
   ```
   SANCTUM_STATEFUL_DOMAINS=localhost:5173,192.168.1.50:5173
   ```
3. Reinicie `php artisan serve` (Ctrl+C y de nuevo) y ejecute el frontend así:
   ```bash
   npm run dev -- --host 0.0.0.0
   ```
4. Desde otro equipo abra `http://192.168.1.50:5173`. Si no carga, permita Node.js en el firewall de Windows cuando lo pregunte.

## Uso diario

- Para volver a usarlo: `docker compose up -d mysql`, luego `php artisan serve` en `backend` y `npm run dev` en `frontend`.
- Para dejar los datos de demostración como al inicio: `php artisan migrate:fresh --seed` en `backend`.
- Para apagar la base de datos: `docker compose down` (los datos se conservan).

## Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL no está listo: espere 30 s o revise que Docker Desktop esté abierto (`docker compose ps`). |
| `could not find driver` | Falta la extensión MySQL de PHP. Con Herd viene incluida; en Linux instale `php8.3-mysql`. |
| El puerto 3306 está ocupado | Ya tiene otro MySQL. Detenga ese servicio, o cambie `"3306:3306"` por `"3307:3306"` en `docker-compose.yml` y ponga `DB_PORT=3307` en `backend/.env`. |
| El login no avanza o dice "sesión expiró" | Entre por `http://localhost:5173` (no por `127.0.0.1`) y verifique que `php artisan serve` siga abierto. |
| Página en blanco | Revise la terminal de `npm run dev`; si falta algo, repita `npm install`. |
| `php` o `composer` no se reconoce (Windows) | Cierre y abra de nuevo la terminal después de instalar Herd. |
