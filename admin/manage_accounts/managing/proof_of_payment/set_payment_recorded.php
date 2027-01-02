<?php
session_start();
header("Content-Type: application/json");

// Note the "/" after __DIR__ - without it the path is broken
require_once __DIR__ . "/../../../../connection/db_connect.php";

if (!isset($_SESSION["admin_id"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Not logged in."]);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit();
}

try {

    $id     = (int) ($_POST["payment_id"] ?? 0);
    $status = $_POST["status"] ?? "";

    // "Verified" is what the page shows as "Recorded"
    // "Pending"  is what the page shows as "Unrecorded"
    if ($id === 0 || !in_array($status, ["Pending", "Verified", "Rejected"], true)) {
        echo json_encode(["success" => false, "message" => "Invalid data."]);
        exit();
    }

    // Make sure the payment exists
    $stmt = $conn->prepare("SELECT proof_id FROM payment_proofs WHERE proof_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$exists) {
        echo json_encode(["success" => false, "message" => "Payment proof not found."]);
        exit();
    }

    $stmt = $conn->prepare("UPDATE payment_proofs SET status = ? WHERE proof_id = ?");
    $stmt->bind_param("si", $status, $id);
    $stmt->execute();
    $stmt->close();

    $message = ($status === "Verified")
        ? "Payment marked as recorded."
        : (($status === "Pending") ? "Payment marked as unrecorded." : "Payment rejected.");

    echo json_encode(["success" => true, "message" => $message]);

} catch (Throwable $e) {

    error_log('set_payment_recorded.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to update the payment record."]);
}