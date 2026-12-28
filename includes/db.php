<?php
// Database connection shared by the website and the app API.
// INCOW_DB is only set when testing, so tests never touch the real records.
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = getenv('INCOW_DB') ?: 'new_thesis_db';

date_default_timezone_set('Asia/Manila');

$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
if ($conn) {
    mysqli_set_charset($conn, 'utf8mb4');
    mysqli_query($conn, "SET time_zone = '+08:00'");
}
