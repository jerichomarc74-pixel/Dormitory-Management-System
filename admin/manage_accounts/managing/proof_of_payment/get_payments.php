<?php
session_start();
header("Content-Type: application/json");

// Same depth as violation/ - copy this line from get_violation.php if yours differs
require_once "../../../../connection/db_connect.php";

if (!isset($_SESSION["admin_id"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Not logged in."]);
    exit();
}

try {

    // The image (BLOB) is NOT selected here: binary data breaks JSON.
    // The page loads the picture separately through get_proof_image.php.
    // Column names are renamed (AS) to what manage_accounts.js expects.
    $result = $conn->query("
        SELECT proof_id AS id,
               student_id,
               status,
               upload_datetime AS uploaded_at
        FROM payment_proofs
        ORDER BY upload_datetime DESC, proof_id DESC
    ");

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }

    echo json_encode($rows);

} catch (Throwable $e) {

    error_log('get_payments.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to load payment records."]);
}
