<?php
/**
 * api/talleres.php
 * Gestión de talleres: CRUD, checklist de items, terminar con retornos.
 * Equivalente a controllers/talleresController.js + routes/talleres.js
 *
 * Variables disponibles desde el router (index.php):
 *   $method  — Método HTTP
 *   $subPath — Ruta relativa ("/activos", "/historial", "/", "/:id/info", etc.)
 */

// ─── GET /api/talleres/activos ────────────────────────────
if ($method === 'GET' && $subPath === '/activos') {
    require_auth();
    try {
        $pdo = getDB();
        $stmt = $pdo->query(
            "SELECT id, tipo_taller, descripcion, num_asistentes, lugar,
                    DATE_FORMAT(fecha,'%Y-%m-%d') AS fecha, responsable, notas, creado_en
             FROM talleres WHERE estado = 'activo' ORDER BY fecha ASC"
        );
        $talleres = $stmt->fetchAll();

        // Cargar checklist de cada taller
        foreach ($talleres as &$t) {
            $t['id']              = (int)$t['id'];
            $t['num_asistentes']  = (int)$t['num_asistentes'];
            $stmtItems = $pdo->prepare(
                "SELECT ti.id, ti.cantidad,
                        p.id AS producto_id, p.nombre AS producto_nombre,
                        p.categoria, p.unidad_medida
                 FROM talleres_items ti
                 JOIN productos_insumos p ON ti.producto_id = p.id
                 WHERE ti.taller_id = ? ORDER BY p.nombre ASC"
            );
            $stmtItems->execute([$t['id']]);
            $items = $stmtItems->fetchAll();

            foreach ($items as &$item) {
                $item['id']          = (int)$item['id'];
                $item['cantidad']    = (int)$item['cantidad'];
                $item['producto_id'] = (int)$item['producto_id'];
            }
            unset($item);

            $t['checklist'] = $items;
        }
        unset($t);

        json_response(['ok' => true, 'data' => $talleres]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al obtener talleres'], 500);
    }
}

// ─── GET /api/talleres/historial ──────────────────────────
if ($method === 'GET' && $subPath === '/historial') {
    require_auth();
    try {
        $pdo = getDB();
        $stmt = $pdo->query(
            "SELECT id, tipo_taller, DATE_FORMAT(fecha,'%Y-%m-%d') AS fecha,
                    responsable, num_asistentes, lugar,
                    DATE_FORMAT(terminado_en,'%d/%m/%Y %H:%i') AS terminado_en
             FROM talleres WHERE estado = 'terminado' ORDER BY terminado_en DESC"
        );
        $talleres = $stmt->fetchAll();

        foreach ($talleres as &$t) {
            $t['id']             = (int)$t['id'];
            $t['num_asistentes'] = (int)$t['num_asistentes'];
        }
        unset($t);

        json_response(['ok' => true, 'data' => $talleres]);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al obtener historial'], 500);
    }
}

// ─── POST /api/talleres — crear taller + checklist (transacción) ──
if ($method === 'POST' && $subPath === '/') {
    require_admin();
    $body = get_json_body();

    $tipo_taller    = trim($body['tipo_taller'] ?? '');
    $descripcion    = $body['descripcion'] ?? '';
    $num_asistentes = $body['num_asistentes'] ?? 0;
    $lugar          = trim($body['lugar'] ?? '');
    $fecha          = $body['fecha'] ?? '';
    $responsable    = trim($body['responsable'] ?? '');
    $notas          = $body['notas'] ?? null;
    $items          = $body['items'] ?? [];

    if (!$tipo_taller || !$num_asistentes || !$lugar || !$fecha || !$responsable) {
        json_response(['ok' => false, 'mensaje' => 'Tipo, asistentes, lugar, fecha y responsable son obligatorios'], 400);
    }
    if (!is_array($items) || count($items) === 0) {
        json_response(['ok' => false, 'mensaje' => 'El checklist no puede estar vacío'], 400);
    }

    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO talleres (tipo_taller, descripcion, num_asistentes, lugar, fecha, responsable, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $tipo_taller,
            $descripcion ?: '',
            (int)round((float)$num_asistentes),
            $lugar,
            $fecha,
            $responsable,
            $notas ?: null,
        ]);
        $tallerId = (int)$pdo->lastInsertId();

        foreach ($items as $item) {
            $qty        = (int)round((float)($item['cantidad'] ?? 0));
            $productoId = $item['producto_id'] ?? null;
            if (!$productoId || $qty <= 0) continue;

            $stmt = $pdo->prepare('SELECT id, nombre, cantidad FROM productos_insumos WHERE id = ? FOR UPDATE');
            $stmt->execute([$productoId]);
            $stock = $stmt->fetch();
            if (!$stock) continue;

            if ((int)$stock['cantidad'] < $qty) {
                $pdo->rollBack();
                json_response([
                    'ok'      => false,
                    'mensaje' => "Stock insuficiente para \"{$stock['nombre']}\" (disponible: {$stock['cantidad']})"
                ], 400);
            }

            $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = cantidad - ? WHERE id = ?');
            $stmt->execute([$qty, $productoId]);

            $stmt = $pdo->prepare('INSERT INTO talleres_items (taller_id, producto_id, cantidad) VALUES (?, ?, ?)');
            $stmt->execute([$tallerId, $productoId, $qty]);
        }

        $pdo->commit();
        json_response(['ok' => true, 'id' => $tallerId, 'mensaje' => 'Taller creado exitosamente'], 201);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'mensaje' => 'Error al crear el taller'], 500);
    }
}

