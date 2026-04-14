<?php
/**
 * api/inventario.php
 * CRUD de productos/insumos.
 * Equivalente a controllers/inventarioController.js + routes/inventario.js
 *
 * Variables disponibles desde el router (index.php):
 *   $method  — Método HTTP
 *   $subPath — Ruta relativa ("/", "/:id")
 */

// ─── GET /api/inventario — listar todos ───────────────────
if ($method === 'GET' && $subPath === '/') {
    require_auth();
    try {
        $pdo  = getDB();
        $stmt = $pdo->query(
            'SELECT id, nombre, categoria, cantidad, unidad_medida, stock_minimo,
                    es_taller, es_evento, es_producto, ultima_actualizacion
             FROM productos_insumos
             ORDER BY nombre ASC'
        );
        $filas = $stmt->fetchAll();

        // Asegurar tipos numéricos en la respuesta JSON
        foreach ($filas as &$f) {
            $f['id']           = (int)$f['id'];
            $f['cantidad']     = (int)$f['cantidad'];
            $f['stock_minimo'] = (int)$f['stock_minimo'];
            $f['es_taller']    = (int)$f['es_taller'];
            $f['es_evento']    = (int)$f['es_evento'];
            $f['es_producto']  = (int)$f['es_producto'];
        }
        unset($f);

        json_response(['ok' => true, 'data' => $filas]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al obtener inventario'], 500);
    }
}

// ─── POST /api/inventario — crear producto (solo admin) ───
if ($method === 'POST' && $subPath === '/') {
    require_admin();
    $body = get_json_body();

    $nombre       = trim($body['nombre'] ?? '');
    $categoria    = $body['categoria'] ?? '';
    $cantidad     = $body['cantidad'] ?? null;
    $unidad_medida = $body['unidad_medida'] ?? '';
    $stock_minimo = $body['stock_minimo'] ?? null;
    $es_taller    = !empty($body['es_taller']) ? 1 : 0;
    $es_evento    = !empty($body['es_evento']) ? 1 : 0;
    $es_producto  = !empty($body['es_producto']) ? 1 : 0;

    // Validar campos obligatorios
    if (!$nombre || !$categoria || $cantidad === null || !$unidad_medida || $stock_minimo === null) {
        json_response([
            'ok'      => false,
            'mensaje' => 'Por favor completa todos los campos requeridos',
        ], 400);
    }

    try {
        $pdo = getDB();

        // Verificar nombre duplicado
        $stmt = $pdo->prepare('SELECT id FROM productos_insumos WHERE LOWER(nombre) = LOWER(?) LIMIT 1');
        $stmt->execute([$nombre]);
        if ($stmt->fetch()) {
            json_response([
                'ok'      => false,
                'code'    => 'NOMBRE_DUPLICADO',
                'mensaje' => 'Ya existe un producto con ese nombre',
            ], 409);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO productos_insumos
                (nombre, categoria, cantidad, unidad_medida, stock_minimo, es_taller, es_evento, es_producto, creado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $nombre, $categoria, (int)$cantidad, $unidad_medida, (int)$stock_minimo,
            $es_taller, $es_evento, $es_producto, $_SESSION['usuarioId']
        ]);
        $newId = (int)$pdo->lastInsertId();

        // Retornar el producto recién creado
        $stmt = $pdo->prepare('SELECT * FROM productos_insumos WHERE id = ?');
        $stmt->execute([$newId]);
        $nuevo = $stmt->fetch();

        json_response(['ok' => true, 'data' => $nuevo], 201);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al registrar producto'], 500);
    }
}

// ── Extraer ID de la URL (para PUT y DELETE) ──────────────
$id = null;
if (preg_match('#^/(\d+)$#', $subPath, $matches)) {
    $id = (int)$matches[1];
}

// ─── PUT /api/inventario/:id — actualizar ─────────────────
if ($method === 'PUT' && $id) {
    require_auth();
    $body = get_json_body();

    $nombre       = trim($body['nombre'] ?? '');
    $categoria    = $body['categoria'] ?? '';
    $cantidad     = $body['cantidad'] ?? null;
    $unidad_medida = $body['unidad_medida'] ?? '';
    $stock_minimo = $body['stock_minimo'] ?? null;
    $es_taller    = !empty($body['es_taller']) ? 1 : 0;
    $es_evento    = !empty($body['es_evento']) ? 1 : 0;
    $es_producto  = !empty($body['es_producto']) ? 1 : 0;
    $esAuxiliar   = $_SESSION['usuarioRol'] === 'auxiliar';

    if ($esAuxiliar) {
        if ($cantidad === null) {
            json_response(['ok' => false, 'mensaje' => 'Por favor ingresa la cantidad'], 400);
        }
    } else {
        if (!$nombre || !$categoria || $cantidad === null || !$unidad_medida || $stock_minimo === null) {
            json_response([
                'ok'      => false,
                'mensaje' => 'Por favor completa todos los campos requeridos',
            ], 400);
        }
    }

    try {
        $pdo = getDB();

        // Verificar que el producto exista
        $stmt = $pdo->prepare('SELECT id FROM productos_insumos WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            json_response(['ok' => false, 'mensaje' => 'Producto no encontrado'], 404);
        }

        if ($esAuxiliar) {
            // Auxiliar solo puede actualizar la cantidad
            $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = ? WHERE id = ?');
            $stmt->execute([(int)$cantidad, $id]);
        } else {
            // Verificar nombre duplicado excluyendo el producto actual
            $stmt = $pdo->prepare('SELECT id FROM productos_insumos WHERE LOWER(nombre) = LOWER(?) AND id <> ? LIMIT 1');
            $stmt->execute([$nombre, $id]);
            if ($stmt->fetch()) {
                json_response([
                    'ok'      => false,
                    'code'    => 'NOMBRE_DUPLICADO',
                    'mensaje' => 'Ya existe un producto con ese nombre',
                ], 409);
            }

            $stmt = $pdo->prepare(
                'UPDATE productos_insumos
                 SET nombre=?, categoria=?, cantidad=?, unidad_medida=?, stock_minimo=?,
                     es_taller=?, es_evento=?, es_producto=?
                 WHERE id=?'
            );
            $stmt->execute([
                $nombre, $categoria, (int)$cantidad, $unidad_medida, (int)$stock_minimo,
                $es_taller, $es_evento, $es_producto, $id
            ]);
        }

        $stmt = $pdo->prepare('SELECT * FROM productos_insumos WHERE id = ?');
        $stmt->execute([$id]);
        $actualizado = $stmt->fetch();

        json_response(['ok' => true, 'data' => $actualizado]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al actualizar producto'], 500);
    }
}

// ─── DELETE /api/inventario/:id — eliminar ────────────────
if ($method === 'DELETE' && $id) {
    require_admin();
    try {
        $pdo = getDB();

        $stmt = $pdo->prepare('SELECT id FROM productos_insumos WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            json_response(['ok' => false, 'mensaje' => 'Producto no encontrado'], 404);
        }

        $stmt = $pdo->prepare('DELETE FROM productos_insumos WHERE id = ?');
        $stmt->execute([$id]);

        json_response(['ok' => true, 'mensaje' => 'Producto eliminado correctamente']);
    } catch (PDOException $e) {
        // Error 1451 = foreign key constraint (producto en uso)
        if (strpos($e->getMessage(), '1451') !== false) {
            json_response([
                'ok'      => false,
                'mensaje' => 'No se puede eliminar: el producto está en uso en uno o más eventos activos',
            ], 409);
        }
        json_response(['ok' => false, 'mensaje' => 'Error al eliminar producto'], 500);
    }
}

// ─── 404 — ruta de inventario no encontrada ───────────────
json_response(['ok' => false, 'mensaje' => 'Ruta no encontrada'], 404);
