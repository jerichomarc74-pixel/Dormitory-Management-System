<?php
session_start();
header("Content-Type: application/json");

require_once "../../../connection/db_connect.php";

try {

    // 1. Students waiting for approval
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM unvalidated_dormers
    ");
    $awaitingApproval = $result->fetch_assoc()['total'];

    // 2. Validated students waiting for a room
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM validated_dormers
        WHERE room_assignment IS NULL
        OR room_assignment = ''
    ");
    $validatedNotEnrolled = $result->fetch_assoc()['total'];

    // 3. Total students waiting for approval or enrollment
    $manageStudents = $awaitingApproval + $validatedNotEnrolled;

    // 4. Dormers currently marked IN today
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM attendance_logs a
        INNER JOIN (
            SELECT student_id, MAX(scan_datetime) AS latest_scan
            FROM attendance_logs
            WHERE DATE(scan_datetime) = CURDATE()
            GROUP BY student_id
        ) latest
        ON a.student_id = latest.student_id
        AND a.scan_datetime = latest.latest_scan
        WHERE a.attendance_type = 'IN'
    ");
    $attendance = $result->fetch_assoc()['total'];

    // 5. Pending proof of payment
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM payment_proofs
        WHERE status = 'Pending'
    ");
    $pendingPayments = $result->fetch_assoc()['total'];

    // 6. Number of rooms currently assigned
    $result = $conn->query("
        SELECT COUNT(DISTINCT room_assignment) AS total
        FROM validated_dormers
        WHERE room_assignment IS NOT NULL
        AND room_assignment != ''
    ");
    $rooms = $result->fetch_assoc()['total'];

    // 7. Total enrolled dormers
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM validated_dormers
        WHERE room_assignment IS NOT NULL
        AND room_assignment != ''
    ");
    $enrolled = $result->fetch_assoc()['total'];

    // 8. Personnel waiting for approval (count)
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM unvalidated_personnel
    ");
    $personnelCount = $result->fetch_assoc()['total'];

    // 9. List of students awaiting approval
    $awaitingList = [];

    $result = $conn->query("
        SELECT student_id, first_name, last_name
        FROM unvalidated_dormers
    ");

    while ($row = $result->fetch_assoc()) {
        $awaitingList[] = $row;
    }

    // 10. List of validated students without a room
    $validatedList = [];

    $result = $conn->query("
        SELECT student_id, first_name, last_name
        FROM validated_dormers
        WHERE room_assignment IS NULL
        OR room_assignment = ''
    ");

    while ($row = $result->fetch_assoc()) {
        $validatedList[] = $row;
    }

    // 11. List of personnel waiting for approval
    $personnelList = [];

    $result = $conn->query("
        SELECT registration_id AS personnel_id, first_name, last_name,
               middle_initial, personnel_type, email
        FROM unvalidated_personnel
        ORDER BY registration_date DESC
    ");

    while ($row = $result->fetch_assoc()) {
        $personnelList[] = $row;
    }


       // 12. Logged-in administrator (saved by the login page)
    $admin = [
        "last_name"      => $_SESSION["admin_lastname"] ?? "Admin",
        "personnel_type" => $_SESSION["personnel_type"] ?? "Dorm Administrator"
    ];

    // Find the ID saved by the login page (tries common key names)
    $sessionId = null;
    foreach (['personnel_id', 'id', 'user_id'] as $key) {
        if (isset($_SESSION[$key])) {
            $sessionId = $_SESSION[$key];
            break;
        }
    }

    if ($sessionId !== null) {
        $stmt = $conn->prepare("
            SELECT last_name, personnel_type
            FROM dorm_personnel
            WHERE personnel_id = ?
        ");
        $stmt->bind_param("i", $sessionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $admin = $row;
        }
    } elseif (isset($_SESSION['email'])) {
        $stmt = $conn->prepare("
            SELECT last_name, personnel_type
            FROM dorm_personnel
            WHERE email = ?
        ");
        $stmt->bind_param("s", $_SESSION['email']);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            $admin = $row;
        }
    }


    $conn->query("SET time_zone = '+08:00'");

    // 13. Active announcements
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM announcements
        WHERE expires_at IS NULL OR expires_at > NOW()
    ");
    $announcementCount = $result->fetch_assoc()['total'];

    $announcementList = [];

    $result = $conn->query("
        SELECT announcement_id, title, content, created_at
        FROM announcements
        WHERE expires_at IS NULL OR expires_at > NOW()
        ORDER BY created_at DESC, announcement_id DESC
        LIMIT 3
    ");

    while ($row = $result->fetch_assoc()) {
        $announcementList[] = $row;
    }

    echo json_encode([
        "success" => true,

        "data" => [
            "manageStudents" => $manageStudents,
            "awaitingApproval" => $awaitingApproval,
            "validatedNotEnrolled" => $validatedNotEnrolled,
            "attendance" => $attendance,
            "pendingPayments" => $pendingPayments,
            "rooms" => $rooms,
            "enrolled" => $enrolled,
            "personnelCount" => $personnelCount,
            "announcementCount" => $announcementCount,
            "announcementList" => $announcementList,
            "awaitingList" => $awaitingList,
            "validatedList" => $validatedList,
            "personnelList" => $personnelList,

            "admin" => $admin,

            // Temporary: shows what the login saved in the session.
            // Delete this line once the name displays correctly.
            "debugSession" => array_keys($_SESSION)
        ]
    ]);

} catch (Exception $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
?>