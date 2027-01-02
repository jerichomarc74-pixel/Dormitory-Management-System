<?php
require_once __DIR__ . '/../../connection/admin_auth.php';
header("Content-Type: application/json");

require_once __DIR__ . '/../../connection/db_connect.php';

requireAdminJson();

try {
    $action = $_GET['action'] ?? '';

    // ---------------------------------------------
    // TODAY'S ATTENDANCE: latest IN/OUT per dormer
    // ---------------------------------------------
    if ($action === "today") {
        $sql = "
            SELECT v.*, l.attendance_type, l.scan_datetime
            FROM attendance_logs l
            INNER JOIN validated_dormers v ON v.student_id = l.student_id
            WHERE l.id = (
                SELECT MAX(x.id) FROM attendance_logs x
                WHERE x.student_id = l.student_id
                  AND DATE(x.scan_datetime) = CURDATE()
                  AND x.attendance_type IN ('IN','OUT')
            )
            ORDER BY l.scan_datetime DESC
        ";
        $dormers = [];
        $result = $conn->query($sql);
        while ($r = $result->fetch_assoc()) {
            $dormers[] = [
                "name"            => $r['first_name'] . " " . $r['last_name'],
                "year_level"      => $r['year_level'] ?? "",
                "room"            => $r['room_assignment'] ?: "",
                "attendance_type" => $r['attendance_type']
            ];
        }
        echo json_encode(["success" => true, "dormers" => $dormers]);
        exit;
    }

    // ---------------------------------------------
    // CURFEW: check-ins and late arrivals tonight
    // ---------------------------------------------
    if ($action === "curfew") {
        $stmt = $conn->prepare("
            SELECT v.*, l.scan_datetime,
                   TIMESTAMPDIFF(MINUTE, CONCAT(CURDATE(), ' 22:00:00'), l.scan_datetime) AS minutes_late
            FROM attendance_logs l
            INNER JOIN validated_dormers v ON v.student_id = l.student_id
            WHERE l.attendance_type = 'CURFEW'
              AND DATE(l.scan_datetime) = CURDATE()
            ORDER BY l.scan_datetime DESC
        ");
        $stmt->execute();
        $result = $stmt->get_result();

        $total = 0;
        $violations = [];
        while ($r = $result->fetch_assoc()) {
            $total++;
            if ((int) $r['minutes_late'] > 0) {
                $violations[] = [
                    "name"         => $r['first_name'] . " " . $r['last_name'],
                    "year_level"   => $r['year_level'] ?? "",
                    "room"         => $r['room_assignment'] ?: "",
                    "scan_time"    => $r['scan_datetime'],
                    "minutes_late" => (int) $r['minutes_late']
                ];
            }
        }
        echo json_encode(["success" => true, "total" => $total, "violations" => $violations]);
        exit;
    }

    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid action."]);

} catch (Throwable $e) {
    error_log('attendance.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to load attendance data."]);
}