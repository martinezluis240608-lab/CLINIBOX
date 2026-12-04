<?php

declare(strict_types=1);

// Define las rutas base para que el resto de la aplicacion encuentre sus archivos.
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'app');

// Carga el autoload de clases y las funciones compartidas antes de atender la peticion.
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Autoloader.php';
require APP_PATH . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'helpers.php';

// Endurece cookies/sesiones antes de iniciar el manejador de sesión.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
$secureCookieOverride = getenv('CLINIBOX_SESSION_SECURE');
if ($secureCookieOverride !== false) {
    $isHttps = filter_var($secureCookieOverride, FILTER_VALIDATE_BOOLEAN);
}
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
$sessionHandler = strtolower((string) (getenv('CLINIBOX_SESSION_HANDLER') ?: 'files'));
if ($sessionHandler === 'redis') {
    $redisSessionPath = getenv('CLINIBOX_SESSION_SAVE_PATH') ?: '';
    if (!extension_loaded('redis') || $redisSessionPath === '' ||
        ini_set('session.save_handler', 'redis') === false || ini_set('session.save_path', $redisSessionPath) === false) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'El almacenamiento compartido de sesión no está configurado correctamente.';
        exit;
    }
} elseif ($sessionHandler !== 'files') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'El manejador de sesión configurado no está soportado.';
    exit;
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, private');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

// Mantiene los datos de sesion disponibles para autenticacion y permisos.
session_start();

// Carga la configuracion global, incluida la conexion con la base de datos.
$GLOBALS['config'] = require APP_PATH . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
if (strtolower((string) ($GLOBALS['config']['environment'] ?? 'development')) === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

try {
    \App\Core\SessionGuard::enforce();
} catch (Throwable $error) {
    error_log('CliniBox session validation: ' . $error->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo validar la sesión. Intenta de nuevo más tarde.';
    exit;
}

use App\Core\Router;

$_SERVER['CLINIBOX_REQUEST_ID'] = bin2hex(random_bytes(16));
header('X-Request-ID: ' . $_SERVER['CLINIBOX_REQUEST_ID']);

// Registra las rutas de la aplicacion y envia la peticion al controlador correspondiente.
$router = new Router();
$routes = require ROOT_PATH . DIRECTORY_SEPARATOR . 'routes' . DIRECTORY_SEPARATOR . 'web.php';
$routes($router);

ob_start();
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
$responseBody = ob_get_clean();
$contentType = '';
foreach (headers_list() as $responseHeader) {
    if (stripos($responseHeader, 'Content-Type:') === 0) {
        $contentType = strtolower($responseHeader);
        break;
    }
}
if ($contentType === '' || strpos($contentType, 'text/html') !== false) {
    $basePath = \app_base_path();
    $responseBody = \rewrite_legacy_public_paths($responseBody);
    $configScript = '<script>window.CLINIBOX_BASE_PATH=' . json_encode($basePath, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';window.cliniboxUrl=function(path){return window.CLINIBOX_BASE_PATH+"/"+String(path||"").replace(/^\\/+/,"");};</script>';
    $responseBody = preg_replace('/(<head\b[^>]*>)/i', '$1' . $configScript, $responseBody, 1) ?? $responseBody;
}
echo $responseBody;
