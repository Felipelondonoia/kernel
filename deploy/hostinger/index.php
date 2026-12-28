<?php

/*
| Punto de entrada de Laravel en el hosting compartido (Hostinger).
| La carpeta pública del subdominio sirve el frontend compilado (index.html y assets/)
| y este archivo atiende solo /api, /sanctum y /up (ver .htaccess).
| El código del backend vive FUERA de la carpeta pública: __BACKEND__ lo reemplaza deploy.sh.
*/

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$backend = '__BACKEND__';

if (file_exists($maintenance = $backend.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $backend.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $backend.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
