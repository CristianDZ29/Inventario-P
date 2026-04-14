<?php
/**
 * index.php — Popularia
 * Router principal (Front Controller).
 * Equivalente a server.js de la versión Node.js.
 *
 * Recibe TODAS las peticiones vía .htaccess y las despacha al módulo PHP correcto.
 */

require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/helpers.php';

// Inicializar sesión (equivalente a app.use(session(...)))
initSession();

// ── Parsear la petición ────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'];
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Detectar base path para instalaciones en subdirectorio.
// Usamos SCRIPT_FILENAME para encontrar la raíz real en el filesystem,
// y comparamos con DOCUMENT_ROOT para deducir el subdirectorio.
$docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''), '/\\');
$basePath = '';
if ($docRoot && $scriptDir && strlen($scriptDir) > strlen($docRoot)) {
    $basePath = str_replace('\\', '/', substr($scriptDir, strlen($docRoot)));
}
if ($basePath && strpos($requestUri, $basePath) === 0) {
    $uri = substr($requestUri, strlen($basePath));
} else {
    $uri = $requestUri;
}

// Normalizar URI
$uri = '/' . trim($uri, '/');

// ── Handle CORS preflight (OPTIONS) ────────────────────────
if ($method === 'OPTIONS') {
    send_cors_headers();
    http_response_code(204);
    exit;
}

// ── Set CORS headers para todas las respuestas ─────────────
send_cors_headers();

// ── Rutas de la API (/api/*) ───────────────────────────────
if (strpos($uri, '/api/') === 0) {
    // Extraer el path relativo al módulo
    $apiPath = substr($uri, 4); // Quita "/api"

    if (strpos($apiPath, '/auth') === 0) {
        $subPath = substr($apiPath, 5) ?: '/';
        require __DIR__ . '/api/auth.php';

    } elseif (strpos($apiPath, '/inventario') === 0) {
        $subPath = substr($apiPath, 11) ?: '/';
        require __DIR__ . '/api/inventario.php';

    } elseif (strpos($apiPath, '/usuarios') === 0) {
        $subPath = substr($apiPath, 9) ?: '/';
        require __DIR__ . '/api/usuarios.php';

    } elseif (strpos($apiPath, '/eventos') === 0) {
        $subPath = substr($apiPath, 8) ?: '/';
        require __DIR__ . '/api/eventos.php';

    } elseif (strpos($apiPath, '/talleres') === 0) {
        $subPath = substr($apiPath, 9) ?: '/';
        require __DIR__ . '/api/talleres.php';

    } else {
        json_response(['ok' => false, 'mensaje' => 'Ruta no encontrada'], 404);
    }
    exit;
}

// ── Rutas de navegación — devuelve el HTML correspondiente ─
// Equivalente a los app.get('/', ...) en server.js
$htmlMap = [
    '/'           => 'public/index.html',
    '/inventario' => 'public/inventario.html',
    '/auxiliar'   => 'public/auxiliar.html',
    '/eventos'    => 'public/eventos.html',
    '/talleres'   => 'public/talleres.html',
];

if (isset($htmlMap[$uri])) {
    $filePath = __DIR__ . '/' . $htmlMap[$uri];
    if (file_exists($filePath)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($filePath);
        exit;
    }
}

// ── Fallback: servir archivos estáticos de public/ ─────────
// Cubre /styles.css, /app.js, /auxiliar.html, etc.
// Equivalente a express.static('public')
$publicFile = __DIR__ . '/public' . $uri;
if (is_file($publicFile)) {
    $ext = strtolower(pathinfo($publicFile, PATHINFO_EXTENSION));
    $mimeTypes = [
        'html'  => 'text/html; charset=utf-8',
        'css'   => 'text/css; charset=utf-8',
        'js'    => 'application/javascript; charset=utf-8',
        'json'  => 'application/json; charset=utf-8',
        'png'   => 'image/png',
        'jpg'   => 'image/jpeg',
        'jpeg'  => 'image/jpeg',
        'gif'   => 'image/gif',
        'svg'   => 'image/svg+xml',
        'ico'   => 'image/x-icon',
        'woff'  => 'font/woff',
        'woff2' => 'font/woff2',
        'webp'  => 'image/webp',
    ];
    $contentType = $mimeTypes[$ext] ?? 'application/octet-stream';
    header('Content-Type: ' . $contentType);
    readfile($publicFile);
    exit;
}

// ── 404 catch-all ──────────────────────────────────────────
json_response(['ok' => false, 'mensaje' => 'Ruta no encontrada'], 404);
