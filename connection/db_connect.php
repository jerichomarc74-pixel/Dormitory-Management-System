<?php
date_default_timezone_set('Asia/Manila');

$host = "localhost";
$user = "root";
$password = "";
$database = "lnudormatorysystem";

// Create database connection
$conn = new mysqli($host, $user, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// Keep MySQL's NOW()/CURDATE() in Philippine time, matching PHP.
$conn->query("SET time_zone = '+08:00'");

?>
