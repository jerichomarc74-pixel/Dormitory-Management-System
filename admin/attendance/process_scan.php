<?php
require_once __DIR__ . '/../../connection/admin_auth.php';
header('Content-Type: application/json');

require_once __DIR__ . '/../../connection/db_connect.php';

requireAdminJson();

$data  = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = [];
}
$token = trim((string) ($data['token'] ?? ''));

if ($token === '') {
    echo json_encode(["success" => false, "message" => "QR token is missing."]);
    exit;
}

try {
    // Find the dormer using the QR token
    $stmt = $conn->prepare(
        "SELECT student_id, first_name, last_name, room_assignment
         FROM validated_dormers
         WHERE qr_token = ?"
    );
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $dormer = $stmt->get_result()->fetch_assoc();

    if (!$dormer) {
        echo json_encode(["success" => false, "message" => "Invalid QR code."]);
        exit;
    }

    $student_id = $dormer['student_id'];

    // Latest IN/OUT scan today (CURFEW rows are ignored so they never flip the toggle).
    $stmt = $conn->prepare(
        "SELECT attendance_type, scan_datetime,
                TIMESTAMPDIFF(SECOND, scan_datetime, NOW()) AS seconds_ago
         FROM attendance_logs
         WHERE student_id = ?
           AND DATE(scan_datetime) = CURDATE()
           AND attendance_type IN ('IN', 'OUT')
         ORDER BY id DESC
         LIMIT 1"
    );
    $stmt->bind_param("s", $student_id);
    $stmt->execute();
    $last = $stmt->get_result()->fetch_assoc();

    if ($last) {
        if ((int) $last['seconds_ago'] < 30) {
            echo json_encode(["success" => false, "message" => "Please wait before scanning again."]);
            exit;
        }
        $type = ($last['attendance_type'] === 'IN') ? 'OUT' : 'IN';
    } else {
        $type = 'IN';   // first scan of the day
    }

    $stmt = $conn->prepare(
        "INSERT INTO attendance_logs (student_id, attendance_type, scan_datetime)
         VALUES (?, ?, NOW())"
    );
    $stmt->bind_param("ss", $student_id, $type);
    $stmt->execute();

    echo json_encode([
        "success"         => true,
        "message"         => "Attendance recorded successfully!",
        "name"            => $dormer['first_name'] . " " . $dormer['last_name'],
        "student_id"      => $student_id,
        "room"            => $dormer['room_assignment'],
        "attendance_type" => $type,
        "scan_time"       => date('Y-m-d H:i:s')
    ]);
} catch (Throwable $e) {
    error_log('process_scan.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to record attendance."]);
}