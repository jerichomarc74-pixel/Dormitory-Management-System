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

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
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

    mysqli_begin_transaction($conn);

    // One curfew check-in per night
    $stmt = $conn->prepare(
        "SELECT id FROM attendance_logs
         WHERE student_id = ? AND attendance_type = 'CURFEW' AND DATE(scan_datetime) = CURDATE()
         LIMIT 1 FOR UPDATE"
    );
    $stmt->bind_param("s", $sid);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        mysqli_rollback($conn);
        echo json_encode(["success" => false, "message" => "Already checked in for curfew tonight."]);
        exit;
    }

    $stmt = $conn->prepare(
        "INSERT INTO attendance_logs (student_id, attendance_type, scan_datetime)
         VALUES (?, 'CURFEW', NOW())"
    );
    $stmt->bind_param("s", $sid);
    $stmt->execute();

    // Read the timestamp back from MySQL so the late check matches the stored record.
    $nowRow = $conn->query("SELECT NOW() AS now_time")->fetch_assoc();
    $scanTime = $nowRow['now_time'];
    $late = substr($scanTime, 11, 8) > '22:00:00';   // after 10:00 PM

    if ($late) {
        $offense = "Curfew violation";
        $absent = 0;
        $stmt = $conn->prepare(
            "INSERT INTO dormer_violation (student_id, offenses, absent, curfew)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->bind_param("ssis", $sid, $offense, $absent, $scanTime);
        $stmt->execute();
    }

    mysqli_commit($conn);

    echo json_encode([
        "success"    => true,
        "message"    => "Curfew check-in recorded.",
        "name"       => $dormer['first_name'] . " " . $dormer['last_name'],
        "student_id" => $sid,
        "room"       => $dormer['room_assignment'],
        "late"       => $late,
        "scan_time"  => $scanTime
    ]);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log('process_curfew_scan.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to record curfew check-in."]);
}