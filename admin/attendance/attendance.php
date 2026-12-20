<?php
session_start();
header("Content-Type: application/json");

require_once "../../connection/db_connect.php";

date_default_timezone_set("Asia/Manila");
$conn->query("SET time_zone = '+08:00'");   // so CURDATE()/NOW() match Manila time

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Please log in first."]);
    exit;
}

const CURFEW_TIME = "22:00:00";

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

        $total = 0; $violations = [];
        while ($r = $result->fetch_assoc()) {
            $total++;
            if ((int)$r['minutes_late'] > 0) {
                $violations[] = [
                    "name"         => $r['first_name'] . " " . $r['last_name'],
                    "year_level"   => $r['year_level'] ?? "",
                    "room"         => $r['room_assignment'] ?: "",
                    "scan_time"    => $r['scan_datetime'],
                    "minutes_late" => (int)$r['minutes_late']
                ];
            }
        }
        echo json_encode(["success" => true, "total" => $total, "violations" => $violations]);
        exit;
    }

    // ---------------------------------------------
    // CURFEW: late check-ins tonight
    // ---------------------------------------------
    if ($action === "curfew") {

        $stmt = $conn->prepare("
            SELECT v.*, l.scan_datetime
            FROM attendance_logs l
            INNER JOIN validated_dormers v
                ON v.student_id = l.student_id
            WHERE l.attendance_type = 'CURFEW'
              AND DATE(l.scan_datetime) = CURDATE()
            ORDER BY l.scan_datetime DESC
        ");
        $stmt->execute();
        $result = $stmt->get_result();

        $all = 0;
        $late = [];

        while ($r = $result->fetch_assoc()) {
            $all++;
            $time = substr($r['scan_datetime'], 11, 8);

            if ($time > CURFEW_TIME) {
                $late[] = [
                    "student_id" => $r['student_id'],
                    "name"       => $r['first_name'] . " " . $r['last_name'],
                    "year_level" => $r['year_level'] ?? "",
                    "room"       => $r['room_assignment'] ?: "Not assigned",
                    "scan_time"  => date("g:i A", strtotime($r['scan_datetime']))
                ];
            }
        }

        echo json_encode([
            "success"  => true,
            "late"     => count($late),
            "checkins" => $all,
            "rows"     => $late
        ]);
        exit;
    }

    throw new Exception("Invalid action.");

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}