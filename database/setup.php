<?php
/**
 * database/setup.php
 * Script de configuración inicial de la base de datos.
 *
 * Ejecutar UNA VEZ desde el navegador: tudominio.com/database/setup.php
 * Crea todas las tablas, corre migraciones y opcionalmente siembra datos iniciales.
 *
 * ⚠️ ELIMINAR o renombrar este archivo después de ejecutarlo en producción.
 */

// Incluir configuración de base de datos
require_once __DIR__ . '/../api/config.php';

$results = [];
$errors  = [];

// Verificar si se confirmó la ejecución
$action = $_GET['action'] ?? '';

if ($action === 'run' || $action === 'seed') {
    try {
        $pdo = getDB();
        $results[] = '✅ Conexión a MySQL establecida correctamente.';

        // ────────────────────────────────────────────────────────
        // PASO 1: Crear tablas base
        // ────────────────────────────────────────────────────────

        // Tabla: usuarios
        $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
            id            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
            nombre        VARCHAR(120)      NOT NULL,
            correo        VARCHAR(255)      NOT NULL,
            contrasena_hash VARCHAR(255)    NOT NULL,
            rol           ENUM('administrador','auxiliar') NOT NULL DEFAULT 'auxiliar',
            activo        TINYINT(1)        NOT NULL DEFAULT 1,
            creado_en     TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_usuarios_correo (correo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = '✅ Tabla "usuarios" verificada/creada.';

        // Tabla: productos_insumos
        $pdo->exec("CREATE TABLE IF NOT EXISTS productos_insumos (
            id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
            nombre              VARCHAR(255)  NOT NULL,
            categoria           VARCHAR(100)  NOT NULL,
            cantidad            INT NOT NULL DEFAULT 0,
            unidad_medida       VARCHAR(50)   NOT NULL,
            precio              DECIMAL(12,2) NOT NULL DEFAULT 0,
            stock_minimo        INT NOT NULL DEFAULT 0,
            ultima_actualizacion TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                              ON UPDATE CURRENT_TIMESTAMP,
            creado_por          INT UNSIGNED  NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_productos_nombre (nombre),
            CONSTRAINT fk_productos_usuario
                FOREIGN KEY (creado_por) REFERENCES usuarios (id)
                ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = '✅ Tabla "productos_insumos" verificada/creada.';

        // Tabla: eventos
        $pdo->exec("CREATE TABLE IF NOT EXISTS eventos (
            id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
            nombre        VARCHAR(255)  NOT NULL,
            fecha         DATE          NOT NULL,
            responsable   VARCHAR(120)  NOT NULL,
            estado        ENUM('activo','terminado') NOT NULL DEFAULT 'activo',
            creado_en     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            terminado_en  TIMESTAMP     NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = '✅ Tabla "eventos" verificada/creada.';

        // Tabla: eventos_items
        $pdo->exec("CREATE TABLE IF NOT EXISTS eventos_items (
            id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
            evento_id     INT UNSIGNED    NOT NULL,
            producto_id   INT UNSIGNED    NOT NULL,
            cantidad      INT UNSIGNED    NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_evento_producto (evento_id, producto_id),
            CONSTRAINT fk_ei_evento
                FOREIGN KEY (evento_id) REFERENCES eventos (id)
                ON DELETE CASCADE,
            CONSTRAINT fk_ei_producto
                FOREIGN KEY (producto_id) REFERENCES productos_insumos (id)
                ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = '✅ Tabla "eventos_items" verificada/creada.';

        // Tabla: talleres
        $pdo->exec("CREATE TABLE IF NOT EXISTS talleres (
            id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tipo_taller    VARCHAR(100) NOT NULL,
            descripcion    TEXT NOT NULL,
            num_asistentes INT UNSIGNED NOT NULL,
            lugar          VARCHAR(255) NOT NULL,
            fecha          DATE NOT NULL,
            responsable    VARCHAR(120) NOT NULL,
            notas          TEXT NULL,
            estado         ENUM('activo','terminado') NOT NULL DEFAULT 'activo',
            creado_en      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            terminado_en   TIMESTAMP NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = '✅ Tabla "talleres" verificada/creada.';

        // Tabla: talleres_items
        $pdo->exec("CREATE TABLE IF NOT EXISTS talleres_items (
            id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            taller_id   INT UNSIGNED NOT NULL,
            producto_id INT UNSIGNED NOT NULL,
            cantidad    INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_taller_producto (taller_id, producto_id),
            CONSTRAINT fk_ti_taller   FOREIGN KEY (taller_id)   REFERENCES talleres (id)          ON DELETE CASCADE,
            CONSTRAINT fk_ti_producto FOREIGN KEY (producto_id) REFERENCES productos_insumos (id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $results[] = '✅ Tabla "talleres_items" verificada/creada.';

        // ────────────────────────────────────────────────────────
        // PASO 2: Migraciones (equivalente a initDatabase() en db.js)
        // ────────────────────────────────────────────────────────

        // Migración: columna "activo" en usuarios
        try {
            $pdo->exec("ALTER TABLE usuarios ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1");
            $results[] = '✅ Migración: columna "activo" añadida a usuarios.';
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), '1060') !== false) {
                $results[] = '⏭️ Columna "activo" ya existe en usuarios.';
            } else {
                $errors[] = '⚠️ usuarios.activo: ' . $e->getMessage();
            }
        }

        // Migración: categorías en productos_insumos
        foreach (['es_taller', 'es_evento', 'es_producto'] as $col) {
            try {
                $pdo->exec("ALTER TABLE productos_insumos ADD COLUMN $col TINYINT(1) NOT NULL DEFAULT 0");
                $results[] = "✅ Migración: columna \"$col\" añadida a productos_insumos.";
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), '1060') !== false) {
                    $results[] = "⏭️ Columna \"$col\" ya existe en productos_insumos.";
                } else {
                    $errors[] = "⚠️ productos_insumos.$col: " . $e->getMessage();
                }
            }
        }

        // Migración: ajuste de tipo de dato en eventos_items
        try {
            $pdo->exec("ALTER TABLE eventos_items MODIFY COLUMN cantidad INT UNSIGNED NOT NULL DEFAULT 0");
            $results[] = '✅ Migración: eventos_items.cantidad ajustada a INT UNSIGNED.';
        } catch (PDOException $e) {
            $errors[] = '⚠️ Ajuste eventos_items: ' . $e->getMessage();
        }

        // Migración: ajuste de tipo de dato en productos_insumos (DECIMAL a INT)
        try {
            $pdo->exec("ALTER TABLE productos_insumos MODIFY COLUMN cantidad INT NOT NULL DEFAULT 0");
            $pdo->exec("ALTER TABLE productos_insumos MODIFY COLUMN stock_minimo INT NOT NULL DEFAULT 0");
            $results[] = '✅ Migración: productos_insumos cantidad/stock ajustados a INT.';
        } catch (PDOException $e) {
            $errors[] = '⚠️ Ajuste productos_insumos: ' . $e->getMessage();
        }

        $results[] = '';
        $results[] = '🚀 Base de datos sincronizada correctamente.';

        // ────────────────────────────────────────────────────────
        // PASO 3: Seed de datos iniciales (solo si se pidió)
        // ────────────────────────────────────────────────────────
        if ($action === 'seed') {
            $results[] = '';
            $results[] = '── Sembrando datos iniciales ──';

            // Verificar si ya hay usuarios
            $stmt = $pdo->query('SELECT COUNT(*) AS total FROM usuarios');
            $count = $stmt->fetch();

            if ((int)$count['total'] > 0) {
                $results[] = '⏭️ Ya existen usuarios en la base de datos. No se insertaron datos de seed.';
            } else {
                // Generar hashes bcrypt con PHP (100% compatible con los de Node.js)
                $adminHash = password_hash('admin123', PASSWORD_BCRYPT);
                $auxHash   = password_hash('aux123', PASSWORD_BCRYPT);

                $stmt = $pdo->prepare(
                    "INSERT INTO usuarios (nombre, correo, contrasena_hash, rol) VALUES
                     ('Administrador KSC', 'admin@ksc.com', ?, 'administrador'),
                     ('Auxiliar KSC', 'auxiliar@ksc.com', ?, 'auxiliar')"
                );
                $stmt->execute([$adminHash, $auxHash]);
                $results[] = '✅ Usuarios de prueba creados:';
                $results[] = '   📧 admin@ksc.com / admin123 (administrador)';
                $results[] = '   📧 auxiliar@ksc.com / aux123 (auxiliar)';

                // Productos de ejemplo
                $stmt = $pdo->prepare(
                    "INSERT INTO productos_insumos (nombre, categoria, cantidad, unidad_medida, precio, stock_minimo, creado_por) VALUES
                     ('Café Geisha 250g',   'Café',    45, 'Unidades', 35000, 10, 1),
                     ('Café Etiopía 500g',  'Café',     8, 'Unidades', 52000, 10, 1),
                     ('Filtros V60',        'Insumos',  0, 'Paquetes',  8000,  5, 1),
                     ('Leche entera 1L',    'Insumos', 30, 'Litros',    4500,  8, 1)"
                );
                $stmt->execute();
                $results[] = '✅ Productos de ejemplo insertados (4 productos).';
            }
        }

    } catch (PDOException $e) {
        $errors[] = '❌ Error de conexión: ' . $e->getMessage();
        $errors[] = '   Verifica las credenciales en api/config.php';
    } catch (Exception $e) {
        $errors[] = '❌ Error inesperado: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup — Popularia</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #0f1117;
            color: #e4e4e7;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
        }
        .card {
            background: #1a1b23;
            border: 1px solid #2a2b35;
            border-radius: 16px;
            padding: 2rem;
            max-width: 650px;
            width: 100%;
        }
        h1 { font-size: 1.5rem; margin-bottom: 0.5rem; color: #c4b5a0; }
        .subtitle { color: #71717a; margin-bottom: 1.5rem; font-size: 0.9rem; }
        .btn {
            display: inline-block;
            padding: 0.7rem 1.5rem;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
            transition: opacity 0.2s;
        }
        .btn:hover { opacity: 0.85; }
        .btn-primary { background: #c4b5a0; color: #0f1117; }
        .btn-secondary { background: #2a2b35; color: #e4e4e7; border: 1px solid #3a3b45; }
        .btn-danger { background: #dc2626; color: white; }
        .results {
            background: #111218;
            border: 1px solid #2a2b35;
            border-radius: 8px;
            padding: 1rem;
            margin-top: 1.5rem;
            font-family: 'Cascadia Code', 'Fira Code', monospace;
            font-size: 0.85rem;
            line-height: 1.6;
            white-space: pre-wrap;
        }
        .error { color: #f87171; }
        .success { color: #4ade80; }
        .warning {
            background: #1c1a15;
            border: 1px solid #854d0e;
            color: #fbbf24;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            margin-top: 1rem;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>🔧 Setup — Popularia</h1>
        <p class="subtitle">Configuración inicial de la base de datos PHP.</p>

        <?php if (!$action): ?>
            <p style="margin-bottom: 1rem; font-size: 0.9rem;">
                Este script creará todas las tablas necesarias y ejecutará las migraciones.
            </p>
            <a href="?action=run" class="btn btn-primary">▶ Crear tablas y migrar</a>
            <a href="?action=seed" class="btn btn-secondary">▶ Crear tablas + datos de prueba</a>
            <div class="warning">
                ⚠️ Antes de ejecutar, verifica las credenciales de la base de datos en <code>api/config.php</code>
            </div>

        <?php else: ?>
            <div class="results">
<?php
    foreach ($results as $line) {
        $class = '';
        if (strpos($line, '✅') !== false || strpos($line, '🚀') !== false) $class = 'success';
        echo "<span class=\"$class\">" . htmlspecialchars($line) . "</span>\n";
    }
    foreach ($errors as $line) {
        echo "<span class=\"error\">" . htmlspecialchars($line) . "</span>\n";
    }
?>
            </div>

            <div style="margin-top: 1.5rem;">
                <a href="?" class="btn btn-secondary">← Volver</a>
                <a href="/" class="btn btn-primary">Ir al Login →</a>
            </div>

            <?php if (empty($errors)): ?>
            <div class="warning">
                ⚠️ <strong>Importante:</strong> Elimina o renombra este archivo (<code>database/setup.php</code>) 
                después de la configuración para evitar accesos no autorizados.
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
