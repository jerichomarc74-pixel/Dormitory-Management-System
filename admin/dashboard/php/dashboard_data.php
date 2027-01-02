<?php
require_once __DIR__ . '/../../../connection/admin_auth.php';
header("Content-Type: application/json");

require_once __DIR__ . '/../../../connection/db_connect.php';

requireAdminJson();

try {

    // 1. Students waiting for approval
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM unvalidated_dormers
    ");
    $awaitingApproval = (int) $result->fetch_assoc()['total'];

    // 2. Validated students waiting for a room
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM validated_dormers
        WHERE room_id IS NULL OR room_id = 0
    ");
    $validatedNotEnrolled = (int) $result->fetch_assoc()['total'];

    // 3. Total students waiting for approval or enrollment
    $manageStudents = $awaitingApproval + $validatedNotEnrolled;

    // 4. Dormers currently marked IN today (latest scan of the day)
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM attendance_logs a
        INNER JOIN (
            SELECT student_id, MAX(id) AS latest_id
            FROM attendance_logs
            WHERE DATE(scan_datetime) = CURDATE()
            GROUP BY student_id
        ) latest ON latest.latest_id = a.id
        WHERE a.attendance_type = 'IN'
    ");
    $attendance = (int) $result->fetch_assoc()['total'];

    // 5. Pending proof of payment
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM payment_proofs
        WHERE status = 'Pending'
    ");
    $pendingPayments = (int) $result->fetch_assoc()['total'];

    // 6. Number of rooms currently assigned
    $result = $conn->query("
        SELECT COUNT(DISTINCT room_id) AS total
        FROM validated_dormers
        WHERE room_id IS NOT NULL AND room_id > 0
    ");
    $rooms = (int) $result->fetch_assoc()['total'];

    // 7. Total enrolled dormers
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM validated_dormers
        WHERE room_id IS NOT NULL AND room_id > 0
    ");
    $enrolled = (int) $result->fetch_assoc()['total'];

    // 8. Personnel waiting for approval (count)
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM unvalidated_personnel
    ");
    $personnelCount = (int) $result->fetch_assoc()['total'];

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
        WHERE room_id IS NULL OR room_id = 0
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

    $sessionId = (int) $_SESSION['admin_id'];

    $stmt = $conn->prepare("
        SELECT last_name, personnel_type
        FROM dorm_personnel
        WHERE personnel_id = ?
    ");
    $stmt->bind_param("i", $sessionId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        $admin = $row;
    }

    // 13. Active announcements
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM announcements
        WHERE expires_at IS NULL OR expires_at > NOW()
    ");
    $announcementCount = (int) $result->fetch_assoc()['total'];

    $announcementList = [];

    $result = $conn->query("
        SELECT announcement_id, title, content, created_at, posted_by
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
            "admin" => $admin
        ]
    ]);

} catch (Throwable $e) {

    error_log('dashboard_data.php: ' . $e->getMessage());
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to load dashboard data."
    ]);
}
?>