// ─── PUT /api/talleres/:id/info — editar datos del taller (admin) ──
if ($method === 'PUT' && preg_match('#^/(\d+)/info$#', $subPath, $m)) {
    require_admin();
    $id   = (int)$m[1];
    $body = get_json_body();

    $tipo_taller    = trim($body['tipo_taller'] ?? '');
    $descripcion    = $body['descripcion'] ?? '';
    $num_asistentes = $body['num_asistentes'] ?? 0;
    $lugar          = trim($body['lugar'] ?? '');
    $fecha          = $body['fecha'] ?? '';
    $responsable    = trim($body['responsable'] ?? '');
    $notas          = $body['notas'] ?? null;

    if (!$tipo_taller || !$num_asistentes || !$lugar || !$fecha || !$responsable) {
        json_response(['ok' => false, 'mensaje' => 'Todos los campos obligatorios son requeridos'], 400);
    }

    try {
        $pdo  = getDB();
        $stmt = $pdo->prepare("SELECT id FROM talleres WHERE id = ? AND estado = 'activo'");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            json_response(['ok' => false, 'mensaje' => 'Taller no encontrado'], 404);
        }

        $stmt = $pdo->prepare(
            'UPDATE talleres SET tipo_taller=?, descripcion=?, num_asistentes=?, lugar=?, fecha=?, responsable=?, notas=? WHERE id=?'
        );
        $stmt->execute([
            $tipo_taller,
            $descripcion ?: '',
            (int)round((float)$num_asistentes),
            $lugar,
            $fecha,
            $responsable,
            $notas ?: null,
            $id
        ]);

        json_response(['ok' => true, 'mensaje' => 'Taller actualizado correctamente']);
    } catch (Exception $e) {
        json_response(['ok' => false, 'mensaje' => 'Error al actualizar taller'], 500);
    }
}

// ─── POST /api/talleres/:id/items — agregar item al checklist ──
if ($method === 'POST' && preg_match('#^/(\d+)/items$#', $subPath, $m)) {
    require_auth();
    $id   = (int)$m[1];
    $body = get_json_body();

    $productoId = $body['producto_id'] ?? null;
    $cantidad   = $body['cantidad'] ?? 0;

    if (!$productoId || !$cantidad || (int)$cantidad <= 0) {
        json_response(['ok' => false, 'mensaje' => 'Producto y cantidad son obligatorios'], 400);
    }

    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM talleres WHERE id = ? AND estado = 'activo'");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'mensaje' => 'Taller no encontrado o ya terminado'], 404);
        }

        // Verificar que no esté duplicado
        $stmt = $pdo->prepare('SELECT id FROM talleres_items WHERE taller_id = ? AND producto_id = ?');
        $stmt->execute([$id, $productoId]);
        if ($stmt->fetch()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'mensaje' => 'Este producto ya está en el checklist'], 409);
        }

        $qty  = (int)round((float)$cantidad);
        $stmt = $pdo->prepare('SELECT nombre, cantidad FROM productos_insumos WHERE id = ? FOR UPDATE');
        $stmt->execute([$productoId]);
        $stock = $stmt->fetch();

        if (!$stock) {
            $pdo->rollBack();
            json_response(['ok' => false, 'mensaje' => 'Producto no encontrado'], 404);
        }
        if ((int)$stock['cantidad'] < $qty) {
            $pdo->rollBack();
            json_response([
                'ok'      => false,
                'mensaje' => "Stock insuficiente para \"{$stock['nombre']}\" (disponible: {$stock['cantidad']})"
            ], 400);
        }

        $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = cantidad - ? WHERE id = ?');
        $stmt->execute([$qty, $productoId]);

        $stmt = $pdo->prepare('INSERT INTO talleres_items (taller_id, producto_id, cantidad) VALUES (?, ?, ?)');
        $stmt->execute([$id, $productoId, $qty]);
        $newItemId = (int)$pdo->lastInsertId();

        $pdo->commit();
        json_response(['ok' => true, 'id' => $newItemId, 'mensaje' => 'Producto agregado al checklist'], 201);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'mensaje' => 'Error al agregar producto'], 500);
    }
}

