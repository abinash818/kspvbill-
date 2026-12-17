<?php
/**
 * Example Configuration File (Copy to config/config.php and fill in your credentials)
 * KSPV Transport Billing & Fleet Management
 */

define('APP_NAME', 'KSPV Transport');
define('COMPANY_NAME', 'KSPV Transport');
define('COMPANY_ADDRESS', 'No. 12, Transport Nagar, Chennai - 600001, Tamil Nadu');
define('COMPANY_PHONE', '+91 99999 99999');
define('COMPANY_GST', '33AABCK1234F1Z5');

// Database credentials
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');
define('DB_PREFIX', 'kspv_');

// Blackbuck Configuration
define('BLACKBUCK_SHARE_URL', 'https://sharegps.blackbuck.com');
define('BLACKBUCK_SHARE_USER', '');
define('BLACKBUCK_API_KEY', '');
define('BLACKBUCK_API_URL', 'https://api.blackbuck.com/v1');

date_default_timezone_set('Asia/Kolkata');

/**
 * Get shared PDO database connection.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die('Database connection failed. Please check config/config.php.');
        }
    }
    return $pdo;
}
