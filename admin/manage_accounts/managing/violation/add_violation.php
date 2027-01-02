<?php
require_once __DIR__ . '/../../../../connection/admin_auth.php';
require_once __DIR__ . '/../../../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit;
}

try {
    $student_id = (int) ($_POST["student_id"] ?? 0);
    $offenses   = trim($_POST["offenses"] ?? "");
    $absent     = max(0, (int) ($_POST["absent"] ?? 0));
    $curfew     = trim($_POST["curfew"] ?? "");
    $curfew     = $curfew !== "" ? str_replace("T", " ", $curfew) : null;

    if ($student_id === 0 || ($offenses === "" && $absent === 0 && $curfew === null)) {
        echo json_encode(["success" => false, "message" => "Enter an offense, an absence or a curfew time."]);
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO dormer_violation (student_id, offenses, absent, curfew) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isis", $student_id, $offenses, $absent, $curfew);
    $stmt->execute();

    echo json_encode(["success" => true, "message" => "Record added."]);

} catch (Throwable $e) {
    error_log('add_violation.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to add the violation record."]);
}