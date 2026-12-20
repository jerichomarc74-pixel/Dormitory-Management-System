<?php
session_start();
header('Content-Type: application/json');
require_once '../../connection/db_connect.php';
date_default_timezone_set("Asia/Manila");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Please log in first."]);
    exit;
}

$data  = json_decode(file_get_contents('php://input'), true);
$token = trim($data['token'] ?? '');

if ($token === '') {
    echo json_encode(["success" => false, "message" => "QR token is missing."]);
    exit;
}

$stmt = $conn->prepare(
    "SELECT student_id, first_name, last_name, room_assignment
     FROM validated_dormers WHERE qr_token = ?"
);
$stmt->bind_param("s", $token);
$stmt->execute();
$dormer = $stmt->get_result()->fetch_assoc();

if (!$dormer) {
    echo json_encode(["success" => false, "message" => "Invalid QR code."]);
    exit;
}

$sid = $dormer['student_id'];

// One curfew check-in per night
$stmt = $conn->prepare(
    "SELECT id FROM attendance_logs
     WHERE student_id = ? AND attendance_type = 'CURFEW' AND DATE(scan_datetime) = CURDATE()
     LIMIT 1"
);
$stmt->bind_param("s", $sid);
$stmt->execute();
if ($stmt->get_result()->num_rows > 0) {
    echo json_encode(["success" => false, "message" => "Already checked in for curfew tonight."]);
    exit;
}

$stmt = $conn->prepare(
    "INSERT INTO attendance_logs (student_id, attendance_type, scan_datetime)
     VALUES (?, 'CURFEW', NOW())"
);
$stmt->bind_param("s", $sid);

if (!$stmt->execute()) {
    echo json_encode(["success" => false, "message" => "Failed to record curfew check-in."]);
    exit;
}

$late = ((int) date('H') * 60 + (int) date('i')) > 22 * 60;   // after 10:00 PM

echo json_encode([
    "success"    => true,
    "message"    => "Curfew check-in recorded.",
    "name"       => $dormer['first_name'] . " " . $dormer['last_name'],
    "student_id" => $sid,
    "room"       => $dormer['room_assignment'],
    "late"       => $late,
    "scan_time"  => date('Y-m-d H:i:s')
]);