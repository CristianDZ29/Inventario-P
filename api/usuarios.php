<?php
/**
 * api/usuarios.php
 * Gestión de usuarios: CRUD, toggle activo, cambiar contraseña.
 * Equivalente a controllers/usuariosController.js + routes/usuarios.js
 *
 * Variables disponibles desde el router (index.php):
 *   $method  — Método HTTP
 *   $subPath — Ruta relativa ("/", "/me/password", "/:id", "/:id/toggle")
 */

// ─── PUT /api/usuarios/me/password — cambiar contraseña propia ──
// IMPORTANTE: Esta ruta debe evaluarse ANTES de "/:id" para evitar
// que "me" se interprete como un ID numérico.
if ($method === 'PUT' && $subPath === '/me/password') {
    require_auth();
    $body      = get_json_body();
    $actual    = $body['actual'] ?? '';
    $nueva     = $body['nueva'] ?? '';
    $usuarioId = $_SESSION['usuarioId'];

    if (!$actual || !$nueva) {
        json_response(['ok' => false, 'mensaje' => 'Debes enviar la contraseña actual y la nueva'], 400);
    }

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT contrasena_hash FROM usuarios WHERE id = ?');
        $stmt->execute([$usuarioId]);
        $user = $stmt->fetch();

        if (!$user) {
            json_response(['ok' => false, 'mensaje' => 'Usuario no encontrado'], 404);
        }

        if (!password_verify($actual, $user['contrasena_hash'])) {
            json_response(['ok' => false, 'mensaje' => 'La contraseña actual es incorrecta'], 401);
        }

        $nuevoHash = password_hash($nueva, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare('UPDATE usuarios SET contrasena_hash = ? WHERE id = ?');
        $stmt->execute([$nuevoHash, $usuarioId]);

        json_response(['ok' => true, 'mensaje' => 'Contraseña actualizada correctamente']);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al cambiar la contraseña'], 500);
    }
}

// ─── GET /api/usuarios — listar todos (admin) ─────────────
if ($method === 'GET' && $subPath === '/') {
    require_admin();
    try {
        $pdo  = getDB();
        $stmt = $pdo->query(
            'SELECT id, nombre, correo, rol, activo, creado_en
             FROM usuarios ORDER BY nombre ASC'
        );
        $filas = $stmt->fetchAll();

        foreach ($filas as &$f) {
            $f['id']     = (int)$f['id'];
            $f['activo'] = (int)$f['activo'];
        }
        unset($f);

        json_response(['ok' => true, 'data' => $filas]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al obtener usuarios'], 500);
    }
}

// ─── POST /api/usuarios — crear usuario (admin) ──────────
if ($method === 'POST' && $subPath === '/') {
    require_admin();
    $body = get_json_body();

    $nombre    = trim($body['nombre'] ?? '');
    $correo    = trim($body['correo'] ?? '');
    $contrasena = $body['contrasena'] ?? '';
    $rol       = $body['rol'] ?? '';

    if (!$nombre || !$correo || !$contrasena || !$rol) {
        json_response(['ok' => false, 'mensaje' => 'Todos los campos son obligatorios'], 400);
    }

    if ($rol !== 'administrador' && $rol !== 'auxiliar') {
        json_response(['ok' => false, 'mensaje' => 'Rol inválido'], 400);
    }

    try {
        $pdo = getDB();

        // Verificar correo duplicado
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE correo = ? LIMIT 1');
        $stmt->execute([$correo]);
        if ($stmt->fetch()) {
            json_response(['ok' => false, 'mensaje' => 'Ya existe un usuario con este correo'], 409);
        }

        $hash = password_hash($contrasena, PASSWORD_BCRYPT);

        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (nombre, correo, contrasena_hash, rol) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$nombre, $correo, $hash, $rol]);
        $newId = (int)$pdo->lastInsertId();

        json_response(['ok' => true, 'mensaje' => 'Usuario creado exitosamente', 'id' => $newId], 201);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error interno al crear usuario'], 500);
    }
}

