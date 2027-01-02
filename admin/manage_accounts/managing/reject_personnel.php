<?php
require_once __DIR__ . '/../../../connection/admin_auth.php';
require_once __DIR__ . '/../../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

$registration_id = (int) ($_POST["registration_id"] ?? 0);

if ($_SERVER["REQUEST_METHOD"] !== "POST" || $registration_id <= 0) {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit;
}

$stmt = mysqli_prepare($conn, "DELETE FROM unvalidated_personnel WHERE registration_id = ?");
mysqli_stmt_bind_param($stmt, "i", $registration_id);
mysqli_stmt_execute($stmt);

if (mysqli_stmt_affected_rows($stmt) !== 1) {
    echo json_encode(["success" => false, "message" => "Registration not found."]);
    exit;
}

echo json_encode(["success" => true, "message" => "Registration rejected."]);