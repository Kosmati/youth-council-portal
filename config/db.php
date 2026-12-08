<?php
/**
 * config/db.php
 * -----------------------------------------------------------------------------
 * Creates and returns a PDO connection to the MySQL database.
 *
 * Usage in any page:
 *     $pdo = require __DIR__ . '/../config/db.php';
 *
 * Design notes:
 *  - utf8mb4 charset so emojis and international names are stored correctly.
 *  - ERRMODE_EXCEPTION so database errors are never silently ignored.
 *  - EMULATE_PREPARES = false forces REAL server-side prepared statements,
 *    which is the strongest protection against SQL injection.
 *
 * @author Mateusz Kostrzeński
 */

declare(strict_types=1);

$host = 'localhost';
$db   = 'youth_council_portal';
$user = 'root';   // XAMPP default
$pass = '';       // XAMPP default (empty). Change this in production!

$dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $ex) {
    // Never leak connection details to visitors.
    error_log('Database connection failed: ' . $ex->getMessage());
    http_response_code(500);
    exit('Service temporarily unavailable. Please check the database configuration.');
}

return $pdo;
