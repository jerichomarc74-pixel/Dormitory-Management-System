<?php
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Not logged in']));
}

require_once '../../connection/db_connect.php';

// newest 2 that have not expired
$result = $conn->query(
    'SELECT title, content FROM announcements
     WHERE expires_at IS NULL OR expires_at > NOW()
     ORDER BY created_at DESC LIMIT 2'
);

echo json_encode($result->fetch_all(MYSQLI_ASSOC));