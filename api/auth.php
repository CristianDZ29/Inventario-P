<?php
/**
 * api/auth.php
 * Handlers de autenticación: login, logout, me.
 * Equivalente a controllers/authController.js + routes/auth.js
 *
 * Variables disponibles desde el router (index.php):
 *   $method  — Método HTTP (GET, POST, etc.)
 *   $subPath — Ruta relativa al módulo (/login, /logout, /me)
 */

// ─── POST /api/auth/login ─────────────────────────────────
if ($method === 'POST' && $subPath === '/login') {
    $body = get_json_body();
    $correo     = trim($body['correo'] ?? '');
    $contrasena = $body['contrasena'] ?? '';

    // Validación de campos vacíos
    if (!$correo || !$contrasena) {
        json_response([
            'ok'      => false,
            'code'    => 'EMPTY_FIELDS',
            'mensaje' => 'Por favor ingresa tu correo y contraseña',
        ], 400);
    }

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id, nombre, correo, contrasena_hash, rol, activo
             FROM usuarios WHERE correo = ? LIMIT 1'
        );
        $stmt->execute([strtolower($correo)]);
        $usuario = $stmt->fetch();

        if (!$usuario) {
            json_response([
                'ok'      => false,
                'code'    => 'EMAIL_NOT_FOUND',
                'mensaje' => 'No encontramos una cuenta con ese correo',
            ], 401);
        }

        if (!$usuario['activo']) {
            json_response([
                'ok'      => false,
                'code'    => 'USER_DISABLED',
                'mensaje' => 'Esta cuenta ha sido deshabilitada. Contacta al administrador.',
            ], 403);
        }

        // Comparar contraseña con el hash almacenado
        // password_verify() de PHP es 100% compatible con bcrypt de Node.js
        if (!password_verify($contrasena, $usuario['contrasena_hash'])) {
            json_response([
                'ok'      => false,
                'code'    => 'WRONG_PASSWORD',
                'mensaje' => 'Usuario o contraseña incorrectos',
            ], 401);
        }

        // Crear sesión (equivalente a req.session.usuarioId = ...)
        $_SESSION['usuarioId']     = (int)$usuario['id'];
        $_SESSION['usuarioRol']    = $usuario['rol'];
        $_SESSION['usuarioNombre'] = $usuario['nombre'];

        json_response([
            'ok'      => true,
            'usuario' => [
                'id'     => (int)$usuario['id'],
                'nombre' => $usuario['nombre'],
                'correo' => $usuario['correo'],
                'rol'    => $usuario['rol'],
            ],
        ]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error interno del servidor'], 500);
    }
}

// ─── POST /api/auth/logout ────────────────────────────────
if ($method === 'POST' && $subPath === '/logout') {
    // Destruir sesión (equivalente a req.session.destroy())
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();

    json_response(['ok' => true, 'mensaje' => 'Sesión cerrada correctamente']);
}

// ─── GET /api/auth/me ─────────────────────────────────────
if ($method === 'GET' && $subPath === '/me') {
    if (empty($_SESSION['usuarioId'])) {
        json_response(['ok' => false, 'mensaje' => 'No hay sesión activa'], 401);
    }
    json_response([
        'ok'      => true,
        'usuario' => [
            'id'     => $_SESSION['usuarioId'],
            'nombre' => $_SESSION['usuarioNombre'],
            'rol'    => $_SESSION['usuarioRol'],
        ],
    ]);
}

// ─── 404 — ruta de auth no encontrada ─────────────────────
json_response(['ok' => false, 'mensaje' => 'Ruta no encontrada'], 404);