// ── Extraer ID y sub-acción de la URL ─────────────────────
$userId = null;
$userAction = null;
if (preg_match('#^/(\d+)/toggle$#', $subPath, $m)) {
    $userId = (int)$m[1];
    $userAction = 'toggle';
} elseif (preg_match('#^/(\d+)$#', $subPath, $m)) {
    $userId = (int)$m[1];
    $userAction = 'id';
}

// ─── PUT /api/usuarios/:id — editar usuario (admin) ──────
if ($method === 'PUT' && $userAction === 'id' && $userId) {
    require_admin();
    $body = get_json_body();

    $nombre    = trim($body['nombre'] ?? '');
    $correo    = trim($body['correo'] ?? '');
    $rol       = $body['rol'] ?? '';
    $contrasena = $body['contrasena'] ?? '';

    if (!$nombre || !$correo || !$rol) {
        json_response(['ok' => false, 'mensaje' => 'Faltan campos obligatorios'], 400);
    }

    try {
        $pdo = getDB();

        // Verificar correo duplicado (excluyendo el usuario actual)
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE correo = ? AND id != ? LIMIT 1');
        $stmt->execute([$correo, $userId]);
        if ($stmt->fetch()) {
            json_response(['ok' => false, 'mensaje' => 'El correo ya está en uso por otro usuario'], 409);
        }

        if ($contrasena && trim($contrasena) !== '') {
            $hash = password_hash($contrasena, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'UPDATE usuarios SET nombre = ?, correo = ?, rol = ?, contrasena_hash = ? WHERE id = ?'
            );
            $stmt->execute([$nombre, $correo, $rol, $hash, $userId]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE usuarios SET nombre = ?, correo = ?, rol = ? WHERE id = ?'
            );
            $stmt->execute([$nombre, $correo, $rol, $userId]);
        }

        json_response(['ok' => true, 'mensaje' => 'Usuario actualizado correctamente']);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al actualizar usuario'], 500);
    }
}

// ─── PATCH /api/usuarios/:id/toggle — habilitar/deshabilitar ──
if ($method === 'PATCH' && $userAction === 'toggle' && $userId) {
    require_admin();
    $adminId = $_SESSION['usuarioId'];

    if ($userId === $adminId) {
        json_response(['ok' => false, 'mensaje' => 'No puedes deshabilitar tu propia cuenta'], 400);
    }

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare('SELECT activo FROM usuarios WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            json_response(['ok' => false, 'mensaje' => 'Usuario no encontrado'], 404);
        }

        $nuevoEstado = $user['activo'] ? 0 : 1;
        $stmt = $pdo->prepare('UPDATE usuarios SET activo = ? WHERE id = ?');
        $stmt->execute([$nuevoEstado, $userId]);

        json_response([
            'ok'      => true,
            'activo'  => $nuevoEstado,
            'mensaje' => $nuevoEstado ? 'Usuario habilitado correctamente' : 'Usuario deshabilitado correctamente',
        ]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error interno al cambiar estado'], 500);
    }
}

// ─── DELETE /api/usuarios/:id — eliminar usuario (admin) ──
if ($method === 'DELETE' && $userAction === 'id' && $userId) {
    require_admin();
    $adminId = $_SESSION['usuarioId'];

    if ($userId === $adminId) {
        json_response(['ok' => false, 'mensaje' => 'No puedes eliminar tu propia cuenta'], 400);
    }

    try {
        $pdo = getDB();

        // Verificar que el usuario existe
        $stmt = $pdo->prepare('SELECT rol FROM usuarios WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            json_response(['ok' => false, 'mensaje' => 'Usuario no encontrado'], 404);
        }

        // Proteger: no eliminar el último administrador
        if ($user['rol'] === 'administrador') {
            $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM usuarios WHERE rol = 'administrador'");
            $stmt->execute();
            $admins = $stmt->fetch();
            if ((int)$admins['total'] <= 1) {
                json_response(['ok' => false, 'mensaje' => 'No puedes eliminar al único administrador del sistema'], 400);
            }
        }

        $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id = ?');
        $stmt->execute([$userId]);

        json_response(['ok' => true, 'mensaje' => 'Usuario eliminado correctamente']);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error interno al eliminar usuario'], 500);
    }
}

// ─── 404 — ruta de usuarios no encontrada ─────────────────
json_response(['ok' => false, 'mensaje' => 'Ruta no encontrada'], 404);
