<?php
$db_host = 'localhost';
$db_user = 'root';
$db_pass = ''; // XAMPP default: empty
$db_name = 'quick_app';

$mysqli = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($mysqli->connect_errno) {
    // simple error - stop execution
    die("Database connection failed: " . $mysqli->connect_error);
}
$mysqli->set_charset('utf8mb4');