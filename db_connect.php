<?php

$servername = getenv('RR_DB_HOST') ?: 'localhost';
$username = getenv('RR_DB_USER') ?: 'root';
$password = getenv('RR_DB_PASS') !== false ? getenv('RR_DB_PASS') : '';
$dbname = getenv('RR_DB_NAME') ?: 'rentalradar';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    $conn->set_charset('utf8mb4');
    $conn->query("SET time_zone = '+03:00'");
} catch (mysqli_sql_exception $e) {
    error_log('RentalRadar DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Could not connect to the database. Check that MySQL is running and the settings in db_connect.php are correct.');
}