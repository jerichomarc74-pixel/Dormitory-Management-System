<?php
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Not logged in']));
}

require_once '../../connection/db_connect.php';

$id = (string) $_SESSION['student_id'];
$stmt = $conn->prepare(
    'SELECT c.scheduled_at AS date, c.room_number AS room
     FROM cleaning_schedules c
     JOIN validated_dormers d ON d.room_assignment = c.room_number
     WHERE d.student_id = ? AND c.scheduled_at >= CURDATE()
     ORDER BY c.scheduled_at LIMIT 1'
);
$stmt->bind_param('s', $id);
$stmt->execute();

echo json_encode($stmt->get_result()->fetch_assoc()); // null if none