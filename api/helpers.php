<?php
/**
 * api/helpers.php
 * Funciones auxiliares compartidas por todos los módulos de la API.
 * Equivalente a los middlewares de Express (requireAuth, requireAdmin, etc.)
 */

/**
 * Envía una respuesta JSON y termina la ejecución.
 * Equivalente a res.status(code).json(data) en Express.
 */
function json_response($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Obtiene el body JSON de la petición.
 * Equivalente a req.body en Express (con express.json() middleware).
 */
function get_json_body() {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?: [];
}

/**
 * Verifica que exista una sesión activa.
 * Equivalente al middleware requireAuth en los routes de Node.js.
 */
function require_auth() {
    if (empty($_SESSION['usuarioId'])) {
        json_response(['ok' => false, 'mensaje' => 'Debes iniciar sesión para continuar'], 401);
    }
}

/**
 * Verifica que el usuario sea administrador.
 * Equivalente al middleware requireAdmin en los routes de Node.js.
 */
function require_admin() {
    require_auth();
    if ($_SESSION['usuarioRol'] !== 'administrador') {
        json_response(['ok' => false, 'mensaje' => 'No tienes permisos para esta acción'], 403);
    }
}

/**
 * Envía las cabeceras CORS.
 * Equivalente al middleware cors() en Express.
 */
function send_cors_headers() {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '*';
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
}
