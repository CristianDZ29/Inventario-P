<?php
/**
 * api/config.php
 * Configuración de base de datos y sesión.
 * Equivalente a models/db.js + .env de la versión Node.js.
 *
 * ⚠️ ACTUALIZA ESTOS VALORES CON LOS DE TU HOSTING HOSTINGER
 */

// ── Configuración de Base de Datos ─────────────────────────
define('DB_HOST', 'localhost');           // Host de MySQL en Hostinger
define('DB_PORT', 3306);                 // Puerto de MySQL
define('DB_USER', 'Cristian');           // ← Cambia al usuario de tu hosting
define('DB_PASS', '12345');              // ← Cambia a la contraseña de tu hosting
define('DB_NAME', 'popularia');      // ← Cambia al nombre de tu BD en hosting

// ── Configuración de Sesión ────────────────────────────────
define('SESSION_SECRET', 'popularia_super_secret_2024_ksc');

/**
 * Obtiene la conexión PDO a MySQL (singleton).
 * Equivalente al pool de mysql2/promise en Node.js.
 */
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST
             . ';port=' . DB_PORT
             . ';dbname=' . DB_NAME
             . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

/**
 * Inicializa la sesión PHP.
 * Equivalente a express-session en Node.js.
 */
function initSession() {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_secure', 0);  // Cambiar a 1 si usas HTTPS
        ini_set('session.gc_maxlifetime', 8 * 60 * 60); // 8 horas
        session_set_cookie_params([
            'lifetime' => 8 * 60 * 60, // 8 horas — igual que en Express
            'path'     => '/',
            'httponly'  => true,
            'secure'   => false,       // Cambiar a true con HTTPS
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
