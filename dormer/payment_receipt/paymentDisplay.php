<?php
session_start();

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../../connection/db_connect.php';

function sendPaymentJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit();
}

if (!isset($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
    sendPaymentJson(401, [
        "success" => false,
        "message" => "Please log in first."
    ]);
}

$student_id = (int) $_SESSION['student_id'];

try {
    $sql = "SELECT proof_id, upload_datetime, status
            FROM payment_proofs
            WHERE student_id = ?
            ORDER BY upload_datetime DESC, proof_id DESC";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        sendPaymentJson(500, [
            "success" => false,
            "message" => "Unable to load payment history."
        ]);
    }

    $stmt->bind_param("i", $student_id);

    if (!$stmt->execute()) {
        $stmt->close();
        sendPaymentJson(500, [
            "success" => false,
            "message" => "Unable to load payment history."
        ]);
    }

    $result = $stmt->get_result();

    if (!$result) {
        $stmt->close();
        sendPaymentJson(500, [
            "success" => false,
            "message" => "Unable to load payment history."
        ]);
    }

    $payments = [];

    while ($row = $result->fetch_assoc()) {
        $timestamp = strtotime((string) ($row['upload_datetime'] ?? ''));
        $proofId = (int) $row['proof_id'];

        $payments[] = [
            "proof_id" => $proofId,
            "image_url" => "view_proof.php?id=" . $proofId,
            "date" => $timestamp !== false ? date("F d, Y", $timestamp) : "Unknown date",
            "time" => $timestamp !== false ? date("h:i:s A", $timestamp) : "",
            "status" => $row['status'] ?? "Pending"
        ];
    }

    $stmt->close();
    $conn->close();

    sendPaymentJson(200, [
        "success" => true,
        "payments" => $payments
    ]);

} catch (Throwable $e) {
    error_log("Unable to load payment history: " . $e->getMessage());

    sendPaymentJson(500, [
        "success" => false,
        "message" => "Unable to load payment history."
    ]);
}
