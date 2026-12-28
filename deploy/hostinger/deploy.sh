#!/usr/bin/env bash
# Instala o actualiza el backend de Kernel Aula en Hostinger (por SSH).
# Uso:  bash deploy/hostinger/deploy.sh /ruta/a/public_html
# El frontend se compila en el computador y se sube aparte (ver docs/21_DESPLIEGUE_HOSTINGER.md).
set -euo pipefail

WEB_DIR="${1:?Indique la carpeta pública del subdominio, p. ej. ~/domains/kernel.midominio.com/public_html}"
APP_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
BACKEND="$APP_DIR/backend"

# PHP 8.3 o superior (en Hostinger la consola puede traer otra versión por defecto).
PHP=php
if ! php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then
  for p in /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php; do [ -x "$p" ] && PHP="$p" && break; done
fi
echo "PHP: $($PHP -r 'echo PHP_VERSION;')"
COMPOSER="$(command -v composer2 || command -v composer)"

cd "$APP_DIR"
git pull --ff-only

cd "$BACKEND"
[ -f .env ] || { echo "Falta backend/.env: cópielo de backend/.env.example y complételo (ver la guía)."; exit 1; }
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction
grep -q '^APP_KEY=base64' .env || "$PHP" artisan key:generate --force
"$PHP" artisan migrate --force
"$PHP" artisan db:seed --class=PermissionSeeder --force
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache

# Punto de entrada y reglas del servidor web en la carpeta pública.
mkdir -p "$WEB_DIR"
sed "s#__BACKEND__#$BACKEND#" "$APP_DIR/deploy/hostinger/index.php" > "$WEB_DIR/index.php"
cp "$APP_DIR/deploy/hostinger/.htaccess" "$WEB_DIR/.htaccess"
rm -f "$WEB_DIR/default.php"

echo "Backend listo. Falta (o se actualiza aparte) el frontend: suba el contenido de frontend/dist a $WEB_DIR"
