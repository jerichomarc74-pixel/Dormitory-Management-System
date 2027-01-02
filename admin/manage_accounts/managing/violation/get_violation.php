<?php
require_once __DIR__ . '/../../../../connection/admin_auth.php';
require_once __DIR__ . '/../../../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

try {
    $result = $conn->query("
        SELECT violation_id, student_id, offenses, absent, curfew
        FROM dormer_violation
        ORDER BY violation_id DESC
    ");

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }

    echo json_encode($rows);

} catch (Throwable $e) {
    error_log('get_violation.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to load violation records."]);
}