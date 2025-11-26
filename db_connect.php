<?php
// Database connection helper

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'billing';

function db_connect(): mysqli
{
    global $host, $user, $pass, $db;

    try {
        $conn = new mysqli($host, $user, $pass, $db);
        $conn->set_charset('utf8mb4');
        return $conn;
    } catch (mysqli_sql_exception $e) {
        // Trigger a fatal user error so it appears in logs
        trigger_error('Database connection error: ' . $e->getMessage(), E_USER_ERROR);
    }
}

// Backwards-compatible: create $conn variable if other scripts expect it
try {
    $conn = db_connect();
} catch (Throwable $e) {
    // db_connect() already triggers error; fail silently here
}
