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
     JOIN validated_dormers d ON d.student_id = ?
     WHERE c.scheduled_at >= NOW()
       AND (
            (c.room_id IS NOT NULL AND c.room_id = d.room_id)
            OR (c.room_id IS NULL AND LOWER(TRIM(c.room_number)) = LOWER(TRIM(COALESCE(d.room_assignment, \'\'))))
       )
     ORDER BY c.scheduled_at ASC
     LIMIT 1'
);
$stmt->bind_param('s', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

echo json_encode($row); // null if none