<?php
/**
 * Configuración del Sistema IPS CRM
 * Archivo de configuración principal
 */

// Configuración de sesión única para este proyecto
session_name('supre_SID');
session_start();

// Configuración de zona horaria
date_default_timezone_set('America/Bogota');

// Configuración de la aplicación
define('APP_NAME', 'IPS CRM');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/supre');

// Configuración de base de datos
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'supre');
define('DB_CHARSET', 'utf8mb4');

// Configuración de seguridad
define('PASSWORD_MIN_LENGTH', 6);
define('MAX_LOGIN_ATTEMPTS', 5);

// Configuración de archivos
define('UPLOAD_MAX_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_FILE_TYPES', ['xlsx', 'xls', 'csv']);

// Configuración de roles
define('ROLES', [
    'administrador' => 'Administrador',
    'coordinador' => 'Coordinador',
    'asesor' => 'Asesor'
]);

// Configuración de estados
define('ESTADOS', [
    'activo' => 'Activo',
    'inactivo' => 'Inactivo'
]);

/**
 * Función para obtener la conexión a la base de datos
 * @return PDO
 */
function getDBConnection() {
    static $connection = null;
    
    if ($connection === null) {
        try {
            // Forzar uso de la base de datos supre
            $db_name = defined('DB_NAME') ? DB_NAME : 'supre';
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . $db_name . ";charset=" . DB_CHARSET;
            $connection = new PDO($dsn, DB_USER, DB_PASS);
            $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // Verificar que estamos en la base correcta
            $stmt = $connection->query("SELECT DATABASE() as db");
            $current_db = $stmt->fetch(PDO::FETCH_ASSOC)['db'];
            if ($current_db !== 'supre') {
                error_log("ADVERTENCIA: Conexión a base de datos incorrecta. Esperado: supre, Actual: $current_db");
                // Forzar cambio de base de datos
                $connection->exec("USE supre");
            }
        } catch(PDOException $e) {
            error_log("Error de conexión a la base de datos: " . $e->getMessage());
            die("Error de conexión a la base de datos. Por favor, contacta al administrador.");
        }
    }
    
    return $connection;
}
?>