// ─── PUT /api/talleres/:id/items/:itemId — editar cantidad ──
if ($method === 'PUT' && preg_match('#^/(\d+)/items/(\d+)$#', $subPath, $m)) {
    require_auth();
    $id     = (int)$m[1];
    $itemId = (int)$m[2];
    $body   = get_json_body();

    $cantidad = $body['cantidad'] ?? 0;
    if (!$cantidad || (int)$cantidad <= 0) {
        json_response(['ok' => false, 'mensaje' => 'La cantidad debe ser mayor a 0'], 400);
    }

    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT cantidad, producto_id FROM talleres_items WHERE id = ? AND taller_id = ?');
        $stmt->execute([$itemId, $id]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            json_response(['ok' => false, 'mensaje' => 'Item no encontrado'], 404);
        }

        $oldQty = (int)round((float)$row['cantidad']);
        $newQty = (int)round((float)$cantidad);
        $diff   = $newQty - $oldQty;

        if ($diff > 0) {
            $stmt = $pdo->prepare('SELECT cantidad FROM productos_insumos WHERE id = ? FOR UPDATE');
            $stmt->execute([$row['producto_id']]);
            $stock = $stmt->fetch();

            if ((int)$stock['cantidad'] < $diff) {
                $pdo->rollBack();
                json_response(['ok' => false, 'mensaje' => 'Stock insuficiente para aumentar la cantidad'], 400);
            }
            $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = cantidad - ? WHERE id = ?');
            $stmt->execute([$diff, $row['producto_id']]);
        } elseif ($diff < 0) {
            $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = cantidad + ? WHERE id = ?');
            $stmt->execute([abs($diff), $row['producto_id']]);
        }

        $stmt = $pdo->prepare('UPDATE talleres_items SET cantidad = ? WHERE id = ?');
        $stmt->execute([$newQty, $itemId]);

        $pdo->commit();
        json_response(['ok' => true, 'mensaje' => 'Cantidad actualizada']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'mensaje' => 'Error al actualizar cantidad'], 500);
    }
}

// ─── DELETE /api/talleres/:id/items/:itemId — eliminar item (restaura stock) ──
if ($method === 'DELETE' && preg_match('#^/(\d+)/items/(\d+)$#', $subPath, $m)) {
    require_auth();
    $id     = (int)$m[1];
    $itemId = (int)$m[2];

    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT cantidad, producto_id FROM talleres_items WHERE id = ? AND taller_id = ?');
        $stmt->execute([$itemId, $id]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            json_response(['ok' => false, 'mensaje' => 'Item no encontrado'], 404);
        }

        // Restaurar stock
        $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = cantidad + ? WHERE id = ?');
        $stmt->execute([$row['cantidad'], $row['producto_id']]);

        $stmt = $pdo->prepare('DELETE FROM talleres_items WHERE id = ?');
        $stmt->execute([$itemId]);

        $pdo->commit();
        json_response(['ok' => true, 'mensaje' => 'Producto eliminado del checklist']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'mensaje' => 'Error al eliminar del checklist'], 500);
    }
}

// ─── POST /api/talleres/:id/terminar — terminar taller (admin) ──
if ($method === 'POST' && preg_match('#^/(\d+)/terminar$#', $subPath, $m)) {
    require_admin();
    $id   = (int)$m[1];
    $body = get_json_body();

    $retornos = $body['retornos'] ?? null;
    if (!is_array($retornos)) {
        json_response(['ok' => false, 'mensaje' => 'Formato inválido'], 400);
    }

    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("SELECT id FROM talleres WHERE id = ? AND estado = 'activo'");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'mensaje' => 'Taller no encontrado o ya terminado'], 404);
        }

        // Procesar retornos de stock
        foreach ($retornos as $ret) {
            $qty       = (int)round((float)($ret['cantidad_retorno'] ?? 0));
            $itemIdRet = $ret['item_id'] ?? null;
            if (!$itemIdRet || $qty <= 0) continue;

            $stmt = $pdo->prepare('SELECT cantidad, producto_id FROM talleres_items WHERE id = ? AND taller_id = ?');
            $stmt->execute([$itemIdRet, $id]);
            $item = $stmt->fetch();
            if (!$item) continue;

            $devolver = min($qty, (int)round((float)$item['cantidad']));
            if ($devolver > 0) {
                $stmt = $pdo->prepare('UPDATE productos_insumos SET cantidad = cantidad + ? WHERE id = ?');
                $stmt->execute([$devolver, $item['producto_id']]);
            }
        }

        $stmt = $pdo->prepare("UPDATE talleres SET estado = 'terminado', terminado_en = NOW() WHERE id = ?");
        $stmt->execute([$id]);

        $pdo->commit();
        json_response(['ok' => true, 'mensaje' => 'Taller terminado correctamente']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'mensaje' => 'Error al terminar el taller'], 500);
    }
}

// ─── 404 — ruta de talleres no encontrada ─────────────────
json_response(['ok' => false, 'mensaje' => 'Ruta no encontrada'], 404);
