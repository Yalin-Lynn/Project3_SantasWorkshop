<?php
// Project 3 - Santa's Workshop
// Database connection
// Author: Yalin Zhang

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require '/home/yzhang130/db_credentials.php';

    $conn = new mysqli($host, $user, $pass, $db);

    $conn->set_charset('utf8mb4');

} catch (Throwable $e) {
    error_log('Project 3 database connection failed.');
    http_response_code(503);
    exit('Database connection unavailable. Please try again later.');
}